<?php

namespace App\Services\Fhir;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FhirApiClient
{
    public function __construct(private FhirTokenService $tokens) {}

    public function get(string $path, array $query = []): Response
    {
        // Only relative FHIR resource paths; no arbitrary destination URLs.
        if (!preg_match('~\A[A-Z][A-Za-z]*(?:/[A-Za-z0-9.-]{1,64})?\z~D', $path)
            || in_array(basename($path), ['.', '..'], true)) {
            throw new RuntimeException('Path resource FHIR tidak valid.');
        }

        return $this->send($this->baseUrl() . '/' . $path, $query);
    }

    private function baseUrl(): string
    {
        return app(FhirUrlPolicy::class)->baseUrl();
    }

    public function normalizePageUrl(string $url, ?string $currentUrl = null): string
    {
        return app(FhirUrlPolicy::class)->normalizePageUrl($url, $currentUrl);
    }

    public function getPage(string $url): Response
    {
        return $this->send($this->normalizePageUrl($url));
    }

    private function send(string $url, ?array $query = null): Response
    {
        $send = fn (string $token) => Http::acceptJson()
            ->withToken($token)
            ->connectTimeout(20)
            ->timeout((int) config('fhir.timeout', 60))
            ->withOptions(['allow_redirects' => false])
            ->retry(3, 1000, fn ($e) => $e instanceof ConnectionException, throw: false)
            ->get($url, $query);

        $token = $this->tokens->getToken();
        $response = $send($token);
        if ($response->status() === 401 && $this->tokens->isDynamic()) {
            $response = $send($this->tokens->refreshToken($token));
        }

        // Do not interpret a failed API request as an empty clinical result.
        if (!$response->successful() || !is_array($response->json())
            || !isset($response->json()['resourceType'])
            || $response->json('resourceType') === 'OperationOutcome') {
            throw new RuntimeException('FHIR API gagal atau response tidak valid: HTTP ' . $response->status());
        }
        return $response;
    }
}
