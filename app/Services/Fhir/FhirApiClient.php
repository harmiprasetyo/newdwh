<?php

namespace App\Services\Fhir;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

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
        $base = rtrim(trim((string) config('fhir.base_url')), '/');
        $parts = parse_url($base);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https'
            || !in_array($parts['host'] ?? '', ['portaldwh-dev.sisfomedika.co.id', 'fhir.sisfomedika.co.id'], true)
            || isset($parts['user'], $parts['pass']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ($parts['port'] ?? 443) !== 443) {
            throw new RuntimeException('Endpoint FHIR tidak diizinkan.');
        }

        return $base;
    }

    public function normalizePageUrl(string $url, ?string $currentUrl = null): string
    {
        if (trim($url) === '') {
            throw new RuntimeException('URL pagination FHIR kosong.');
        }
        $base = new Uri($this->baseUrl() . '/');
        $uri = UriResolver::resolve(new Uri($currentUrl ?? (string) $base), new Uri(trim($url)));
        if (!in_array($uri->getScheme(), ['http', 'https'], true)
            || $uri->getHost() !== $base->getHost() || $uri->getUserInfo() !== ''
            || ($uri->getPort() !== null && $uri->getPort() !== 443)) {
            throw new RuntimeException('Host pagination FHIR tidak diizinkan.');
        }
        $prefix = $base->getPath();
        $path = $uri->getPath();
        if ($base->getHost() === 'portaldwh-dev.sisfomedika.co.id'
            && $prefix === '/data/' && rtrim($path, '/') === '/fhir') {
            parse_str($uri->getQuery(), $query);
            if (!isset($query['_getpages']) || !is_string($query['_getpages']) || trim($query['_getpages']) === '') {
                throw new RuntimeException('Cursor pagination FHIR tidak valid.');
            }
            $path = $prefix;
        }
        if ($path === rtrim($prefix, '/')) { $path = $prefix; }
        if (!str_starts_with($path, $prefix) || preg_match('~(?:%|\\\\|(?:^|/)\.{1,2}(?:/|$))~', $path)) {
            throw new RuntimeException('Path pagination FHIR tidak diizinkan.');
        }
        return (string) $uri->withPath($path)->withScheme('https')->withPort($base->getPort())->withFragment('');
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
