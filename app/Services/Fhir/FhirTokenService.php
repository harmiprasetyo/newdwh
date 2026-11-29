<?php
namespace App\Services\Fhir;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class FhirTokenService
{
    /**
     * Mengambil konfigurasi cache store.
     */
    protected function cacheStore()
    {
        return Cache::store(
            config('fhir.auth.cache_store', 'database')
        );
    }

    /**
     * Mengambil nama cache key.
     */
    protected function cacheKey(): string
    {
        return (string) config(
            'fhir.auth.cache_key',
            'fhir_api_access_token'
        );
    }

    /**
     * Memeriksa apakah dynamic authentication aktif.
     */
    public function isDynamic(): bool
    {
        return (bool) config(
            'fhir.auth.enabled',
            false
        );
    }

    /**
     * Mengambil token FHIR.
     *
     * Static mode:
     * Menggunakan token dari konfigurasi.
     *
     * Dynamic mode:
     * Menggunakan cache atau generate token baru.
     */
    public function getToken(): string
    {
        if (!$this->isDynamic()) {

            $token = trim(
                (string) config('fhir.token')
            );

            if ($token === '') {
                throw new RuntimeException(
                    'FHIR_API_TOKEN kosong atau belum dikonfigurasi.'
                );
            }

            return $token;
        }

        $cache = $this->cacheStore();
        $key = $this->cacheKey();

        $token = $cache->get($key);

        if (is_string($token) && trim($token) !== '') {
            return $token;
        }

        /*
         * Lock mencegah beberapa proses melakukan
         * generate token secara bersamaan.
         */

        return $cache
            ->lock($key . ':lock', $this->lockSeconds())
            ->block($this->lockSeconds(), function () use ($cache, $key) {

                // Periksa kembali setelah memperoleh lock.
                $token = $cache->get($key);

                if (
                    is_string($token)
                    && trim($token) !== ''
                ) {
                    return $token;
                }

                return $this->generateToken();
            });
    }

    /**
     * Durasi lock disesuaikan dengan timeout API.
     */
    protected function lockSeconds(): int
    {
        return max(
            60,
            (int) config('fhir.auth.timeout', 30) + 30
        );
    }

