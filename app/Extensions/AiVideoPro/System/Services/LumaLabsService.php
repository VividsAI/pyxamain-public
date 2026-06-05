<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System\Services;

use App\Helpers\Classes\ApiHelper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class LumaLabsService
{
    private const BASE_URL = 'https://api.lumalabs.ai/dream-machine/v1';

    /**
     * Submit a video generation request to the Luma Labs API.
     *
     * @param  array<string,mixed>  $params
     *   - prompt        string (required)
     *   - model         string  'ray-2' | 'ray-flash-2'  (default 'ray-2')
     *   - resolution    string  '540p' | '720p' | '1080p' | '4k' (default '540p')
     *   - duration      string  '5s' | '9s'  (default '5s')
     *   - aspect_ratio  string  '1:1' | '16:9' | '9:16' | '4:3' | '3:4' | '21:9' | '9:21' (default '16:9')
     *   - loop          bool
     *   - keyframes     array   [ 'frame0' => ['type' => 'image', 'url' => '...'],
     *                             'frame1' => [...] ]
     */
    public static function generate(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/generations/video';

        $payload = [
            'generation_type' => 'video',
            'prompt'          => $params['prompt'] ?? '',
            'model'           => $params['model'] ?? 'ray-2',
            'resolution'      => $params['resolution'] ?? '540p',
            'duration'        => $params['duration'] ?? '5s',
            'aspect_ratio'    => $params['aspect_ratio'] ?? '16:9',
        ];

        if (isset($params['loop'])) {
            $payload['loop'] = filter_var($params['loop'], FILTER_VALIDATE_BOOLEAN);
        }

        if (! empty($params['keyframes']) && is_array($params['keyframes'])) {
            $payload['keyframes'] = $params['keyframes'];
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setLumaLabsKey(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ])->timeout(540)->post($endpoint, $payload);

        $data = $response->json() ?? [];

        if ($response->failed()) {
            $message = $data['message'] ?? $data['detail'] ?? $data['error'] ?? __('Luma Labs API request failed');
            Log::error('Luma Labs generate failed', [
                'status'   => $response->status(),
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $data,
            ]);
            throw new RuntimeException(is_string($message) ? $message : json_encode($message));
        }

        return $data;
    }

    /**
     * Poll status of a queued generation.
     *
     * Returns the generation object; key 'state' can be:
     *   'queued' | 'dreaming' | 'completed' | 'failed'
     * When completed, 'assets.video' contains the video URL.
     */
    public static function getStatus(string $generationId): array
    {
        if ($generationId === '') {
            throw new RuntimeException(__('Luma Labs generation ID is required.'));
        }

        $endpoint = self::BASE_URL . '/generations/' . $generationId;

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setLumaLabsKey(),
            'Accept'        => 'application/json',
        ])->timeout(60)->get($endpoint);

        $data = $response->json() ?? [];

        if ($response->failed()) {
            $message = $data['message'] ?? $data['detail'] ?? $data['error'] ?? __('Luma Labs status request failed');
            Log::error('Luma Labs status failed', [
                'status'        => $response->status(),
                'endpoint'      => $endpoint,
                'generation_id' => $generationId,
                'response'      => $data,
            ]);
            throw new RuntimeException(is_string($message) ? $message : json_encode($message));
        }

        return $data;
    }

    /**
     * Add AI-generated audio to an existing completed video generation.
     *
     * POST body targets the **original** video generation id. The JSON response often includes a
     * **new** `id` (and `dreaming` / `queued` state); poll {@see getStatus()} on that new id for the muxed file.
     *
     * @see https://docs.lumalabs.ai/reference/addaudiotogeneration — POST /generations/{id}/audio
     *
     * @param  array<string, mixed>  $params prompt (required), negative_prompt (optional), callback_url (optional)
     * @return array<string, mixed>  Decoded body; check `id` and `state`.
     */
    public static function addAudioToGeneration(string $generationId, array $params = []): array
    {
        if ($generationId === '') {
            throw new RuntimeException(__('Luma Labs generation ID is required.'));
        }

        // OpenAPI uses /audio; some docs show /add-audio. POST to the parent path returns 405.
        $endpoints = [
            self::BASE_URL . '/generations/' . $generationId . '/audio',
            self::BASE_URL . '/generations/' . $generationId . '/add-audio',
        ];

        $prompt = (string) ($params['prompt'] ?? '');
        if ($prompt === '') {
            throw new RuntimeException(__('Audio prompt is required for Luma Labs add-audio.'));
        }

        $payload = [
            'generation_type' => 'add_audio',
            'prompt'          => $prompt,
        ];

        if (! empty($params['negative_prompt'])) {
            $payload['negative_prompt'] = (string) $params['negative_prompt'];
        }

        Log::info('Luma Labs add-audio request', [
            'generation_id' => $generationId,
            'prompt_length' => strlen($prompt),
            'prompt_preview' => mb_substr($prompt, 0, 200),
        ]);
        if (! empty($params['callback_url'])) {
            $payload['callback_url'] = (string) $params['callback_url'];
        }

        $response = null;
        foreach ($endpoints as $endpoint) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setLumaLabsKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ])->timeout(120)->post($endpoint, $payload);

            if ($response->successful()) {
                break;
            }

            // Try alternate path only on route-not-found.
            if ($response->status() === 404 && $endpoint !== $endpoints[array_key_last($endpoints)]) {
                continue;
            }

            $data = $response->json() ?? [];
            $message = $data['message'] ?? $data['detail'] ?? $data['error'] ?? __('Luma Labs add-audio request failed');
            Log::error('Luma Labs add-audio failed', [
                'status'          => $response->status(),
                'endpoint'        => $endpoint,
                'payload'         => $payload,
                'response'        => $data,
                'generation_id'   => $generationId,
            ]);
            throw new RuntimeException(is_string($message) ? $message : json_encode($message));
        }

        $data = $response?->json() ?? [];

        return is_array($data) ? $data : [];
    }
}
