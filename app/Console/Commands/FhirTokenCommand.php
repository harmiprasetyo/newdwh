<?php
namespace App\Console\Commands;

use App\Services\Fhir\FhirTokenService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class FhirTokenCommand extends Command
{
    protected $signature = 'fhir:token
                            {--refresh : Generate token baru}
                            {--status : Periksa status token di cache}
                            {--clear : Hapus token dari cache}';

    protected $description =
        'Mengelola dan menguji autentikasi FHIR API';

    public function handle(FhirTokenService $service): int
    {
        try {

            $dynamic = (bool) config(
                'fhir.auth.enabled',
                false
            );

            $store = config(
                'fhir.auth.cache_store',
                'database'
            );

            $key = config(
                'fhir.auth.cache_key',
                'fhir_api_access_token'
            );

            $this->info('=== FHIR TOKEN MANAGEMENT ===');
            $this->newLine();

            $this->line(
                'Authentication : ' .
                ($dynamic ? 'Dynamic' : 'Static')
            );

            $this->line(
                'FHIR API URL   : ' .
                config('fhir.base_url')
            );

            if ($dynamic) {
                $this->line(
                    'Auth URL       : ' .
                    config('fhir.auth.url')
                );

                $this->line(
                    'Cache Store    : ' . $store
                );
            }

            $this->newLine();

            // ==========================================
            // VALIDASI OPTION
            // ==========================================

            $options = array_filter([
                $this->option('status'),
                $this->option('clear'),
                $this->option('refresh'),
            ]);

            if (count($options) > 1) {
                $this->error(
                    'Gunakan hanya satu option.'
                );

                return self::FAILURE;
            }

            // ==========================================
            // TOKEN STATUS
            // ==========================================

            if ($this->option('status')) {

                if (!$dynamic) {

                    $available = trim(
                        (string) config('fhir.token')
                    ) !== '';

                    $this->line(
                        'Token Status   : ' .
                        ($available
                            ? 'AVAILABLE'
                            : 'NOT AVAILABLE')
                    );

                    return $available
                        ? self::SUCCESS
                        : self::FAILURE;
                }

                $token = Cache::store($store)->get($key);

                if (is_string($token) && $token !== '') {

                    $this->info(
                        'Token Status   : AVAILABLE'
                    );

                    $this->line(
                        'Token Length   : ' . strlen($token)
                    );

                    return self::SUCCESS;
                }

                $this->warn(
                    'Token Status   : NOT AVAILABLE / EXPIRED'
                );

                return self::SUCCESS;
            }

            // ==========================================
            // CLEAR TOKEN
            // ==========================================

            if ($this->option('clear')) {

                if (!$dynamic) {
                    $this->warn(
                        'Dynamic authentication tidak aktif.'
                    );

                    return self::FAILURE;
                }

                $service->forgetToken();

                $this->info(
                    'FHIR token berhasil dihapus dari cache.'
                );

                return self::SUCCESS;
            }

            // ==========================================
            // GENERATE / GET TOKEN
            // ==========================================

            if ($this->option('refresh')) {

                if (!$dynamic) {
                    $this->warn(
                        'Dynamic authentication tidak aktif.'
                    );

                    return self::FAILURE;
                }

                $this->info(
                    'Meminta token baru dari authentication API...'
                );

                $token = $service->refreshToken();

            } else {

                $this->info(
                    'Mengambil FHIR API token...'
                );

                $token = $service->getToken();
            }

            if (trim($token) === '') {

                $this->error(
                    'FHIR API token kosong.'
                );

                return self::FAILURE;
            }

            $this->newLine();

            $this->info(
                'FHIR API token berhasil diperoleh.'
            );

            $this->line(
                'Token Type     : Bearer'
            );

            $this->line(
                'Token Length   : ' . strlen($token)
            );

            $this->line(
                'Token Status   : AVAILABLE'
            );

            $this->newLine();

            return self::SUCCESS;

        } catch (Throwable $e) {

            $this->newLine();

            $this->error(
                'Gagal mendapatkan atau mengelola FHIR token.'
            );

            $this->line(
                'Exception Type : ' . get_class($e)
            );

            return self::FAILURE;
        }
    }
}
