<?php

declare(strict_types=1);

namespace App\Extensions\ContentManager\System\Http\Controllers;

use App\Helpers\Classes\RemoteMediaFetcher;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MediaProxyController
{
    /**
     * Proxy-fetch remote media for authenticated users (fixes browser CORS on import).
     */
    public function fetch(Request $request): Response
    {
        $url = (string) $request->query('url', '');
        if ($url === '') {
            abort(422, __('URL is required.'));
        }

        $payload = RemoteMediaFetcher::fetch($url);
        if (! $payload || $payload['binary'] === '') {
            abort(404, __('Could not fetch media from the provided URL.'));
        }

        $maxBytes = 150 * 1024 * 1024;
        if (strlen($payload['binary']) > $maxBytes) {
            abort(413, __('Media file is too large to import.'));
        }

        $mimeType = $payload['mime'] ?: 'application/octet-stream';
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $basename = basename(is_string($path) ? $path : '') ?: 'media';
        $basename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $basename) ?: 'media';

        return response($payload['binary'], 200, [
            'Content-Type'           => $mimeType,
            'Content-Length'         => (string) strlen($payload['binary']),
            'Content-Disposition'    => 'inline; filename="' . $basename . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
            'Pragma'                 => 'no-cache',
        ]);
    }
}