    /**
     * Generate token baru dari authentication API.
     */
    protected function generateToken(): string
    {
        $url = trim(
            (string) config('fhir.auth.url')
        );

        $username = trim(
            (string) config('fhir.auth.username')
        );

        $email = trim(
            (string) config('fhir.auth.email')
        );

        $password = (string) config(
            'fhir.auth.password'
        );

        $timeout = max(
            1,
            (int) config('fhir.auth.timeout', 30)
        );

        $refreshBuffer = max(
            0,
            (int) config(
                'fhir.auth.refresh_buffer',
                300
            )
        );

        /*
        |--------------------------------------------------------------------------
        | Validasi konfigurasi
        |--------------------------------------------------------------------------
        */

        if ($url === '') {
            throw new RuntimeException(
                'FHIR_AUTH_URL belum dikonfigurasi.'
            );
        }

        $parts = parse_url($url);

        if (
            !filter_var($url, FILTER_VALIDATE_URL)
            || !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new RuntimeException(
                'FHIR_AUTH_URL harus menggunakan URL HTTPS yang valid.'
            );
        }

        if (
            $username === ''
            || $email === ''
            || $password === ''
        ) {
            throw new RuntimeException(
                'Credential FHIR authentication belum lengkap.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Request authentication API
        |--------------------------------------------------------------------------
        */

        $startedAt = time();

        try {

            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout($timeout)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->post($url, [
                    'username' => $username,
                    'email'    => $email,
                    'password' => $password,
                ]);

        } catch (Throwable $e) {

            Log::error(
                'FHIR authentication connection failed.',
                [
                    'exception' => get_class($e),
                ]
            );

            throw new RuntimeException(
                'Tidak dapat terhubung ke FHIR authentication API.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validasi HTTP response
        |--------------------------------------------------------------------------
        */

        if (!$response->successful()) {

            Log::error(
                'FHIR authentication request failed.',
                [
                    'status' => $response->status(),
                ]
            );

            throw new RuntimeException(
                'FHIR authentication gagal: HTTP '
                . $response->status()
            );
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new RuntimeException(
                'Response FHIR authentication bukan JSON yang valid.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Validasi access token
        |--------------------------------------------------------------------------
        */

        $token = $data['access_token'] ?? null;

        if (
            !is_string($token)
            || trim($token) === ''
        ) {
            throw new RuntimeException(
                'Access token tidak ditemukan pada response API.'
            );
        }

        $token = trim($token);

        $tokenType = $data['token_type'] ?? 'Bearer';

        if (
            !is_string($tokenType)
            || strcasecmp($tokenType, 'Bearer') !== 0
        ) {
            throw new RuntimeException(
                'Token type FHIR tidak didukung.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Hitung masa berlaku token
        |--------------------------------------------------------------------------
        */

        $expiresIn = filter_var(
            $data['expires_in'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($expiresIn === false || $expiresIn <= 0) {
            throw new RuntimeException(
                'Masa berlaku token FHIR tidak valid.'
            );
        }

        $elapsed = max(0, time() - $startedAt);
        $remaining = $expiresIn - $elapsed;

        if ($remaining <= 0) {
            throw new RuntimeException(
                'Token FHIR sudah kedaluwarsa.'
            );
        }

        /*
         * Buffer maksimal setengah dari sisa masa
         * berlaku token agar TTL tetap positif.
         */

        $buffer = min(
            $refreshBuffer,
            intdiv($remaining, 2)
        );

        $ttl = $remaining - $buffer;

        /*
        |--------------------------------------------------------------------------
        | Simpan token ke cache
        |--------------------------------------------------------------------------
        */

        $stored = $this->cacheStore()->put(
            $this->cacheKey(),
            $token,
            $ttl
        );

        if (!$stored) {
            throw new RuntimeException(
                'Gagal menyimpan token FHIR ke cache.'
            );
        }

        Log::info(
            'FHIR access token generated successfully.',
            [
                'expires_in' => $expiresIn,
                'cache_ttl'  => $ttl,
                'token_type' => $tokenType,
                'expires_at' => now()
                    ->addSeconds($remaining)
                    ->toDateTimeString(),
                'refresh_at' => now()
                    ->addSeconds($ttl)
                    ->toDateTimeString(),
            ]
        );

        return $token;
    }

    /**
     * Menghapus token dari cache.
     */
    public function forgetToken(): void
    {
        if (!$this->isDynamic()) {
            return;
        }

        $cache = $this->cacheStore();
        $key = $this->cacheKey();

        $cache
            ->lock($key . ':lock', $this->lockSeconds())
            ->block($this->lockSeconds(), function () use ($cache, $key) {
                $cache->forget($key);
            });
    }

    /**
     * Memperbarui token secara paksa.
     *
     * Jika rejectedToken diberikan, gunakan token
     * terbaru apabila proses lain sudah memperbaruinya.
     */
    public function refreshToken(
        ?string $rejectedToken = null
    ): string {

        if (!$this->isDynamic()) {
            return $this->getToken();
        }

        $cache = $this->cacheStore();
        $key = $this->cacheKey();

        return $cache
            ->lock($key . ':lock', $this->lockSeconds())
            ->block(
                $this->lockSeconds(),
                function () use (
                    $cache,
                    $key,
                    $rejectedToken
                ) {

                    $currentToken = $cache->get($key);

                    if (
                        $rejectedToken !== null
                        && is_string($currentToken)
                        && trim($currentToken) !== ''
                        && $currentToken !== $rejectedToken
                    ) {
                        return $currentToken;
                    }

                    $cache->forget($key);

                    return $this->generateToken();
                }
            );
    }
}
