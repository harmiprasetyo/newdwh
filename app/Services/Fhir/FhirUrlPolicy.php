<?php

namespace App\Services\Fhir;

use RuntimeException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

class FhirUrlPolicy
{
    public function baseUrl(): string
    {
        $base = rtrim(trim((string) config('fhir.base_url')), '/');
        $parts = parse_url($base);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), config('fhir.allowed_hosts', []), true)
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
        if (config('fhir.pagination.mode', 'native') === 'gateway'
            && rtrim($path, '/') === rtrim((string) config('fhir.pagination.source_path', '/fhir'), '/')) {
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

}
