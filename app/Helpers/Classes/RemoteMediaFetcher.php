<?php

namespace App\Helpers\Classes;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RemoteMediaFetcher
{
    /**
     * Fetch remote media bytes server-side (avoids browser CORS restrictions).
     *
     * @return array{binary: string, mime: string}|null
     */
    public static function fetch(string $url, string $fallbackMimeType = ''): ?array
    {
        $url = trim($url);
        if ($url === '' || ! static::isAllowedUrl($url)) {
            return null;
        }

        $response = static::request($url);
        if (! $response || ! $response->successful()) {
            return null;
        }

        $mimeType = $response->header('Content-Type');
        if (is_string($mimeType)) {
            $mimeType = trim(strtok($mimeType, ';'));
        } else {
            $mimeType = '';
        }

        return [
            'binary' => $response->body(),
            'mime'   => $mimeType ?: $fallbackMimeType,
        ];
    }

    public static function isAllowedUrl(string $url): bool
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($url === '') {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return true;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || static::isBlockedHost($host)) {
            return false;
        }

        if (static::isTrustedHost($host)) {
            return true;
        }

        return static::resolvesToPublicIp($host);
    }

    private static function isBlockedHost(string $host): bool
    {
        if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    private static function isTrustedHost(string $host): bool
    {
        $appHost = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
        if ($appHost !== '' && ($host === $appHost || str_ends_with($host, '.' . $appHost))) {
            return true;
        }

        $trustedPatterns = [
            'amazonaws.com',
            'cloudfront.net',
            'r2.cloudflarestorage.com',
            'storage.pyxa.ai',
            'storage.newpyxa.info',
            'aiquickdraw.com',
            'fal.media',
            'fal.ai',
            'cdn.midjourney.com',
        ];

        foreach ($trustedPatterns as $pattern) {
            if ($host === $pattern || str_ends_with($host, '.' . $pattern)) {
                return true;
            }
        }

        return str_starts_with($host, 's3.');
    }

    private static function resolvesToPublicIp(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (! is_array($records) || $records === []) {
            return false;
        }

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (! is_string($ip) || $ip === '') {
                continue;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    private static function request(string $url): ?Response
    {
        if (str_starts_with($url, '/')) {
            $url = url($url);
        }

        $client = Http::timeout(300)->retry(2, 1000);

        if (static::requiresBrowserHeaders($url)) {
            $client = $client->withHeaders(static::browserHeaders());
        }

        try {
            return $client->get($url);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function requiresBrowserHeaders(string $url): bool
    {
        return Str::contains($url, ['cdn.midjourney.com', 'aiquickdraw.com']);
    }

    /**
     * @return array<string, string>
     */
    private static function browserHeaders(): array
    {
        return [
            'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Accept'          => '*/*;q=0.8',
            'Accept-Language' => 'en-US,en;q=0.9',
        ];
    }
}
