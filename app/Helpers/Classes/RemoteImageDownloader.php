<?php

namespace App\Helpers\Classes;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RemoteImageDownloader
{
    public static function fetch(string $url, string $fallbackMimeType = ''): ?array
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, 'data:image')) {
            return static::fetchDataUri($url);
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

    private static function fetchDataUri(string $url): ?array
    {
        if (! preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/', $url, $matches)) {
            return null;
        }

        $binary = base64_decode(str_replace(' ', '+', $matches[2]), true);
        if ($binary === false) {
            return null;
        }

        return [
            'binary' => $binary,
            'mime'   => $matches[1],
        ];
    }

    private static function request(string $url): ?Response
    {
        $client = Http::timeout(120)->retry(3, 1000);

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
        return Str::contains($url, 'cdn.midjourney.com');
    }

    /**
     * @return array<string, string>
     */
    private static function browserHeaders(): array
    {
        return [
            'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Accept'          => 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Referer'         => 'https://www.midjourney.com/',
            'Sec-Fetch-Dest'  => 'image',
            'Sec-Fetch-Mode'  => 'no-cors',
            'Sec-Fetch-Site'  => 'cross-site',
        ];
    }
}
