<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System\Services;

use App\Helpers\Classes\ApiHelper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FalService
{
    private const BASE_QUEUE_URL = 'https://queue.fal.run/';

    /**
     * Generic helper to submit a queued video request to fal.ai.
     *
     * @param string $endpointId fal endpoint id, e.g. "fal-ai/sora-2/image-to-video"
     * @param array<string,mixed> $input Request body for the "input" field
     */
    public static function generate(string $endpointId, array $input): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        if ($endpointId === '') {
            throw new RuntimeException(__('Fal endpoint id is required.'));
        }

        $endpoint = rtrim(self::BASE_QUEUE_URL, '/') . '/' . ltrim($endpointId, '/');
        $payload = $input;

        $response = Http::withHeaders([
            'Authorization' => 'Key ' . ApiHelper::setFalAIKey(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ])->timeout(540)->post($endpoint, $payload);

        $data = $response->json() ?? [];

        if ($response->failed()) {
            Log::error('Fal video generate failed', [
                'status'   => $response->status(),
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $data,
            ]);

            throw new RuntimeException(self::normalizeErrorMessage($data, __('Fal video API request failed')));
        }

        return $data;
    }

    /**
     * Ensure we always throw with a string message (Fal can return detail as string or array).
     */
    private static function normalizeErrorMessage(array $data, string $fallback): string
    {
        $detail = $data['detail'] ?? $data['message'] ?? null;
        if (is_string($detail)) {
            return $detail;
        }
        if (is_array($detail)) {
            $parts = [];
            foreach ($detail as $item) {
                if (is_array($item) && isset($item['msg'], $item['loc'])) {
                    $parts[] = implode(': ', (array) $item['loc']) . ' — ' . $item['msg'];
                } else {
                    $parts[] = json_encode($item, JSON_THROW_ON_ERROR);
                }
            }
            return implode('; ', $parts);
        }
        return $fallback;
    }

    /**
     * For status/result polling, Fal uses the base path fal-ai/sora-2 (not the full model path).
     * Docs: GET https://queue.fal.run/fal-ai/sora-2/requests/{requestId}/status
     */
    private static function requestsEndpointId(string $endpointId): string
    {
        if (! str_starts_with($endpointId, 'fal-ai/sora-2')) {
            return $endpointId;
        }
        return 'fal-ai/sora-2';
    }

    /**
     * Fetch queue status for a given request.
     *
     * Fal docs: GET https://queue.fal.run/{endpointId}/requests/{requestId}/status
     * Use the same endpoint id as submit (e.g. fal-ai/sora-2/image-to-video/pro).
     */
    public static function getStatus(string $endpointId, string $requestId, bool $logs = false): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 300);

        if ($endpointId === '' || $requestId === '') {
            throw new RuntimeException(__('Fal endpoint id and request id are required.'));
        }

        $base = self::requestsEndpointId($endpointId);
        $endpoint = rtrim(self::BASE_QUEUE_URL, '/') . '/' . ltrim($base, '/') . '/requests/' . $requestId . '/status';
        if ($logs) {
            $endpoint .= '?logs=true';
        }

        $response = Http::withHeaders([
            'Authorization' => 'Key ' . ApiHelper::setFalAIKey(),
            'Accept'        => 'application/json',
        ])->timeout(300)->get($endpoint);

        $data = $response->json() ?? [];

        if ($response->failed()) {
            Log::error('Fal video status failed', [
                'status'   => $response->status(),
                'endpoint' => $endpoint,
                'response' => $data,
            ]);

            throw new RuntimeException(self::normalizeErrorMessage($data, __('Fal video status request failed')));
        }

        return $data;
    }

    /**
     * Fetch final result for a given request.
     *
     * Fal docs: GET https://queue.fal.run/{endpointId}/requests/{requestId}
     * Use the same endpoint id as submit (e.g. fal-ai/sora-2/image-to-video/pro).
     */
    public static function getResult(string $endpointId, string $requestId): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 300);

        if ($endpointId === '' || $requestId === '') {
            throw new RuntimeException(__('Fal endpoint id and request id are required.'));
        }

        $base = self::requestsEndpointId($endpointId);
        $endpoint = rtrim(self::BASE_QUEUE_URL, '/') . '/' . ltrim($base, '/') . '/requests/' . $requestId;

        $response = Http::withHeaders([
            'Authorization' => 'Key ' . ApiHelper::setFalAIKey(),
            'Accept'        => 'application/json',
        ])->timeout(300)->get($endpoint);

        $data = $response->json() ?? [];

        if ($response->failed()) {
            $detail = $data['detail'] ?? null;
            $stillInProgress = is_string($detail) && stripos($detail, 'still in progress') !== false;

            // Fal can return 400 with detail \"Request is still in progress\"; treat as non-fatal so caller keeps polling.
            if ($stillInProgress) {
          
                return $data;
            }

            Log::error('Fal video result failed', [
                'status'   => $response->status(),
                'endpoint' => $endpoint,
                'response' => $data,
            ]);

            throw new RuntimeException(self::normalizeErrorMessage($data, __('Fal video result request failed')));
        }

        return $data;
    }
}

