<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System\Services;

use App\Extensions\AiVideoPro\System\Support\VideoGenerationUserMessages;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Exception;

class KieAIService
{
    public const BASE_URL = 'https://api.kie.ai';

    public const FILE_UPLOAD_BASE_URL = 'https://kieai.redpandaai.co';

    /** Wan V2V source video limit per KIE docs (10MB). */
    private const WAN_V2V_MAX_VIDEO_BYTES = 10 * 1024 * 1024;

    public const LONG_RUNNING_MAX_EXECUTION_SECONDS = 540;

    /**
     * Prevent PHP max_execution_time from aborting multi-upload + API generation flows.
     */
    public static function prepareLongRunningRequest(): void
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', (string) self::LONG_RUNNING_MAX_EXECUTION_SECONDS);
        @ignore_user_abort(true);
    }

    /**
     * Map known Kie.ai provider errors to user-facing messages.
     */
    public static function mapUserFacingError(?string $message): string
    {
        return VideoGenerationUserMessages::map($message);
    }

    /**
     * Generate video using Kie.ai API for Sora models
     */
    public static function generateSora(array $params): array
    {
        self::prepareLongRunningRequest();

        // Model should already be mapped in controller, but keep fallback logic
        $model = $params['model'] ?? 'sora-2-pro-text-to-video';
        $originalModel = $params['original_model'] ?? $params['model'] ?? 'sora-2';
        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';

        // Verify model is already in Kie.ai format (should be done in controller)
        // If not, apply mapping as fallback
        $hasImage = isset($params['image_url']) && $params['image_url'];
        
        // Only apply mapping if model is not already in Kie.ai format
        if ($originalModel === 'sora-2-pro') {
            $model = $hasImage ? 'sora-2-pro-image-to-video' : 'sora-2-pro-text-to-video';
        } elseif ($originalModel === 'sora-2-pro-storyboard') {
            $model = 'sora-2-pro-storyboard';
        } elseif ($originalModel === 'sora-2') {
            $model = $hasImage ? 'sora-2-image-to-video-stable' : 'sora-2-text-to-video-stable';
        }
        
        // Build input based on model type
        if ($model === 'sora-2-pro-storyboard') {
            $input = self::buildSoraStoryboardInput($params);
        } elseif (str_contains($model, 'sora-2-pro')) {
            // For sora-2-pro-text-to-video and sora-2-pro-image-to-video
            $input = self::buildSoraStandardInput($params, $model);
        } else {
            // For sora-2 (basic model)
            $input = self::buildSoraStandardInput($params, $model);
        }

        // Ensure input is not empty
        if (empty($input)) {
            throw new RuntimeException(__('Input cannot be empty'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        // Check for 422 Unprocessable Entity - validation errors
        // Check both HTTP status code and JSON code field
        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            // Throw the API error message directly for 422 errors
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');

            Log::error('Kie.ai Sora API request failed', [
                'status'        => $statusCode,
                'code'          => $responseCode,
                'endpoint'      => $endpoint,
                'model'         => $model,
                'original_model' => $params['model'] ?? 'unknown',
                'payload'       => $payload,
                'payload_json'  => json_encode($payload, JSON_PRETTY_PRINT),
                'response'      => $responseData,
                'response_body' => $response->body(),
                'error'         => $errorMessage,
            ]);

            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for Wan 2.6 Text-to-Video.
     * Model: wan/2-6-text-to-video. Input: prompt, duration (5|10|15), resolution (720p|1080p).
     */
    public static function generateWan(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'wan/2-6-text-to-video';
        $input = self::buildWanInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Wan API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for Wan 2.7 Text-to-Video.
     * Model: wan/2-7-text-to-video. Input: prompt, resolution, ratio, duration, optional audio_url, etc.
     */
    public static function generateWan27TextToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = ModelConfigurationService::getWan27KieModel($params['feature'] ?? 'wan/2-7-text-to-video');
        $input = self::buildWan27TextToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Wan 2.7 Text to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Wan 2.7 Text to Video request failed');
            Log::error('Kie.ai Wan 2.7 Text to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.7 Text-to-Video.
     */
    private static function buildWan27TextToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $seconds = (int) ($params['wan27_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 2) {
            $seconds = 2;
        }
        if ($seconds > 15) {
            $seconds = 15;
        }

        $resolution = $params['wan27_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $ratio = $params['wan27_ratio'] ?? $params['ratio'] ?? '16:9';
        $validRatios = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($ratio, $validRatios, true)) {
            $ratio = '16:9';
        }

        $input = [
            'prompt'        => $prompt,
            'resolution'    => $resolution,
            'ratio'         => $ratio,
            'duration'      => $seconds,
            'watermark'     => filter_var($params['wan27_watermark'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        $negativePrompt = trim($params['wan27_negative_prompt'] ?? '');
        if ($negativePrompt !== '') {
            $input['negative_prompt'] = mb_substr($negativePrompt, 0, 500);
        }

        if (! empty($params['wan27_audio_url']) && is_string($params['wan27_audio_url'])) {
            $input['audio_url'] = self::resolveWanMediaUrl(
                $params['wan27_audio_url'],
                'audio/wan-2-7-text-to-video',
                __('Your audio file is unavailable, please replace it.')
            );
        }

        if (isset($params['wan27_seed']) && $params['wan27_seed'] !== '' && $params['wan27_seed'] !== null) {
            $seed = (int) $params['wan27_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for Wan 2.7 Image-to-Video.
     * Model: wan/2-7-image-to-video. Input: prompt, optional frames/clip/audio, resolution, duration, etc.
     */
    public static function generateWan27ImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = ModelConfigurationService::getWan27KieModel($params['feature'] ?? 'wan/2-7-image-to-video');
        $input = self::buildWan27ImageToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Wan 2.7 Image to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Wan 2.7 Image to Video request failed');
            Log::error('Kie.ai Wan 2.7 Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.7 Image-to-Video.
     */
    private static function buildWan27ImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $seconds = (int) ($params['wan27_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 2) {
            $seconds = 2;
        }
        if ($seconds > 15) {
            $seconds = 15;
        }

        $resolution = $params['wan27_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $input = [
            'prompt'     => mb_substr($prompt, 0, 5000),
            'resolution' => $resolution,
            'duration'   => $seconds,
            'watermark'  => filter_var($params['wan27_watermark'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        $negativePrompt = trim($params['wan27_negative_prompt'] ?? '');
        if ($negativePrompt !== '') {
            $input['negative_prompt'] = mb_substr($negativePrompt, 0, 500);
        }

        if (! empty($params['wan27_first_frame_url']) && is_string($params['wan27_first_frame_url'])) {
            $input['first_frame_url'] = self::resolveWanMediaUrl(
                $params['wan27_first_frame_url'],
                'images/wan-2-7-image-to-video',
                __('Your first frame image is unavailable, please replace it.')
            );
        }

        if (! empty($params['wan27_last_frame_url']) && is_string($params['wan27_last_frame_url'])) {
            $input['last_frame_url'] = self::resolveWanMediaUrl(
                $params['wan27_last_frame_url'],
                'images/wan-2-7-image-to-video',
                __('Your last frame image is unavailable, please replace it.')
            );
        }

        if (! empty($params['wan27_first_clip_url']) && is_string($params['wan27_first_clip_url'])) {
            $input['first_clip_url'] = self::resolveWanMediaUrl(
                $params['wan27_first_clip_url'],
                'videos/wan-2-7-image-to-video',
                __('Your video clip is unavailable, please replace it.')
            );
        }

        if (! empty($params['wan27_driving_audio_url']) && is_string($params['wan27_driving_audio_url'])) {
            $input['driving_audio_url'] = self::resolveWanMediaUrl(
                $params['wan27_driving_audio_url'],
                'audio/wan-2-7-image-to-video',
                __('Your driving audio file is unavailable, please replace it.')
            );
        }

        if (isset($params['wan27_seed']) && $params['wan27_seed'] !== '' && $params['wan27_seed'] !== null) {
            $seed = (int) $params['wan27_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for Wan 2.7 Reference-to-Video.
     * Model: wan/2-7-r2v.
     */
    public static function generateWan27R2v(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = ModelConfigurationService::getWan27KieModel($params['feature'] ?? 'wan/2-7-r2v');
        $input = self::buildWan27R2vInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Wan 2.7 Reference to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Wan 2.7 Reference to Video request failed');
            Log::error('Kie.ai Wan 2.7 Reference to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.7 Reference-to-Video.
     */
    private static function buildWan27R2vInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $seconds = (int) ($params['wan27_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 2) {
            $seconds = 2;
        }
        if ($seconds > 10) {
            $seconds = 10;
        }

        $resolution = $params['wan27_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $ratio = $params['wan27_ratio'] ?? $params['aspect_ratio'] ?? '16:9';
        $validRatios = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($ratio, $validRatios, true)) {
            $ratio = '16:9';
        }

        $referenceImages = [];
        $rawImages = $params['wan27_reference_image'] ?? [];
        if (! is_array($rawImages)) {
            $rawImages = $rawImages ? [$rawImages] : [];
        }
        foreach (array_slice($rawImages, 0, 5) as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }
            $referenceImages[] = self::resolveWanMediaUrl(
                $url,
                'images/wan-2-7-r2v',
                __('Your reference image is unavailable, please replace it.')
            );
        }

        $referenceVideos = [];
        $rawVideos = $params['wan27_reference_video'] ?? [];
        if (! is_array($rawVideos)) {
            $rawVideos = $rawVideos ? [$rawVideos] : [];
        }
        foreach (array_slice($rawVideos, 0, 5) as $url) {
            if (! is_string($url) || trim($url) === '') {
                continue;
            }
            $referenceVideos[] = self::resolveWanMediaUrl(
                $url,
                'videos/wan-2-7-r2v',
                __('Your reference video is unavailable, please replace it.')
            );
        }

        $input = [
            'prompt'     => mb_substr($prompt, 0, 5000),
            'resolution' => $resolution,
            'aspect_ratio' => $ratio,
            'duration'   => $seconds,
            'watermark'  => filter_var($params['wan27_watermark'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        if ($referenceImages !== []) {
            $input['reference_image'] = $referenceImages;
        }

        if ($referenceVideos !== []) {
            $input['reference_video'] = $referenceVideos;
        }

        $negativePrompt = trim($params['wan27_negative_prompt'] ?? '');
        if ($negativePrompt !== '') {
            $input['negative_prompt'] = mb_substr($negativePrompt, 0, 500);
        }

        if (! empty($params['wan27_first_frame']) && is_string($params['wan27_first_frame'])) {
            $input['first_frame'] = self::resolveWanMediaUrl(
                $params['wan27_first_frame'],
                'images/wan-2-7-r2v',
                __('Your first frame image is unavailable, please replace it.')
            );
        }

        if (! empty($params['wan27_reference_voice']) && is_string($params['wan27_reference_voice'])) {
            $input['reference_voice'] = self::resolveWanMediaUrl(
                $params['wan27_reference_voice'],
                'audio/wan-2-7-r2v',
                __('Your reference voice file is unavailable, please replace it.')
            );
        }

        if (isset($params['wan27_seed']) && $params['wan27_seed'] !== '' && $params['wan27_seed'] !== null) {
            $seed = (int) $params['wan27_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for Wan 2.7 Video Edit.
     * Model: wan/2-7-videoedit.
     */
    public static function generateWan27VideoEdit(array $params): array
    {
        self::prepareLongRunningRequest();

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = ModelConfigurationService::getWan27KieModel($params['feature'] ?? 'wan/2-7-videoedit');
        $input = self::buildWan27VideoEditInput($params);

        if (empty($input['video_url']) || ! is_string($input['video_url'])) {
            throw new RuntimeException(__('Source video is required for Wan 2.7 Video Edit.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Wan 2.7 Video Edit request failed');
            Log::error('Kie.ai Wan 2.7 Video Edit request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.7 Video Edit.
     */
    private static function buildWan27VideoEditInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $resolution = $params['wan27_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $ratio = $params['wan27_ratio'] ?? $params['aspect_ratio'] ?? '16:9';
        $validRatios = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($ratio, $validRatios, true)) {
            $ratio = '16:9';
        }

        $audioSetting = $params['wan27_audio_setting'] ?? 'auto';
        if (! in_array($audioSetting, ['auto', 'origin'], true)) {
            $audioSetting = 'auto';
        }

        $duration = (int) ($params['wan27_duration'] ?? 5);
        if ($duration < 0) {
            $duration = 0;
        }
        if ($duration > 10) {
            $duration = 10;
        }
        if ($duration > 0 && $duration < 2) {
            $duration = 2;
        }

        $videoUrl = null;
        if (! empty($params['wan27_video_url']) && is_string($params['wan27_video_url'])) {
            $videoUrl = self::resolveWanMediaUrl(
                $params['wan27_video_url'],
                'videos/wan-2-7-videoedit',
                __('Your source video is unavailable, please replace it.')
            );
        }

        $input = [
            'resolution'    => $resolution,
            'aspect_ratio'  => $ratio,
            'duration'      => $duration,
            'audio_setting' => $audioSetting,
            'watermark'     => filter_var($params['wan27_watermark'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        if ($videoUrl !== null) {
            $input['video_url'] = $videoUrl;
        }

        if ($prompt !== '') {
            $input['prompt'] = mb_substr($prompt, 0, 5000);
        }

        $negativePrompt = trim($params['wan27_negative_prompt'] ?? '');
        if ($negativePrompt !== '') {
            $input['negative_prompt'] = mb_substr($negativePrompt, 0, 500);
        }

        if (! empty($params['wan27_reference_image']) && is_string($params['wan27_reference_image'])) {
            $input['reference_image'] = self::resolveWanMediaUrl(
                $params['wan27_reference_image'],
                'images/wan-2-7-videoedit',
                __('Your reference image is unavailable, please replace it.')
            );
        }

        if (isset($params['wan27_seed']) && $params['wan27_seed'] !== '' && $params['wan27_seed'] !== null) {
            $seed = (int) $params['wan27_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Create a Gemini Omni Audio voice profile (synchronous).
     * POST /api/v1/omni/audio/create — returns kieAudioId for use in video audio_ids.
     */
    public static function createGeminiOmniAudio(array $params): array
    {
        self::prepareLongRunningRequest();

        $presetVoice = trim((string) ($params['preset_voice'] ?? $params['audio_id'] ?? ''));
        $name = trim((string) ($params['name'] ?? ''));
        if ($presetVoice === '' || $name === '') {
            throw new RuntimeException(__('Preset voice and name are required for Gemini Omni Audio.'));
        }

        $payload = [
            'audio_id' => $presetVoice,
            'name'     => mb_substr($name, 0, 210),
        ];

        $voiceDescription = trim((string) ($params['voice_description'] ?? ''));
        if ($voiceDescription !== '') {
            $payload['voice_description'] = mb_substr($voiceDescription, 0, 20000);
        }

        $exampleDialogue = trim((string) ($params['example_dialogue'] ?? ''));
        if ($exampleDialogue !== '') {
            $payload['example_dialogue'] = mb_substr($exampleDialogue, 0, 120);
        }

        $endpoint = self::BASE_URL . '/api/v1/omni/audio/create';

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(120)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Gemini Omni Audio request failed');
            Log::error('Kie.ai Gemini Omni Audio request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        $apiCode = $responseData['code'] ?? null;
        if ($apiCode !== null && ! in_array((int) $apiCode, [0, 200], true)) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? __('Kie.ai Gemini Omni Audio request failed');
            Log::error('Kie.ai Gemini Omni Audio API error code', [
                'code'     => $apiCode,
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);
            throw new RuntimeException((string) $errorMessage);
        }

        $data = is_array($responseData['data'] ?? null) ? $responseData['data'] : [];
        $kieAudioId = self::extractGeminiOmniAudioId($data, $presetVoice);

        if ($kieAudioId === null) {
            $taskId = $data['taskId'] ?? $responseData['taskId'] ?? null;
            if (is_string($taskId) && $taskId !== '') {
                return self::waitForGeminiOmniAudioResult($taskId, $payload['name']);
            }

            Log::error('Kie.ai Gemini Omni Audio missing audio ID in response', [
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);

            $errorMessage = $responseData['msg'] ?? __('Gemini Omni Audio did not return an audio ID.');
            throw new RuntimeException((string) $errorMessage);
        }

        return [
            'kie_audio_id' => $kieAudioId,
            'name'         => $data['name'] ?? $payload['name'],
            'raw'          => $responseData,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function extractGeminiOmniAudioId(array $payload, ?string $presetVoice = null): ?string
    {
        foreach (['kieAudioId', 'kie_audio_id', 'audioId', 'id'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        $audioId = $payload['audio_id'] ?? null;
        if (is_string($audioId) && $audioId !== '' && ($presetVoice === null || strcasecmp($audioId, $presetVoice) !== 0)) {
            return $audioId;
        }

        if (isset($payload['resultJson'])) {
            $resultJson = is_string($payload['resultJson']) ? json_decode($payload['resultJson'], true) : $payload['resultJson'];
            if (is_array($resultJson)) {
                return self::extractGeminiOmniAudioId($resultJson, $presetVoice);
            }
        }

        foreach (['result', 'response', 'output', 'data'] as $nestedKey) {
            if (isset($payload[$nestedKey]) && is_array($payload[$nestedKey])) {
                $nested = self::extractGeminiOmniAudioId($payload[$nestedKey], $presetVoice);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }

        return null;
    }

    /**
     * @return array{kie_audio_id: string, name: string, raw: array<string, mixed>}
     */
    private static function waitForGeminiOmniAudioResult(string $taskId, string $fallbackName): array
    {
        $maxAttempts = 45;
        $lastStatus = [];

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                sleep(2);
            }

            try {
                $lastStatus = self::getStatus($taskId, null, 'gemini-omni-audio');
            } catch (Exception $e) {
                if ($attempt >= $maxAttempts - 1) {
                    throw new RuntimeException($e->getMessage());
                }

                continue;
            }

            $kieAudioId = self::extractGeminiOmniAudioId($lastStatus);
            if ($kieAudioId !== null) {
                return [
                    'kie_audio_id' => $kieAudioId,
                    'name'         => is_string($lastStatus['name'] ?? null) ? $lastStatus['name'] : $fallbackName,
                    'raw'          => $lastStatus,
                ];
            }

            $state = strtolower((string) ($lastStatus['state'] ?? $lastStatus['status'] ?? ''));
            $successFlag = $lastStatus['successFlag'] ?? $lastStatus['data']['successFlag'] ?? null;

            if (in_array($state, ['failed', 'error', 'failure', 'fail'], true)
                || (isset($successFlag) && (string) $successFlag === '3')) {
                $failMsg = $lastStatus['failMsg']
                    ?? $lastStatus['fail_msg']
                    ?? $lastStatus['errorMessage']
                    ?? $lastStatus['msg']
                    ?? __('Gemini Omni Audio generation failed.');

                throw new RuntimeException((string) $failMsg);
            }
        }

        Log::error('Kie.ai Gemini Omni Audio polling timed out', [
            'task_id'     => $taskId,
            'last_status' => $lastStatus,
        ]);

        throw new RuntimeException(__('Gemini Omni Audio timed out while waiting for the audio ID.'));
    }

    /**
     * Create a Gemini Omni Character profile.
     * POST /api/v1/omni/character/create — returns characterId for use in video character_ids.
     */
    public static function createGeminiOmniCharacter(array $params): array
    {
        self::prepareLongRunningRequest();

        $descriptions = trim((string) ($params['descriptions'] ?? ''));
        if ($descriptions === '') {
            throw new RuntimeException(__('Character description is required for Gemini Omni Character.'));
        }

        $imageUrls = $params['image_urls'] ?? [];
        if (! is_array($imageUrls)) {
            $imageUrls = $imageUrls ? [$imageUrls] : [];
        }
        $imageUrls = array_values(array_filter(array_map('strval', $imageUrls)));
        if (count($imageUrls) !== 1) {
            throw new RuntimeException(__('Exactly one reference image URL is required for Gemini Omni Character.'));
        }

        $payload = [
            'descriptions' => mb_substr($descriptions, 0, 20000),
            'image_urls'   => [$imageUrls[0]],
        ];

        $characterName = trim((string) ($params['character_name'] ?? ''));
        if ($characterName !== '') {
            $payload['character_name'] = mb_substr($characterName, 0, 210);
        }

        $audioIds = $params['audio_ids'] ?? [];
        if (! is_array($audioIds)) {
            $audioIds = self::parseGeminiOmniIdList($audioIds);
        }
        $audioIds = array_values(array_filter(array_map('strval', $audioIds)));
        if ($audioIds !== []) {
            $payload['audio_ids'] = array_slice($audioIds, 0, 3);
        }

        $endpoint = self::BASE_URL . '/api/v1/omni/character/create';

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(120)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Gemini Omni Character request failed');
            Log::error('Kie.ai Gemini Omni Character request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        $apiCode = $responseData['code'] ?? null;
        if ($apiCode !== null && ! in_array((int) $apiCode, [0, 200], true)) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? __('Kie.ai Gemini Omni Character request failed');
            Log::error('Kie.ai Gemini Omni Character API error code', [
                'code'     => $apiCode,
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);
            throw new RuntimeException((string) $errorMessage);
        }

        $data = is_array($responseData['data'] ?? null) ? $responseData['data'] : [];
        $characterId = self::extractGeminiOmniCharacterId($data);

        if ($characterId === null) {
            $taskId = $data['taskId'] ?? $responseData['taskId'] ?? null;
            if (is_string($taskId) && $taskId !== '') {
                return self::waitForGeminiOmniCharacterResult($taskId, $characterName !== '' ? $characterName : $descriptions);
            }

            Log::error('Kie.ai Gemini Omni Character missing character ID in response', [
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
            ]);

            $errorMessage = $responseData['msg'] ?? __('Gemini Omni Character did not return a character ID.');
            throw new RuntimeException((string) $errorMessage);
        }

        return [
            'kie_character_id' => $characterId,
            'character_name'   => $data['characterName'] ?? $data['character_name'] ?? ($payload['character_name'] ?? null),
            'image_url'        => $data['imageUrl'] ?? $data['image_url'] ?? $imageUrls[0],
            'raw'              => $responseData,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function extractGeminiOmniCharacterId(array $payload): ?string
    {
        foreach (['characterId', 'character_id', 'kieCharacterId', 'kie_character_id', 'id'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        if (isset($payload['resultJson'])) {
            $resultJson = is_string($payload['resultJson']) ? json_decode($payload['resultJson'], true) : $payload['resultJson'];
            if (is_array($resultJson)) {
                return self::extractGeminiOmniCharacterId($resultJson);
            }
        }

        foreach (['result', 'response', 'output', 'data'] as $nestedKey) {
            if (isset($payload[$nestedKey]) && is_array($payload[$nestedKey])) {
                $nested = self::extractGeminiOmniCharacterId($payload[$nestedKey]);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }

        return null;
    }

    /**
     * @return array{kie_character_id: string, character_name: string, image_url: ?string, raw: array<string, mixed>}
     */
    private static function waitForGeminiOmniCharacterResult(string $taskId, string $fallbackName): array
    {
        $maxAttempts = 45;
        $lastStatus = [];

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            if ($attempt > 0) {
                sleep(2);
            }

            try {
                $lastStatus = self::getStatus($taskId, null, 'gemini-omni-character');
            } catch (Exception $e) {
                if ($attempt >= $maxAttempts - 1) {
                    throw new RuntimeException($e->getMessage());
                }

                continue;
            }

            $characterId = self::extractGeminiOmniCharacterId($lastStatus);
            if ($characterId !== null) {
                return [
                    'kie_character_id' => $characterId,
                    'character_name'   => is_string($lastStatus['characterName'] ?? $lastStatus['character_name'] ?? null)
                        ? ($lastStatus['characterName'] ?? $lastStatus['character_name'])
                        : $fallbackName,
                    'image_url'        => $lastStatus['imageUrl'] ?? $lastStatus['image_url'] ?? null,
                    'raw'              => $lastStatus,
                ];
            }

            $state = strtolower((string) ($lastStatus['state'] ?? $lastStatus['status'] ?? ''));
            $successFlag = $lastStatus['successFlag'] ?? $lastStatus['data']['successFlag'] ?? null;

            if (in_array($state, ['failed', 'error', 'failure', 'fail'], true)
                || (isset($successFlag) && (string) $successFlag === '3')) {
                $failMsg = $lastStatus['failMsg']
                    ?? $lastStatus['fail_msg']
                    ?? $lastStatus['errorMessage']
                    ?? $lastStatus['msg']
                    ?? __('Gemini Omni Character generation failed.');

                throw new RuntimeException((string) $failMsg);
            }
        }

        Log::error('Kie.ai Gemini Omni Character polling timed out', [
            'task_id'     => $taskId,
            'last_status' => $lastStatus,
        ]);

        throw new RuntimeException(__('Gemini Omni Character timed out while waiting for the character ID.'));
    }

    /**
     * Generate video using Kie.ai API for Gemini Omni Video.
     * Model: gemini-omni-video.
     */
    public static function generateGeminiOmniVideo(array $params): array
    {
        self::prepareLongRunningRequest();

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'gemini-omni-video';
        $input = self::buildGeminiOmniVideoInput($params);

        if (empty($input['prompt']) || ! is_string($input['prompt'])) {
            throw new RuntimeException(__('Prompt is required for Gemini Omni Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Gemini Omni Video request failed');
            Log::error('Kie.ai Gemini Omni Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Gemini Omni Video.
     */
    private static function buildGeminiOmniVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        if ($prompt !== '') {
            $prompt = mb_substr($prompt, 0, 20000);
        }

        $duration = (string) ($params['gemini_omni_duration'] ?? '8');
        if (! in_array($duration, ['4', '6', '8', '10'], true)) {
            $duration = '8';
        }

        $resolution = strtolower((string) ($params['gemini_omni_resolution'] ?? '720p'));
        if (! in_array($resolution, ['720p', '1080p', '4k'], true)) {
            $resolution = '720p';
        }

        $aspectRatio = (string) ($params['gemini_omni_aspect_ratio'] ?? '16:9');
        if (! in_array($aspectRatio, ['16:9', '9:16'], true)) {
            $aspectRatio = '16:9';
        }

        $input = [
            'prompt'       => $prompt,
            'duration'     => $duration,
            'resolution'   => $resolution,
            'aspect_ratio' => $aspectRatio,
        ];

        if (! empty($params['gemini_omni_image_urls']) && is_array($params['gemini_omni_image_urls'])) {
            $imageUrls = [];
            foreach ($params['gemini_omni_image_urls'] as $url) {
                if (is_string($url) && $url !== '') {
                    $imageUrls[] = self::resolveWanMediaUrl(
                        $url,
                        'images/gemini-omni-video',
                        __('Your reference image is unavailable, please replace it.')
                    );
                }
            }
            if ($imageUrls !== []) {
                $input['image_urls'] = array_slice($imageUrls, 0, 7);
            }
        }

        $audioIds = self::parseGeminiOmniIdList($params['gemini_omni_audio_ids'] ?? null);
        if ($audioIds !== []) {
            $input['audio_ids'] = array_slice($audioIds, 0, 3);
        }

        $characterIds = self::parseGeminiOmniIdList($params['gemini_omni_character_ids'] ?? null);
        if ($characterIds !== []) {
            $input['character_ids'] = array_slice($characterIds, 0, 3);
        }

        if (! empty($params['gemini_omni_video_url']) && is_string($params['gemini_omni_video_url'])) {
            $videoUrl = self::resolveWanMediaUrl(
                $params['gemini_omni_video_url'],
                'videos/gemini-omni-video',
                __('Your source video is unavailable, please replace it.')
            );
            $start = (float) ($params['gemini_omni_video_start'] ?? 0);
            $end = (float) ($params['gemini_omni_video_end'] ?? 10);
            if ($end <= $start) {
                $end = $start + 1;
            }
            if (($end - $start) > 10) {
                $end = $start + 10;
            }
            $input['video_list'] = [[
                'url'   => $videoUrl,
                'start' => $start,
                'ends'  => $end,
            ]];
        }

        if (isset($params['gemini_omni_seed']) && $params['gemini_omni_seed'] !== '' && $params['gemini_omni_seed'] !== null) {
            $seed = (int) $params['gemini_omni_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * @return array<int, string>
     */
    private static function parseGeminiOmniIdList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', array_map('strval', $value))));
        }

        $lines = preg_split('/\r\n|\r|\n|,/', (string) $value) ?: [];

        return array_values(array_filter(array_map('trim', $lines)));
    }

    /**
     * Build input for Wan 2.6 Text-to-Video. KIE API: prompt, duration ("5"|"10"|"15"), resolution ("720p"|"1080p").
     */
    private static function buildWanInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $seconds = (int) ($params['wan_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10, 15], true)) {
            $seconds = 5;
        }
        $resolution = $params['wan_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        return [
            'prompt'     => $prompt,
            'duration'   => (string) $seconds,
            'resolution' => $resolution,
        ];
    }

    /**
     * Generate video using Kie.ai API for Wan 2.6 Image-to-Video.
     * Model: wan/2-6-image-to-video. Input: prompt, image_urls, duration (5|10|15), resolution (720p|1080p).
     */
    public static function generateWanI2V(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'wan/2-6-image-to-video';
        $input = self::buildWanI2VInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }
        if (empty($input['image_urls']) || ! is_array($input['image_urls'])) {
            throw new RuntimeException(__('Image is required for image-to-video generation'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Wan I2V API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.6 Image-to-Video. KIE API: prompt, image_urls (array), duration, resolution.
     */
    private static function buildWanI2VInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $seconds = (int) ($params['wan_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10, 15], true)) {
            $seconds = 5;
        }
        $resolution = $params['wan_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $imageUrls = [];
        if (isset($params['image_url']) && $params['image_url']) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                $imageUrls[] = self::resolveWanMediaUrl(
                    $imageUrl,
                    'images/wan-2-6-image-to-video',
                    __('Your image file is unavailable, please replace it.')
                );
            }
        }

        return [
            'prompt'      => $prompt,
            'image_urls'  => $imageUrls,
            'duration'    => (string) $seconds,
            'resolution'  => $resolution,
        ];
    }

    /**
     * Generate video using Kie.ai API for Wan 2.6 Video-to-Video.
     * Model: wan/2-6-video-to-video. Input: prompt, video_urls (1–3 URLs), duration (5|10|15), resolution (720p|1080p).
     */
    public static function generateWanV2V(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'wan/2-6-video-to-video';
        $input = self::buildWanV2VInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }
        if (empty($input['video_urls']) || ! is_array($input['video_urls'])) {
            throw new RuntimeException(__('At least one video is required for video-to-video generation'));
        }
        if (count($input['video_urls']) > 3) {
            throw new RuntimeException(__('Maximum 3 videos allowed for video-to-video generation'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Wan V2V API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Wan 2.6 Video-to-Video. KIE API: prompt, video_urls (array, 1–3 URLs), duration, resolution.
     */
    private static function buildWanV2VInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $seconds = (int) ($params['wan_duration'] ?? $params['duration'] ?? 5);
        // Wan 2.6 V2V only supports 5 and 10 seconds (no 15s)
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }
        $resolution = $params['wan_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $videoUrls = $params['video_urls'] ?? [];
        if (! is_array($videoUrls)) {
            $videoUrls = [];
        }
        $videoUrls = array_slice(array_filter(array_values($videoUrls)), 0, 3);

        $kieVideoUrls = [];
        foreach ($videoUrls as $url) {
            if (! is_string($url) || ! self::isHttpUrl($url)) {
                continue;
            }
            $kieVideoUrls[] = self::resolveWanMediaUrl(
                $url,
                'videos/wan-2-6-video-to-video',
                __('Your video file is unavailable, please replace it.')
            );
        }

        return [
            'prompt'     => $prompt,
            'video_urls' => $kieVideoUrls,
            'duration'   => (string) $seconds,
            'resolution' => $resolution,
        ];
    }

    /**
     * Generate video using Kie.ai API for Bytedance V1 Pro Image-to-Video.
     * Model: bytedance/v1-pro-image-to-video. Input: prompt, image_url, resolution (480p|720p|1080p), duration (5s|10s), seed, enable_safety_checker.
     */
    public static function generateBytedanceV1ProImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model    = 'bytedance/v1-pro-image-to-video';
        $input    = self::buildBytedanceV1ProImageToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Bytedance V1 Pro Image to Video.'));
        }
        if (empty($input['image_url'])) {
            throw new RuntimeException(__('Image is required for Bytedance V1 Pro Image to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode   = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Bytedance V1 Pro Image to Video request failed');
            Log::error('Kie.ai Bytedance V1 Pro Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Bytedance V1 Pro Image-to-Video.
     */
    private static function buildBytedanceV1ProImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $imageUrl = $params['image_url'] ?? null;
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl[0] ?? null;
        }

        $seconds = (int) ($params['bytedance_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }

        $resolution = $params['bytedance_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p', '1080p'], true)) {
            $resolution = '720p';
        }

        $seed = (int) ($params['bytedance_seed'] ?? -1);
        if ($seed < -1) {
            $seed = -1;
        }
        if ($seed > 2147483647) {
            $seed = 2147483647;
        }

        $enableSafety = filter_var(
            $params['bytedance_enable_safety_checker'] ?? $params['enable_safety_checker'] ?? 'true',
            FILTER_VALIDATE_BOOLEAN
        );

        return [
            'prompt'               => $prompt,
            'image_url'            => $imageUrl,
            'resolution'           => $resolution,
            'duration'             => (string) $seconds,
            'seed'                 => $seed,
            'enable_safety_checker'=> $enableSafety,
        ];
    }

    /**
     * Generate video using Kie.ai API for Bytedance V1 Pro Fast Image-to-Video.
     * Model: bytedance/v1-pro-fast-image-to-video. Input: prompt, image_url, resolution (720p|1080p), duration (5s|10s).
     */
    public static function generateBytedanceV1ProFastImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model    = 'bytedance/v1-pro-fast-image-to-video';
        $input    = self::buildBytedanceV1ProFastImageToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Bytedance V1 Pro Fast Image to Video.'));
        }
        if (empty($input['image_url'])) {
            throw new RuntimeException(__('Image is required for Bytedance V1 Pro Fast Image to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode   = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Bytedance V1 Pro Fast Image to Video request failed');
            Log::error('Kie.ai Bytedance V1 Pro Fast Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Bytedance V1 Pro Fast Image-to-Video.
     */
    private static function buildBytedanceV1ProFastImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $imageUrl = $params['image_url'] ?? null;
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl[0] ?? null;
        }

        $seconds = (int) ($params['bytedance_fast_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }

        $resolution = $params['bytedance_fast_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p', '1080p'], true)) {
            $resolution = '720p';
        }

        return [
            'prompt'     => $prompt,
            'image_url'  => $imageUrl,
            'resolution' => $resolution,
            'duration'   => (string) $seconds,
        ];
    }

    /**
     * Generate video using Kie.ai API for Bytedance V1 Lite Image-to-Video.
     * Model: bytedance/v1-lite-image-to-video. Input: prompt, image_url, resolution, duration, seed, camera_fixed, optional end_image_url.
     */
    public static function generateBytedanceV1LiteImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model    = 'bytedance/v1-lite-image-to-video';
        $input    = self::buildBytedanceV1LiteImageToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Bytedance V1 Lite Image to Video.'));
        }
        if (empty($input['image_url'])) {
            throw new RuntimeException(__('Image is required for Bytedance V1 Lite Image to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode   = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Bytedance V1 Lite Image to Video request failed');
            Log::error('Kie.ai Bytedance V1 Lite Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Bytedance V1 Lite Image-to-Video.
     */
    private static function buildBytedanceV1LiteImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $imageUrl = $params['image_url'] ?? null;
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl[0] ?? null;
        }

        $seconds = (int) ($params['bytedance_lite_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }

        $resolution = $params['bytedance_lite_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p', '1080p'], true)) {
            $resolution = '720p';
        }

        $seed = (int) ($params['bytedance_lite_seed'] ?? -1);
        if ($seed < -1) {
            $seed = -1;
        }
        if ($seed > 2147483647) {
            $seed = 2147483647;
        }

        $cameraFixed = filter_var($params['bytedance_lite_camera_fixed'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

        $endImageUrl = $params['end_image_url'] ?? null;
        if (is_array($endImageUrl)) {
            $endImageUrl = $endImageUrl[0] ?? null;
        }

        $input = [
            'prompt'       => $prompt,
            'image_url'    => $imageUrl,
            'resolution'   => $resolution,
            'duration'     => (string) $seconds,
            'camera_fixed' => $cameraFixed,
            'seed'         => $seed,
        ];
        if (! empty($endImageUrl)) {
            $input['end_image_url'] = $endImageUrl;
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for Bytedance V1 Lite Text-to-Video.
     * Model: bytedance/v1-lite-text-to-video. Input: prompt, aspect_ratio, resolution, duration, seed, camera_fixed, enable_safety_checker.
     */
    public static function generateBytedanceV1LiteTextToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model    = 'bytedance/v1-lite-text-to-video';
        $input    = self::buildBytedanceV1LiteTextToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Bytedance V1 Lite Text to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode   = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Bytedance V1 Lite Text to Video request failed');
            Log::error('Kie.ai Bytedance V1 Lite Text to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Bytedance V1 Lite Text-to-Video.
     */
    private static function buildBytedanceV1LiteTextToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $aspectRatio = $params['bytedance_lite_aspect_ratio'] ?? $params['aspect_ratio'] ?? '16:9';
        $validAr = ['16:9', '4:3', '1:1', '3:4', '9:16', '9:21'];
        if (! in_array($aspectRatio, $validAr, true)) {
            $aspectRatio = '16:9';
        }

        $seconds = (int) ($params['bytedance_lite_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }

        $resolution = $params['bytedance_lite_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p', '1080p'], true)) {
            $resolution = '720p';
        }

        $seed = (int) ($params['bytedance_lite_seed'] ?? -1);
        if ($seed < -1) {
            $seed = -1;
        }
        if ($seed > 2147483647) {
            $seed = 2147483647;
        }

        $cameraFixed = filter_var($params['bytedance_lite_camera_fixed'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
        $enableSafety = filter_var(
            $params['bytedance_lite_enable_safety_checker'] ?? $params['enable_safety_checker'] ?? 'true',
            FILTER_VALIDATE_BOOLEAN
        );

        return [
            'prompt'               => $prompt,
            'aspect_ratio'         => $aspectRatio,
            'resolution'           => $resolution,
            'duration'             => (string) $seconds,
            'camera_fixed'         => $cameraFixed,
            'seed'                 => $seed,
            'enable_safety_checker'=> $enableSafety,
        ];
    }

    /**
     * Generate video using Kie.ai API for Bytedance V1 Pro Text-to-Video.
     * Model: bytedance/v1-pro-text-to-video. Input: prompt, aspect_ratio, resolution, duration, seed, camera_fixed, enable_safety_checker.
     */
    public static function generateBytedanceV1ProTextToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model    = 'bytedance/v1-pro-text-to-video';
        $input    = self::buildBytedanceV1ProTextToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Bytedance V1 Pro Text to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode   = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Bytedance V1 Pro Text to Video request failed');
            Log::error('Kie.ai Bytedance V1 Pro Text to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for HappyHorse Text-to-Video.
     * Model: happyhorse/text-to-video (resolution 720p|1080p is passed in input).
     */
    public static function generateHappyhorseTextToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $feature = $params['feature'] ?? 'happyhorse/text-to-video';
        $model = ModelConfigurationService::getHappyhorseKieModel($feature);
        $input = self::buildHappyhorseTextToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for HappyHorse Text to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai HappyHorse Text to Video request failed');
            Log::error('Kie.ai HappyHorse Text to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for HappyHorse Image-to-Video.
     * Model: happyhorse/image-to-video (resolution 720p|1080p is passed in input).
     */
    public static function generateHappyhorseImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $feature = $params['feature'] ?? 'happyhorse/image-to-video';
        $model = ModelConfigurationService::getHappyhorseKieModel($feature);
        $input = self::buildHappyhorseImageToVideoInput($params);

        if (empty($input['image_urls']) || ! is_array($input['image_urls'])) {
            throw new RuntimeException(__('Image is required for HappyHorse Image to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai HappyHorse Image to Video request failed');
            Log::error('Kie.ai HappyHorse Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for HappyHorse Text-to-Video.
     */
    private static function buildHappyhorseTextToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $aspectRatio = $params['aspect_ratio'] ?? '16:9';
        $validAr = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($aspectRatio, $validAr, true)) {
            $aspectRatio = '16:9';
        }

        $seconds = (int) ($params['happyhorse_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 3) {
            $seconds = 3;
        }
        if ($seconds > 15) {
            $seconds = 15;
        }

        $resolution = $params['happyhorse_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $input = [
            'prompt'       => $prompt,
            'resolution'   => $resolution,
            'aspect_ratio' => $aspectRatio,
            'duration'     => $seconds,
        ];

        if (isset($params['happyhorse_seed']) && $params['happyhorse_seed'] !== '' && $params['happyhorse_seed'] !== null) {
            $seed = (int) $params['happyhorse_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Build input for HappyHorse Image-to-Video.
     */
    private static function buildHappyhorseImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $seconds = (int) ($params['happyhorse_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 3) {
            $seconds = 3;
        }
        if ($seconds > 15) {
            $seconds = 15;
        }

        $resolution = $params['happyhorse_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $imageUrls = [];
        if (! empty($params['image_url'])) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                $imageUrls[] = self::resolveWanMediaUrl(
                    $imageUrl,
                    'images/happyhorse-image-to-video',
                    __('Your image file is unavailable, please replace it.')
                );
            }
        }

        $input = [
            'image_urls' => $imageUrls,
            'resolution' => $resolution,
            'duration'   => $seconds,
        ];

        if ($prompt !== '') {
            $input['prompt'] = $prompt;
        }

        if (isset($params['happyhorse_seed']) && $params['happyhorse_seed'] !== '' && $params['happyhorse_seed'] !== null) {
            $seed = (int) $params['happyhorse_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for HappyHorse Reference-to-Video.
     * Model: happyhorse/reference-to-video (resolution 720p|1080p is passed in input).
     */
    public static function generateHappyhorseReferenceToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $feature = $params['feature'] ?? 'happyhorse/reference-to-video';
        $model = ModelConfigurationService::getHappyhorseKieModel($feature);
        $input = self::buildHappyhorseReferenceToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for HappyHorse Reference to Video.'));
        }
        if (empty($input['reference_image']) || ! is_array($input['reference_image'])) {
            throw new RuntimeException(__('At least one reference image is required for HappyHorse Reference to Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai HappyHorse Reference to Video request failed');
            Log::error('Kie.ai HappyHorse Reference to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for HappyHorse Reference-to-Video.
     */
    private static function buildHappyhorseReferenceToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $aspectRatio = $params['aspect_ratio'] ?? '16:9';
        $validAr = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($aspectRatio, $validAr, true)) {
            $aspectRatio = '16:9';
        }

        $seconds = (int) ($params['happyhorse_duration'] ?? $params['duration'] ?? 5);
        if ($seconds < 3) {
            $seconds = 3;
        }
        if ($seconds > 15) {
            $seconds = 15;
        }

        $resolution = $params['happyhorse_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $referenceImages = [];
        $rawImages = $params['happyhorse_reference_image'] ?? [];
        if (! is_array($rawImages)) {
            $rawImages = [$rawImages];
        }
        foreach (array_slice($rawImages, 0, 9) as $url) {
            if (! is_string($url) || ! self::isHttpUrl($url)) {
                continue;
            }
            $referenceImages[] = self::resolveWanMediaUrl(
                $url,
                'images/happyhorse-reference-to-video',
                __('Your reference image is unavailable, please replace it.')
            );
        }

        $input = [
            'prompt'          => $prompt,
            'reference_image' => $referenceImages,
            'resolution'      => $resolution,
            'aspect_ratio'    => $aspectRatio,
            'duration'        => $seconds,
        ];

        if (isset($params['happyhorse_seed']) && $params['happyhorse_seed'] !== '' && $params['happyhorse_seed'] !== null) {
            $seed = (int) $params['happyhorse_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Generate video using Kie.ai API for HappyHorse Video Edit.
     * Model: happyhorse/video-edit (resolution 720p|1080p is passed in input).
     */
    public static function generateHappyhorseVideoEdit(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $feature = $params['feature'] ?? 'happyhorse/video-edit';
        $model = ModelConfigurationService::getHappyhorseKieModel($feature);
        $input = self::buildHappyhorseVideoEditInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for HappyHorse Video Edit.'));
        }
        if (empty($input['video_url']) || ! is_string($input['video_url'])) {
            throw new RuntimeException(__('Source video is required for HappyHorse Video Edit.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai HappyHorse Video Edit request failed');
            Log::error('Kie.ai HappyHorse Video Edit request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for HappyHorse Video Edit.
     */
    private static function buildHappyhorseVideoEditInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $resolution = $params['happyhorse_resolution'] ?? $params['resolution'] ?? '1080p';
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            $resolution = '1080p';
        }

        $videoUrl = null;
        if (! empty($params['video_url']) && is_string($params['video_url'])) {
            $videoUrl = self::resolveWanMediaUrl(
                $params['video_url'],
                'videos/happyhorse-video-edit',
                __('Your source video is unavailable, please replace it.')
            );
        }

        $referenceImages = [];
        $rawImages = $params['happyhorse_edit_reference_image'] ?? [];
        if (! is_array($rawImages)) {
            $rawImages = $rawImages ? [$rawImages] : [];
        }
        foreach (array_slice($rawImages, 0, 5) as $url) {
            if (! is_string($url) || ! self::isHttpUrl($url)) {
                continue;
            }
            $referenceImages[] = self::resolveWanMediaUrl(
                $url,
                'images/happyhorse-video-edit',
                __('Your reference image is unavailable, please replace it.')
            );
        }

        $audioSetting = $params['happyhorse_audio_setting'] ?? 'auto';
        if (! in_array($audioSetting, ['auto', 'origin'], true)) {
            $audioSetting = 'auto';
        }

        $input = [
            'prompt'        => $prompt,
            'video_url'     => $videoUrl,
            'resolution'    => $resolution,
            'audio_setting' => $audioSetting,
        ];

        if (! empty($referenceImages)) {
            $input['reference_image'] = $referenceImages;
        }

        if (isset($params['happyhorse_seed']) && $params['happyhorse_seed'] !== '' && $params['happyhorse_seed'] !== null) {
            $seed = (int) $params['happyhorse_seed'];
            if ($seed >= 0 && $seed <= 2147483647) {
                $input['seed'] = $seed;
            }
        }

        return $input;
    }

    /**
     * Build input for Bytedance V1 Pro Text-to-Video.
     */
    private static function buildBytedanceV1ProTextToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');

        $aspectRatio = $params['bytedance_aspect_ratio'] ?? '16:9';
        $validAr = ['21:9', '16:9', '4:3', '1:1', '3:4', '9:16'];
        if (! in_array($aspectRatio, $validAr, true)) {
            $aspectRatio = '16:9';
        }

        $seconds = (int) ($params['bytedance_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($seconds, [5, 10], true)) {
            $seconds = 5;
        }

        $resolution = $params['bytedance_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p', '1080p'], true)) {
            $resolution = '720p';
        }

        $seed = (int) ($params['bytedance_seed'] ?? -1);
        if ($seed < -1) {
            $seed = -1;
        }
        if ($seed > 2147483647) {
            $seed = 2147483647;
        }

        $cameraFixed = filter_var($params['bytedance_camera_fixed'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
        $enableSafety = filter_var(
            $params['bytedance_enable_safety_checker'] ?? 'true',
            FILTER_VALIDATE_BOOLEAN
        );

        return [
            'prompt'               => $prompt,
            'aspect_ratio'         => $aspectRatio,
            'resolution'           => $resolution,
            'duration'             => (string) $seconds,
            'camera_fixed'         => $cameraFixed,
            'seed'                 => $seed,
            'enable_safety_checker'=> $enableSafety,
        ];
    }

    /**
     * Generate video using Kie.ai API for Infinitalk From Audio.
     * Model: infinitalk/from-audio. Input: image_url, audio_url, prompt, resolution (480p|720p).
     */
    public static function generateInfinitalk(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'infinitalk/from-audio';
        $input = self::buildInfinitalkInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }
        if (empty($input['image_url'])) {
            throw new RuntimeException(__('Image is required for Infinitalk From Audio.'));
        }
        if (empty($input['audio_url'])) {
            throw new RuntimeException(__('Audio is required for Infinitalk From Audio.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Infinitalk API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Infinitalk From Audio. KIE API: image_url, audio_url, prompt, resolution (480p|720p).
     */
    private static function buildInfinitalkInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $resolution = $params['infinitalk_resolution'] ?? $params['resolution'] ?? '720p';
        if (! in_array($resolution, ['480p', '720p'], true)) {
            $resolution = '720p';
        }

        $imageUrl = isset($params['image_url']) && $params['image_url']
            ? self::handleImageUpload($params['image_url'])
            : '';
        $audioUrl = isset($params['audio_url']) && $params['audio_url']
            ? (is_string($params['audio_url']) && filter_var($params['audio_url'], FILTER_VALIDATE_URL) ? $params['audio_url'] : '')
            : '';

        return [
            'image_url'  => $imageUrl,
            'audio_url'  => $audioUrl,
            'prompt'     => $prompt,
            'resolution' => $resolution,
        ];
    }

    /**
     * Generate video using Kie.ai API for Kling AI Avatar (Standard or Pro).
     * Model: kling/ai-avatar-standard (720p) or kling/ai-avatar-pro (1080p). Input: image_url, audio_url, prompt.
     */
    public static function generateKlingAiAvatar(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $model = $params['model'] ?? 'kling/ai-avatar-standard';
        if (! in_array($model, ['kling/ai-avatar-standard', 'kling/ai-avatar-pro'], true)) {
            $model = 'kling/ai-avatar-standard';
        }

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $input = self::buildKlingAiAvatarInput($params);

        if (empty($input['image_url'])) {
            throw new RuntimeException(__('Image is required for Kling AI Avatar.'));
        }
        if (empty($input['audio_url'])) {
            throw new RuntimeException(__('Audio is required for Kling AI Avatar.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Kling AI Avatar API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for Kling 3 Video.
     * Model: kling-3/video. Input: prompt, duration (seconds), aspect_ratio, mode (std|pro), sound (bool).
     */
    public static function generateKling3Video(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
        $model = 'kling-3.0/video';
        $input = self::buildKling3VideoInput($params);

        // Multi-shot: prompts are in multi_prompt[]. Single-shot: require top-level prompt.
        $isMultiShots = ! empty($input['multi_shots']) && ! empty($input['multi_prompt']) && is_array($input['multi_prompt']);
        if ($isMultiShots) {
            $hasValidPrompt = false;
            foreach ($input['multi_prompt'] as $entry) {
                if (! empty($entry['prompt']) && trim((string) $entry['prompt']) !== '') {
                    $hasValidPrompt = true;
                    break;
                }
            }
            if (! $hasValidPrompt) {
                throw new RuntimeException(__('Prompt is required for Kling 3 Video.'));
            }
        } else {
            if (empty($input['prompt']) || trim((string) $input['prompt']) === '') {
                throw new RuntimeException(__('Prompt is required for Kling 3 Video.'));
            }
        }

        if (empty($input['duration']) || (int) $input['duration'] <= 0) {
            throw new RuntimeException(__('Duration (in seconds) is required for Kling 3 Video.'));
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            Log::error('Kie.ai Kling 3 Video API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'model'    => $model,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for Kling 3 Video.
     *
     * Expected params:
     * - prompt (string)
     * - duration (int, seconds)
     * - aspect_ratio (string)
     * - feature (entity slug) to infer mode/sound (std/pro, audio/no-audio)
     */
    private static function buildKling3VideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        // API: single-shot and total duration must be 3–15 seconds
        $minDuration = 3;
        $maxDuration = 15;
        $duration = (int) ($params['duration'] ?? 0);
        $duration = max($minDuration, min($maxDuration, $duration <= 0 ? 5 : $duration));

        $aspectRatio = $params['aspect_ratio'] ?? '16:9';
        if (! in_array($aspectRatio, ['16:9', '9:16', '1:1'], true)) {
            $aspectRatio = '16:9';
        }

        $feature = $params['feature'] ?? '';
        // Mode: explicit param wins if valid; otherwise infer from feature slug (contains "pro"), default std.
        $featureLowerForMode = strtolower((string) $feature);
        $explicitMode = $params['mode'] ?? null;
        if ($explicitMode === 'std' || $explicitMode === 'pro') {
            $mode = $explicitMode;
        } else {
            $mode = str_contains($featureLowerForMode, 'pro') ? 'pro' : 'std';
        }
        // Sound: explicit boolean param wins; otherwise derive from feature,
        // but make sure "no-audio" variants are treated as sound = false.
        if (array_key_exists('sound', $params)) {
            $sound = filter_var($params['sound'], FILTER_VALIDATE_BOOLEAN);
        } else {
            $featureLower = strtolower((string) $feature);
            if (str_contains($featureLower, 'no-audio') || str_contains($featureLower, 'no_audio')) {
                $sound = false;
            } else {
                $sound = str_contains($featureLower, 'audio');
            }
        }

        // Multi-shots storyboard toggle:
        // Only enable multi_shots when the explicit flag is ON.
        // This avoids accidental multi_shots payloads when the toggle is disabled but shots data exists.
        $explicitMulti = filter_var($params['multi_shots'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasShots = isset($params['kling3_shots']) && is_array($params['kling3_shots']) && ! empty($params['kling3_shots']);
        $multiShots = $explicitMulti && $hasShots;

        // In single-shot mode, prefer top-level prompt, but fall back to first scene description if needed
        if (! $multiShots && $prompt === '') {
            if (isset($params['kling3_shots']) && is_array($params['kling3_shots'])) {
                foreach ($params['kling3_shots'] as $shot) {
                    $scene = trim($shot['Scene'] ?? '');
                    if ($scene !== '') {
                        $prompt = $scene;
                        break;
                    }
                }
            }
            if ($prompt === '') {
                throw new RuntimeException(__('Prompt is required for Kling 3 Video.'));
            }
        }

        // Single-shot payload defaults; may be overridden for multi-shots below
        $input = [
            'duration'     => $duration,
            'aspect_ratio' => $aspectRatio,
            'mode'         => $mode,
            'sound'        => $sound,
            // Always send multi_shots flag explicitly; API may require the field.
            'multi_shots'  => false,
        ];

        if (! $multiShots) {
            $input['prompt'] = $prompt;
        }

        // Optional start/end frames: build image_urls array if provided
        $imageUrls = [];
        if (isset($params['image_url']) && $params['image_url']) {
            $url = self::handleImageUpload($params['image_url']);
            if ($url) {
                $imageUrls[] = $url;
            }
        }
        if (isset($params['image_tail_url']) && $params['image_tail_url']) {
            $url = self::handleImageUpload($params['image_tail_url']);
            if ($url) {
                $imageUrls[] = $url;
            }
        }
        if (! empty($imageUrls)) {
            $input['image_urls'] = $imageUrls;
        }

        // Attach global Kling elements (single-shot or multi-shots) if provided
        if (isset($params['kling_elements']) && is_array($params['kling_elements']) && ! empty($params['kling_elements'])) {
            $input['kling_elements'] = $params['kling_elements'];
        }

        // Multi-shots storyboard: map kling3_shots to multi_prompt array if enabled.
        // Single scene: 3-15s. Multiple scenes: each 1-12s (API).
        if ($multiShots && isset($params['kling3_shots']) && is_array($params['kling3_shots']) && ! empty($params['kling3_shots'])) {
            $multiPrompt = [];
            $shotCount = count($params['kling3_shots']);
            $singleScene = $shotCount <= 1;
            $minShotDuration = $singleScene ? 3 : 1;
            $maxShotDuration = $singleScene ? 15 : 12;
            foreach ($params['kling3_shots'] as $shot) {
                $scene = trim($shot['Scene'] ?? '');
                $shotDuration = (float) ($shot['duration'] ?? 0);
                $shotDuration = max($minShotDuration, min($maxShotDuration, $shotDuration));
                if ($scene !== '' && $shotDuration >= $minShotDuration) {
                    $entry = [
                        'duration' => (int) round($shotDuration),
                        'prompt'   => $scene,
                    ];
                    // Optional structured elements attached to this shot
                    $elementName = isset($shot['element_name']) ? trim((string) $shot['element_name']) : '';
                    $elementDescription = isset($shot['element_description']) ? trim((string) $shot['element_description']) : '';
                    $mediaUrls = [];
                    if (isset($shot['element_media_urls'])) {
                        $urls = $shot['element_media_urls'];
                        if (is_string($urls) && $urls !== '') {
                            $mediaUrls = [$urls];
                        } elseif (is_array($urls)) {
                            foreach ($urls as $u) {
                                $u = trim((string) $u);
                                if ($u !== '') {
                                    $mediaUrls[] = $u;
                                }
                            }
                        }
                    }
                    if ($elementName !== '' || $elementDescription !== '' || ! empty($mediaUrls)) {
                        $element = [];
                        if ($elementName !== '') {
                            $element['name'] = $elementName;
                        }
                        if ($elementDescription !== '') {
                            $element['description'] = $elementDescription;
                        }
                        if (! empty($mediaUrls)) {
                            $element['media_urls'] = $mediaUrls;
                        }
                        if (! empty($element)) {
                            $entry['elements'] = $element;
                        }
                    }
                    $multiPrompt[] = $entry;
                }
            }
            if (empty($multiPrompt)) {
                throw new RuntimeException(__('Prompt is required for Kling 3 Video.'));
            }

            // For multi_shots, override payload to match expected Kling 3 format.
            // API: total duration (sum of multi_prompt) must be 3–15 seconds.
            $totalShotsDuration = (int) array_sum(array_column($multiPrompt, 'duration'));
            $totalShotsDuration = max($minDuration, min($maxDuration, $totalShotsDuration));

            $input = [
                'duration'     => (string) $totalShotsDuration,
                'mode'         => $mode,
                'multi_prompt' => $multiPrompt,
                'sound'        => $sound,
                'multi_shots'  => true,
            ];
            if (! empty($imageUrls)) {
                $input['image_urls'] = $imageUrls;
            }
            if (isset($params['kling_elements']) && is_array($params['kling_elements']) && ! empty($params['kling_elements'])) {
                $input['kling_elements'] = $params['kling_elements'];
            }
        }

        return $input;
    }

    /**
     * Build input for Kling AI Avatar. KIE API: image_url, audio_url, prompt.
     */
    private static function buildKlingAiAvatarInput(array $params): array
    {
        $imageUrl = isset($params['image_url']) && $params['image_url']
            ? self::handleImageUpload($params['image_url'])
            : '';
        $audioUrl = isset($params['audio_url']) && $params['audio_url']
            ? (is_string($params['audio_url']) && filter_var($params['audio_url'], FILTER_VALIDATE_URL) ? $params['audio_url'] : '')
            : '';
        $prompt = trim($params['prompt'] ?? '');

        return [
            'image_url' => $imageUrl,
            'audio_url' => $audioUrl,
            'prompt'    => $prompt,
        ];
    }

    /**
     * Generate video using Kie.ai Runway API (Text-to-Video).
     * Endpoint: POST /api/v1/runway/generate. Input: prompt, duration (5|10), quality (720p|1080p), aspectRatio (16:9, 9:16, 1:1, 4:3, 3:4).
     */
    public static function generateRunwayTTV(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/runway/generate';
        $input = self::buildRunwayInput($params, false);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Runway text-to-video.'));
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $input);

        return self::parseRunwayResponse($response, $endpoint, 'TTV', $input);
    }

    /**
     * Generate video using Kie.ai Runway API (Image-to-Video).
     * Same endpoint; input includes imageUrl.
     */
    public static function generateRunwayI2V(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $endpoint = self::BASE_URL . '/api/v1/runway/generate';
        $input = self::buildRunwayInput($params, true);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Runway image-to-video.'));
        }
        if (empty($input['imageUrl'])) {
            throw new RuntimeException(__('Image is required for Runway image-to-video.'));
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $input);

        return self::parseRunwayResponse($response, $endpoint, 'I2V', $input);
    }

    /**
     * Build request body for Runway API. TTV: prompt, duration, quality, aspectRatio, waterMark. I2V: add imageUrl (aspectRatio ignored by API).
     */
    private static function buildRunwayInput(array $params, bool $includeImage): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $duration = (int) ($params['runway_duration'] ?? $params['duration'] ?? 5);
        if (! in_array($duration, [5, 10], true)) {
            $duration = 5;
        }
        $quality = $params['runway_resolution'] ?? $params['quality'] ?? '720p';
        if (! in_array($quality, ['720p', '1080p'], true)) {
            $quality = '720p';
        }
        $aspectRatio = $params['aspect_ratio'] ?? '16:9';
        $validRatios = ['16:9', '9:16', '1:1', '4:3', '3:4'];
        if (! in_array($aspectRatio, $validRatios, true)) {
            $aspectRatio = '16:9';
        }

        $body = [
            'prompt'      => $prompt,
            'duration'    => $duration,
            'quality'     => $quality,
            'aspectRatio' => $aspectRatio,
            'waterMark'   => $params['waterMark'] ?? '',
        ];

        if ($includeImage && ! empty($params['image_url'])) {
            $body['imageUrl'] = is_string($params['image_url']) && filter_var($params['image_url'], FILTER_VALIDATE_URL)
                ? $params['image_url']
                : self::handleImageUpload($params['image_url']);
        }

        return $body;
    }

    private static function parseRunwayResponse($response, string $endpoint, string $mode, array $input): array
    {
        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Runway API request failed');
            Log::error('Kie.ai Runway API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'mode'     => $mode,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai Runway API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        // Runway returns {"code":200,"msg":"success","data":{"taskId":"..."}}
        $data = $responseData['data'] ?? [];
        if (isset($data['taskId'])) {
            return [
                'code' => 200,
                'msg'  => $responseData['msg'] ?? 'success',
                'data' => [
                    'taskId' => $data['taskId'],
                ],
            ];
        }

        return $response->json();
    }

    /**
     * Generate video using Kie.ai API for Kling 2.6 Motion Control.
     * Model: kling-2.6/motion-control. Input: prompt, input_urls (1 image), video_urls (1 video), character_orientation (image|video), mode (720p|1080p).
     */
    public static function generateKlingMotionControl(array $params): array
    {
        try {
            set_time_limit(0);
            ini_set('max_execution_time', 540);

            $endpoint = self::BASE_URL . '/api/v1/jobs/createTask';
            $model = 'kling-2.6/motion-control';
            $input = self::buildKlingMotionControlInput($params);

            if (empty($input['prompt']) || trim($input['prompt']) === '') {
                throw new RuntimeException(__('Prompt is required for Kling 2.6 Motion Control.'));
            }
            if (empty($input['input_urls']) || ! is_array($input['input_urls'])) {
                throw new RuntimeException(__('Reference image is required for Kling 2.6 Motion Control.'));
            }
            if (empty($input['video_urls']) || ! is_array($input['video_urls'])) {
                throw new RuntimeException(__('Reference video is required for Kling 2.6 Motion Control.'));
            }

            $payload = [
                'model' => $model,
                'input' => $input,
            ];

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
                'Content-Type'  => 'application/json',
            ])->timeout(300)
                ->post($endpoint, $payload);

            $responseData = $response->json() ?? [];
            $statusCode = $response->status();
            $responseCode = $responseData['code'] ?? null;

            if ($statusCode === 422 || $responseCode === 422) {
                $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
                throw new RuntimeException($errorMessage);
            }

            if ($response->failed()) {
                $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Kling Motion Control API request failed');
                Log::error('Kie.ai Kling Motion Control API request failed', [
                    'status'   => $statusCode,
                    'code'     => $responseCode,
                    'endpoint' => $endpoint,
                    'model'    => $model,
                    'payload'  => $payload,
                    'response' => $responseData,
                    'error'    => $errorMessage,
                ]);
                throw new RuntimeException(
                    sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
                );
            }

            return $response->json();
        } catch (Exception $e) {
            if ($e instanceof RuntimeException) {
                throw $e;
            }

            Log::error('Kie.ai Kling Motion Control unexpected exception', [
                'error'  => $e->getMessage(),
                'model'  => 'kling-2.6/motion-control',
                'params' => $params,
            ]);

            throw new RuntimeException(__('Kling 2.6 Motion Control request failed unexpectedly.'));
        }
    }

    /**
     * Build input for Kling 2.6 Motion Control. KIE: prompt, input_urls (array of 1 image URL), video_urls (array of 1 video URL), character_orientation (image|video), mode (720p|1080p or std|pro).
     */
    private static function buildKlingMotionControlInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $imageUrl = $params['input_urls'][0] ?? $params['image_url'] ?? null;
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl[0] ?? null;
        }
        $videoUrl = $params['video_urls'][0] ?? $params['kling26_video_url'] ?? null;
        if (is_array($videoUrl)) {
            $videoUrl = $videoUrl[0] ?? null;
        }
        // Mirror external/R2 URLs to Kie's temporary storage before createTask.
        $imageUrl = self::ensureKieHostedUrl($imageUrl, 'images/kling-motion-control');
        $videoUrl = self::ensureKieHostedUrl($videoUrl, 'videos/kling-motion-control');
        $characterOrientation = $params['character_orientation'] ?? 'image';
        if (! in_array($characterOrientation, ['image', 'video'], true)) {
            $characterOrientation = 'image';
        }
        $mode = $params['kling26_mode'] ?? $params['mode'] ?? '720p';
        if (! in_array($mode, ['720p', '1080p'], true)) {
            $mode = '720p';
        }
        // Some APIs expect std/pro for mode
        $modeValue = $mode === '1080p' ? '1080p' : '720p';

        return [
            'prompt'                => $prompt,
            'input_urls'           => $imageUrl ? [$imageUrl] : [],
            'video_urls'           => $videoUrl ? [$videoUrl] : [],
            'character_orientation' => $characterOrientation,
            'mode'                  => $modeValue,
        ];
    }

    /**
     * Upload a local file directly to KIE temporary storage (file-stream-upload).
     */
    public static function uploadFileStream(UploadedFile $file, string $uploadPath, ?int $maxBytes = null): string
    {
        self::prepareLongRunningRequest();

        $fileSize = $file->getSize();
        if ($maxBytes !== null && $fileSize > $maxBytes) {
            throw new RuntimeException(sprintf(
                __('File is too large. Maximum size is %s MB.'),
                (string) round($maxBytes / 1024 / 1024, 1)
            ));
        }

        $endpoint = self::FILE_UPLOAD_BASE_URL . '/api/file-stream-upload';
        $originalName = $file->getClientOriginalName() ?: 'upload.bin';
        $extension = $file->guessExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION) ?: 'bin';
        // Safe name — KIE echoes fileName in downloadUrl; spaces/special chars break URL validation.
        $fileName = Str::random(16) . '.' . $extension;

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            ])->timeout(300)
                ->attach(
                    'file',
                    file_get_contents($file->getRealPath()),
                    $fileName
                )
                ->post($endpoint, [
                    'uploadPath' => $uploadPath,
                    'fileName'   => $fileName,
                ]);

            $data = $response->json() ?? [];
            $fileUrl = self::extractKieUploadedFileUrl($data);

            if ($response->successful() && is_string($fileUrl) && self::isKieHostedUrl($fileUrl)) {
                return $fileUrl;
            }

            $errorMessage = $data['msg'] ?? $data['message'] ?? __('File upload to KIE failed');
            Log::error('Kie file-stream-upload failed', [
                'endpoint'    => $endpoint,
                'upload_path' => $uploadPath,
                'file_name'   => $fileName,
                'file_size'   => $fileSize,
                'status'      => $response->status(),
                'response'    => $data,
            ]);

            throw new RuntimeException($errorMessage);
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::error('Kie file-stream-upload exception', [
                'upload_path' => $uploadPath,
                'error'       => $e->getMessage(),
            ]);

            throw new RuntimeException(__('File upload to KIE failed: ') . $e->getMessage());
        }
    }

    /**
     * Upload Wan V2V source video directly to KIE (10MB limit).
     */
    public static function uploadWanV2VVideo(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/wan-2-6-video-to-video', self::WAN_V2V_MAX_VIDEO_BYTES);
    }

    /**
     * Upload Wan I2V source image directly to KIE.
     */
    public static function uploadWanI2VImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/wan-2-6-image-to-video', 10 * 1024 * 1024);
    }

    /**
     * Upload HappyHorse I2V source image directly to KIE.
     */
    public static function uploadHappyhorseI2VImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/happyhorse-image-to-video', 10 * 1024 * 1024);
    }

    /**
     * Upload HappyHorse R2V reference image directly to KIE.
     */
    public static function uploadHappyhorseReferenceImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/happyhorse-reference-to-video', 10 * 1024 * 1024);
    }

    /**
     * Upload HappyHorse Video Edit source video directly to KIE.
     */
    public static function uploadHappyhorseVideoEditVideo(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/happyhorse-video-edit', 100 * 1024 * 1024);
    }

    /**
     * Upload HappyHorse Video Edit optional reference image directly to KIE.
     */
    public static function uploadHappyhorseVideoEditReferenceImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/happyhorse-video-edit', 10 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 TTV optional audio directly to KIE.
     */
    public static function uploadWan27Audio(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'audio/wan-2-7-text-to-video', 50 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 I2V frame image directly to KIE.
     */
    public static function uploadWan27I2VImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/wan-2-7-image-to-video', 10 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 I2V optional video clip directly to KIE.
     */
    public static function uploadWan27I2VClip(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/wan-2-7-image-to-video', 30 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 I2V optional driving audio directly to KIE.
     */
    public static function uploadWan27DrivingAudio(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'audio/wan-2-7-image-to-video', 50 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 R2V reference image directly to KIE.
     */
    public static function uploadWan27R2VImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/wan-2-7-r2v', 10 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 R2V first frame image directly to KIE.
     */
    public static function uploadWan27R2VFirstFrame(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/wan-2-7-r2v', 30 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 R2V reference video directly to KIE.
     */
    public static function uploadWan27R2VVideo(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/wan-2-7-r2v', 30 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 R2V reference voice directly to KIE.
     */
    public static function uploadWan27R2VVoice(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'audio/wan-2-7-r2v', 15 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 Video Edit source video directly to KIE.
     */
    public static function uploadWan27VideoEditVideo(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/wan-2-7-videoedit', 100 * 1024 * 1024);
    }

    /**
     * Upload Wan 2.7 Video Edit reference image directly to KIE.
     */
    public static function uploadWan27VideoEditReferenceImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/wan-2-7-videoedit', 30 * 1024 * 1024);
    }

    /**
     * Upload Gemini Omni Video reference image directly to KIE.
     */
    public static function uploadGeminiOmniVideoImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/gemini-omni-video', 20 * 1024 * 1024);
    }

    public static function uploadGeminiOmniCharacterImage(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'images/gemini-omni-character', 20 * 1024 * 1024);
    }

    /**
     * Upload Gemini Omni Video source clip directly to KIE.
     */
    public static function uploadGeminiOmniVideoSource(UploadedFile $file): string
    {
        return self::uploadFileStream($file, 'videos/gemini-omni-video', 100 * 1024 * 1024);
    }

    private static function extractKieUploadedFileUrl(array $data): ?string
    {
        $candidates = [
            $data['data']['fileUrl'] ?? null,
            $data['data']['downloadUrl'] ?? null,
            $data['fileUrl'] ?? null,
            $data['downloadUrl'] ?? null,
        ];

        foreach ($candidates as $url) {
            if (is_string($url) && self::isHttpUrl($url)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Loose HTTP(S) check — KIE downloadUrl may contain unencoded spaces in the path.
     */
    private static function isHttpUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '';
    }

    /**
     * Ensure a Wan media URL is on KIE storage (already uploaded or URL-mirror fallback).
     */
    private static function resolveWanMediaUrl(string $url, string $uploadPath, string $unavailableMessage): string
    {
        if (self::isKieHostedUrl($url)) {
            return $url;
        }

        $kieUrl = self::ensureKieHostedUrl($url, $uploadPath);
        if ($kieUrl !== null && self::isKieHostedUrl($kieUrl)) {
            return $kieUrl;
        }

        throw new RuntimeException($unavailableMessage);
    }

    /**
     * Ensure media URL is hosted on Kie's temporary file service.
     * Falls back to original URL if mirroring fails.
     */
    private static function ensureKieHostedUrl(?string $sourceUrl, string $uploadPath): ?string
    {
        if (! is_string($sourceUrl) || ! self::isHttpUrl($sourceUrl)) {
            return null;
        }

        if (self::isKieHostedUrl($sourceUrl)) {
            return $sourceUrl;
        }

        try {
            $endpoint = self::FILE_UPLOAD_BASE_URL . '/api/file-url-upload';
            $payload = [
                'fileUrl'    => $sourceUrl,
                'uploadPath' => $uploadPath,
            ];

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
                'Content-Type'  => 'application/json',
            ])->timeout(120)->post($endpoint, $payload);

            $data = $response->json() ?? [];
            $mirroredUrl = $data['data']['fileUrl']
                ?? $data['data']['downloadUrl']
                ?? $data['fileUrl']
                ?? $data['downloadUrl']
                ?? null;

            if ($response->successful() && is_string($mirroredUrl) && self::isHttpUrl($mirroredUrl)) {
                return $mirroredUrl;
            }

            Log::warning('Kie file-url-upload failed, using original URL', [
                'endpoint'    => $endpoint,
                'source_url'  => $sourceUrl,
                'upload_path' => $uploadPath,
                'status'      => $response->status(),
                'response'    => $data,
            ]);
        } catch (Exception $e) {
            Log::warning('Kie file-url-upload exception, using original URL', [
                'source_url'  => $sourceUrl,
                'upload_path' => $uploadPath,
                'error'       => $e->getMessage(),
            ]);
        }

        return $sourceUrl;
    }

    private static function isKieHostedUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);
        return str_contains($host, 'kieai.redpandaai.co')
            || str_contains($host, 'tempfile.redpandaai.co')
            || str_contains($host, 'api.kie.ai')
            || str_contains($host, 'aiquickdraw.com');
    }

    /**
     * Generate video using Kie.ai API for Midjourney API (features/mj-api) Image to Video.
     * Model: features/mj-api. Input: taskType "Image to Video", prompt, fileUrl (image URL), optional waterMark, enableTranslation.
     */
    public static function generateMjApiImageToVideo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        // Midjourney API uses dedicated endpoints (generate + record-info)
        // See: /api/v1/mj/generate and /api/v1/mj/record-info
        $endpoint = self::BASE_URL . '/api/v1/mj/generate';
        $input = self::buildMjApiImageToVideoInput($params);

        if (empty($input['prompt']) || trim($input['prompt']) === '') {
            throw new RuntimeException(__('Prompt is required for Midjourney API Image to Video.'));
        }
        if (empty($input['fileUrl'])) {
            throw new RuntimeException(__('Image is required for Midjourney API Image to Video.'));
        }

        // For Midjourney, payload is flat, not wrapped in "model"/"input"
        $payload = $input;

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;


        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Midjourney API request failed');
            Log::error('Kie.ai Midjourney API Image to Video request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => $endpoint,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);
            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        return $response->json();
    }

    /**
     * Build input for features/mj-api Image to Video. KIE: taskType "Image to Video", prompt, fileUrl, optional waterMark, enableTranslation.
     */
    private static function buildMjApiImageToVideoInput(array $params): array
    {
        $prompt = trim($params['prompt'] ?? '');
        $fileUrl = $params['fileUrl'] ?? $params['image_url'] ?? null;
        if (is_array($fileUrl)) {
            $fileUrl = $fileUrl[0] ?? null;
        }
        $waterMark = trim($params['mj_api_watermark'] ?? $params['waterMark'] ?? '');
        $enableTranslation = filter_var($params['enableTranslation'] ?? $params['enable_translation'] ?? '0', FILTER_VALIDATE_BOOLEAN);

        $input = [
            'taskType' => 'mj_video',
            'prompt'   => $prompt,
            'fileUrl'  => $fileUrl,
        ];
        if ($waterMark !== '') {
            $input['waterMark'] = $waterMark;
        }
        if ($enableTranslation) {
            $input['enableTranslation'] = true;
        }

        return $input;
    }

    /**
     * Build input for standard Sora models (sora-2, sora-2-pro)
     * Based on Kie.ai API: https://kie.ai/sora-2-pro
     */
    private static function buildSoraStandardInput(array $params, string $model = ''): array
    {
        // Prompt is required even for image-to-video mode
        if (empty($params['prompt'])) {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }

        $input = [
            'prompt' => trim($params['prompt']), // Ensure prompt is not empty after trimming
        ];
        
        // Validate prompt is not empty after trimming
        if (empty($input['prompt'])) {
            throw new RuntimeException(__('Prompt cannot be empty'));
        }

        // n_frames: string (10 | 15) - UI now provides correct values
        $seconds = (int) ($params['seconds'] ?? $params['sora_seconds'] ?? 10);
        // UI provides 10 or 15, which directly map to n_frames
        $input['n_frames'] = (string) $seconds;

        // aspect_ratio: string (portrait | landscape)
        $size = $params['size'] ?? $params['sora_size'] ?? '720x1280';
        $aspectRatioMap = [
            '1280x720' => 'landscape',
            '720x1280' => 'portrait',
            '1024×1792' => 'portrait',
            '1792×1024' => 'landscape',
        ];
        $input['aspect_ratio'] = $aspectRatioMap[$size] ?? 'landscape';

        // size: string (standard | high) - only for sora-2-pro models
        // Check if this is sora-2-pro (has 'pro' in model name)
        if (str_contains($model, 'pro')) {
            $input['size'] = $params['size_quality'] ?? 'standard';
        }

        // Handle image URL - if provided, this becomes image-to-video mode
        // API expects image_urls as array for image-to-video
        if (isset($params['image_url']) && $params['image_url']) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                $input['image_urls'] = [$imageUrl];
            }
        }

        // remove_watermark: boolean - always include as boolean (true/false)
        // API requires this to be a boolean, not a string
        // Convert select input value ('0' or '1') or other types to proper boolean
        // Note: This should be included even when image_urls is present
        if (isset($params['remove_watermark'])) {
            $value = $params['remove_watermark'];
            // Handle select input: '0' = false, '1' = true
            // Also handle boolean, string "true"/"false", etc.
            if (is_bool($value)) {
                $input['remove_watermark'] = $value;
            } elseif ($value === '1' || $value === 1 || $value === 'true' || $value === true) {
                $input['remove_watermark'] = true;
            } elseif ($value === '0' || $value === 0 || $value === 'false' || $value === false) {
                $input['remove_watermark'] = false;
            } else {
                $input['remove_watermark'] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
        } else {
            $input['remove_watermark'] = false;
        }

        return $input;
    }

    /**
     * Build input for sora-2-pro-storyboard model
     * Based on Kie.ai API: https://kie.ai/sora-2-pro-storyboard
     */
    private static function buildSoraStoryboardInput(array $params): array
    {
        // Prompt is optional if shots are provided
        $hasShots = isset($params['shots']) && is_array($params['shots']) && !empty($params['shots']);
        
        if (empty($params['prompt']) && !$hasShots) {
            throw new RuntimeException(__('Either prompt or shots are required for video generation'));
        }

        // If no prompt but shots exist, generate a prompt from shots
        $prompt = $params['prompt'] ?? '';
        if (empty($prompt) && $hasShots) {
            $prompt = implode("\n\n", array_map(function($shot) {
                return $shot['Scene'] ?? '';
            }, $params['shots']));
        }

        $input = [];

        // n_frames: string (10 | 15 | 25)* - required
        // UI now provides correct values (10, 15, 25) that directly map to n_frames
        $seconds = (int) ($params['seconds'] ?? $params['sora_seconds'] ?? 15);
        $input['n_frames'] = (string) $seconds;

        // aspect_ratio: string (portrait | landscape)
        $size = $params['size'] ?? $params['sora_size'] ?? '720x1280';
        $aspectRatioMap = [
            '1280x720' => 'landscape',
            '720x1280' => 'portrait',
            '1024×1792' => 'portrait',
            '1792×1024' => 'landscape',
        ];
        $input['aspect_ratio'] = $aspectRatioMap[$size] ?? 'landscape';

        // image_urls: array (optional) - handle image uploads
        // Priority: image_urls (array) > image_url (single)
        if (isset($params['image_urls']) && is_array($params['image_urls']) && !empty($params['image_urls'])) {
            $imageUrls = [];
            foreach ($params['image_urls'] as $file) {
                $imageUrl = self::handleImageUpload($file);
                if ($imageUrl) {
                    $imageUrls[] = $imageUrl;
                }
            }
            if (!empty($imageUrls)) {
                $input['image_urls'] = $imageUrls;
            }
        } elseif (isset($params['image_url']) && $params['image_url']) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                $input['image_urls'] = [$imageUrl];
            }
        }

        // shots: array - handle explicit shots or build from prompt
        $shots = [];
        $maxDuration = (int) $input['n_frames']; // Maximum total duration based on n_frames
        
        // Check if explicit shots are provided
        if (isset($params['shots']) && is_array($params['shots']) && !empty($params['shots'])) {
            // Use explicitly provided shots
            $totalDuration = 0;
            $maxShotDuration = 15; // Each individual shot cannot exceed 15 seconds
            foreach ($params['shots'] as $index => $shot) {
                if (isset($shot['Scene']) && isset($shot['duration'])) {
                    $scene = trim($shot['Scene']);
                    $duration = (float) $shot['duration'];
                    
                    // Validate each individual shot's duration doesn't exceed 15 seconds
                    if ($duration > $maxShotDuration) {
                        throw new RuntimeException(
                            sprintf(
                                __('Shot %d duration (%.2fs) cannot be greater than 15 seconds. Please adjust the scene duration.'),
                                $index + 1,
                                $duration
                            )
                        );
                    }
                    
                    if (!empty($scene) && $duration > 0) {
                        $shots[] = [
                            'Scene' => $scene,
                            'duration' => $duration,
                        ];
                        $totalDuration += $duration;
                    }
                }
            }
            
            // Validate total duration doesn't exceed maximum
            if ($totalDuration > $maxDuration) {
                throw new RuntimeException(
                    sprintf(
                        __('Total scene duration (%.2fs) exceeds maximum limit (%ds), please adjust each scene duration.'),
                        $totalDuration,
                        $maxDuration
                    )
                );
            }
        } else {
            // Build shots from prompt by detecting multiple scenes
            $sceneSeparators = ["\n\n", "\n---\n", " | ", " || "];
            $scenes = [$prompt]; // Default to single scene
            
            foreach ($sceneSeparators as $separator) {
                if (str_contains($prompt, $separator)) {
                    $scenes = array_filter(array_map('trim', explode($separator, $prompt)));
                    break;
                }
            }
            
            // Calculate duration per shot based on n_frames
            // n_frames represents total duration, divide by number of shots
            $numShots = count($scenes);
            $durationPerShot = $maxDuration / max($numShots, 1);
            
            // Build shots array - each shot has Scene (string) and duration (float)
            foreach ($scenes as $scene) {
                if (!empty(trim($scene))) {
                    $shots[] = [
                        'Scene' => trim($scene),
                        'duration' => (float) $durationPerShot,
                    ];
                }
            }
            
            // Ensure at least one shot
            if (empty($shots)) {
                $shots[] = [
                    'Scene' => $prompt ?: __('Video generation'),
                    'duration' => (float) $maxDuration,
                ];
            }
        }
        
        $input['shots'] = $shots;

        return $input;
    }

    /**
     * Generate video using Kie.ai API for Veo 3.1 models
     * 
     * IMPORTANT: Veo uses a different generation endpoint than Sora:
     * - Veo: /api/v1/veo/generate (synchronous task creation)
     * - Sora: /api/v1/jobs/createTask (async job-based)
     * 
     * However, status checking uses the same endpoint for both:
     * - /api/v1/jobs/recordInfo?taskId={taskId}
     * 
     * @param array $params Parameters including 'model', 'prompt', etc.
     * @return array Response with taskId for async processing or direct result
     */
    public static function generateVeo(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $originalModel = $params['model'] ?? 'veo3.1/text-to-video';
        $endpoint = self::BASE_URL . '/api/v1/veo/generate';

        // Map all Veo 3.1 model names to Kie.ai format (granular keys strip /16-9 or /9-16 for lookup)
        $baseModelForMap = preg_replace('#/\d+-\d+$#', '', $originalModel);
        $modelMap = [
            // Veo 3.1 Fast (and granular e.g. .../16-9, .../9-16) - use "veo3_fast"
            'veo3.1/fast/text-to-video' => 'veo3_fast',
            'veo3.1/fast/image-to-video' => 'veo3_fast',
            'veo3.1/fast/reference-to-video' => 'veo3_fast',
            // Veo 3.1 Quality - use "veo3"
            'veo3.1/quality/text-to-video' => 'veo3',
            'veo3.1/quality/image-to-video' => 'veo3',
        ];
        $model = $modelMap[$baseModelForMap] ?? 'veo3';
        
        // Build payload according to Kie.ai Veo API format
        // Parameters are at root level, not nested in 'input'
        $payload = self::buildVeoPayload($params, $originalModel, $model);
        
        // Optional: Add callback URL if configured
        $callbackUrl = config('services.kie_ai.callback_url');
        if ($callbackUrl) {
            $payload['callBackUrl'] = $callbackUrl;
        }
 

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        if ($response->failed()) {
            $responseData = $response->json();
            $responseBody = $response->body();
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai API request failed');
            $statusCode = $response->status();

            Log::error('Kie.ai Veo API request failed', [
                'status'        => $statusCode,
                'endpoint'      => $endpoint,
                'model'         => $model,
                'original_model' => $originalModel,
                'payload'       => $payload,
                'payload_json'  => json_encode($payload, JSON_PRETTY_PRINT),
                'response'      => $responseData,
                'response_body' => $responseBody,
                'error'         => $errorMessage,
            ]);

            // If 422 error with "Invalid model", provide helpful error message
            if ($statusCode === 422 && (str_contains(strtolower($errorMessage), 'invalid model') || str_contains(strtolower($errorMessage), 'not exist') || str_contains(strtolower($errorMessage), 'not published'))) {
                $suggestedModels = ['veo3', 'veo3_fast'];
                throw new RuntimeException(
                    sprintf(__('Kie.ai model "%s" is invalid. Please check your Kie.ai dashboard for available model names. Tried: %s (original: %s). Possible formats: %s'), 
                        $model, 
                        $originalModel,
                        implode(', ', $suggestedModels)
                    )
                );
            }

            throw new RuntimeException(
                sprintf(__('Kie.ai API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        $responseData = $response->json();
        
        // Veo API /api/v1/veo/generate returns a task ID that can be checked via /api/v1/jobs/recordInfo
        // Response format: {"code":200,"msg":"success","data":{"taskId":"...","recordId":"..."}}
        // OR it might return the result directly if synchronous
        // Normalize to match expected format
        if (isset($responseData['data']['taskId'])) {
            // Async response - return normalized format
            return [
                'code' => $responseData['code'] ?? 200,
                'msg' => $responseData['msg'] ?? 'success',
                'data' => [
                    'taskId' => $responseData['data']['taskId'],
                    'recordId' => $responseData['data']['recordId'] ?? null,
                ],
            ];
        } elseif (isset($responseData['taskId'])) {
            // Already normalized or different format
            return $responseData;
        }
        
        // Direct result (synchronous) - return as is
        return $responseData;
    }

    /**
     * Build payload for Veo models according to Kie.ai API format
     * Based on: POST /api/v1/veo/generate
     * Parameters are at root level, using camelCase
     */
    private static function buildVeoPayload(array $params, string $originalModel, string $model): array
    {
        if (empty($params['prompt'])) {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }

        $payload = [
            'prompt' => $params['prompt'],
            'model' => $model,
        ];

        // Determine generationType based on input parameters
        $generationType = self::determineGenerationType($params, $originalModel);
        if ($generationType) {
            $payload['generationType'] = $generationType;
        }

        // Kie Veo API: imageUrls — 1 image = single reference frame; 2 images = first + last frame
        $imageUrls = self::collectVeoImageUrls($params);
        if (! empty($imageUrls)) {
            $payload['imageUrls'] = $imageUrls;
        }

        // aspectRatio - camelCase
        // Only include if not "auto" - Kie.ai might not support "auto" or it might need to be omitted
        if (isset($params['aspect_ratio']) && $params['aspect_ratio'] !== 'auto') {
            $payload['aspectRatio'] = $params['aspect_ratio'];
        }

        // seeds - camelCase (not seed)
        if (isset($params['seed'])) {
            $payload['seeds'] = (int) $params['seed'];
        }

        // Optional parameters
        if (isset($params['watermark'])) {
            $payload['watermark'] = $params['watermark'];
        }

        if (isset($params['enable_fallback'])) {
            $payload['enableFallback'] = filter_var($params['enable_fallback'], FILTER_VALIDATE_BOOLEAN);
        }

        if (isset($params['enable_translation'])) {
            $payload['enableTranslation'] = filter_var($params['enable_translation'], FILTER_VALIDATE_BOOLEAN);
        }

        if (self::veoRequiresImages($originalModel)) {
            $imageCount = count($payload['imageUrls'] ?? []);
            if ($imageCount === 0) {
                throw new RuntimeException(__('First frame image and last frame image are required.'));
            }
            if (str_contains($originalModel, 'image-to-video') && ! str_contains($originalModel, 'reference-to-video') && $imageCount < 2) {
                throw new RuntimeException(__('Both first frame image and last frame image are required.'));
            }
        }

        return $payload;
    }

    /**
     * Collect publicly accessible image URLs for Veo generate (first/last frame or reference images).
     *
     * @return list<string>
     */
    private static function collectVeoImageUrls(array $params): array
    {
        $imageUrls = [];

        foreach (['first_frame_url', 'last_frame_url'] as $frameKey) {
            if (empty($params[$frameKey])) {
                continue;
            }
            $url = self::handleImageUpload($params[$frameKey]);
            if ($url) {
                $hosted = self::ensureKieHostedUrl($url, 'images/veo');
                if ($hosted) {
                    $imageUrls[] = $hosted;
                }
            }
        }

        if (! empty($imageUrls)) {
            return $imageUrls;
        }

        if (! empty($params['image_url'])) {
            $url = self::handleImageUpload($params['image_url']);
            if ($url) {
                $hosted = self::ensureKieHostedUrl($url, 'images/veo');
                if ($hosted) {
                    $imageUrls[] = $hosted;
                }
            }
        }

        if (isset($params['image_urls']) && is_array($params['image_urls'])) {
            foreach ($params['image_urls'] as $file) {
                $url = self::handleImageUpload($file);
                if ($url) {
                    $hosted = self::ensureKieHostedUrl($url, 'images/veo');
                    if ($hosted) {
                        $imageUrls[] = $hosted;
                    }
                }
            }
        }

        return $imageUrls;
    }

    private static function veoRequiresImages(string $originalModel): bool
    {
        return str_contains($originalModel, 'image-to-video')
            || str_contains($originalModel, 'first-last-frame')
            || str_contains($originalModel, 'reference-to-video');
    }

    /**
     * Determine generationType based on input parameters
     * Based on Kie.ai API: TEXT_2_VIDEO, FIRST_AND_LAST_FRAMES_2_VIDEO, REFERENCE_2_VIDEO
     */
    private static function determineGenerationType(array $params, string $originalModel): ?string
    {
        $hasFirstFrame = ! empty($params['first_frame_url']);
        $hasLastFrame = ! empty($params['last_frame_url']);

        if ($hasFirstFrame || $hasLastFrame) {
            return 'FIRST_AND_LAST_FRAMES_2_VIDEO';
        }

        if (isset($params['image_urls']) && is_array($params['image_urls']) && count($params['image_urls']) > 0) {
            return 'REFERENCE_2_VIDEO';
        }

        if (! empty($params['image_url'])) {
            return 'FIRST_AND_LAST_FRAMES_2_VIDEO';
        }

        if (str_contains($originalModel, 'reference-to-video')) {
            return 'REFERENCE_2_VIDEO';
        }
        if (str_contains($originalModel, 'first-last-frame') || str_contains($originalModel, 'image-to-video')) {
            return 'FIRST_AND_LAST_FRAMES_2_VIDEO';
        }

        return 'TEXT_2_VIDEO';
    }

    /**
     * Handle image URL - validate and return URL
     * Note: Files are now uploaded in the controller, so this only validates URLs
     */
    private static function handleImageUpload($file): ?string
    {
        if (is_string($file) && $file !== '') {
            if (filter_var($file, FILTER_VALIDATE_URL)) {
                return $file;
            }
            if (str_starts_with($file, 'http://') || str_starts_with($file, 'https://')) {
                return $file;
            }
        }

        if ($file instanceof UploadedFile) {
            Log::warning('KieAIService received UploadedFile instead of URL - file should be uploaded in controller', [
                'file_name' => $file->getClientOriginalName(),
            ]);
        }

        return null;
    }

    /**
     * Normalize status response from any Kie endpoint into a unified shape:
     * state, resultUrls or video_url, successFlag, errorCode/errorMessage, failMsg.
     * Generic: data.state, resultJson.resultUrls. Veo: data.response.resultUrls, data.successFlag. Runway: data.state, data.videoInfo.videoUrl.
     */
    private static function normalizeStatusResponse(array $responseData, ?string $model): array
    {
        $model = $model ?? '';
        $out = isset($responseData['data']) && is_array($responseData['data'])
            ? array_merge($responseData, $responseData['data'])
            : $responseData;

        if (str_starts_with($model, 'veo')) {
            if (isset($responseData['data']['response']['resultUrls'])) {
                $out['resultUrls'] = $responseData['data']['response']['resultUrls'];
            }
            if (isset($responseData['data']['errorCode']) || isset($responseData['data']['errorMessage'])) {
                $out['state'] = 'failed';
            } elseif (isset($responseData['data']['successFlag'])) {
                $out['state'] = $responseData['data']['successFlag'] == 1 ? 'success' : 'processing';
            }
        } elseif (str_contains($model, 'runway')) {
            $data = $responseData['data'] ?? [];
            $state = $data['state'] ?? 'wait';
            $out['state'] = $state;
            $out['video_url'] = ($state === 'success' && isset($data['videoInfo']['videoUrl']))
                ? $data['videoInfo']['videoUrl']
                : null;
            $out['status'] = $state === 'success' ? 'complete' : ($state === 'fail' ? 'failed' : 'IN_QUEUE');
        }

        return $out;
    }

    /**
     * Get status of a video generation task by taskId.
     * Only the endpoint path changes by model; same request/error handling, then response is normalized to a unified shape.
     *
     * @param string|null $taskId Task ID from generation response
     * @param string|null $recordId Optional record ID (kept for compatibility; unused)
     * @param string|null $model When provided: veo → /api/v1/veo/record-info, runway → /api/v1/runway/record-detail, else → /api/v1/jobs/recordInfo
     * @return array Normalized status response (state, resultUrls or video_url, etc.)
     */
    public static function getStatus(?string $taskId, ?string $recordId = null, ?string $model = null): array
    {
        ini_set('max_execution_time', 440);
        set_time_limit(0);

        if (empty($taskId)) {
            throw new RuntimeException(__('Task ID is required'));
        }

        $model = $model ?? '';
        if (str_starts_with($model, 'veo')) {
            $path = '/api/v1/veo/record-info';
        } elseif (str_contains($model, 'runway')) {
            $path = '/api/v1/runway/record-detail';
        } elseif (str_starts_with($model, 'features/mj-api')) {
            // Midjourney API uses its own record-info endpoint
            $path = '/api/v1/mj/record-info';
        } else {
            $path = '/api/v1/jobs/recordInfo';
        }

        $endpoint = self::BASE_URL . $path . '?taskId=' . urlencode($taskId);

        $response = Http::withHeaders([
            'Accept'        => 'application/json',
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
        ])->timeout(300)->get($endpoint);

        $statusCode = $response->status();
        $responseData = $response->json() ?? [];

        if ($response->failed()) {
            $errorMessage = $responseData['msg']
                ?? $responseData['message']
                ?? $responseData['error']
                ?? ($responseData['error']['message'] ?? null)
                ?? ($statusCode === 404 ? __('Task not found') : __('Failed to get status'));

            if (empty($errorMessage) || $errorMessage === 'No message available') {
                $errorMessage = match ($statusCode) {
                    404 => __('Task not found or has been deleted'),
                    401 => __('Unauthorized - Please check your API key'),
                    403 => __('Forbidden - Access denied'),
                    500 => __('Internal server error'),
                    default => sprintf(__('API request failed with status %d'), $statusCode),
                };
            }

            throw new RuntimeException($errorMessage);
        }

        return self::normalizeStatusResponse($responseData, $model);
    }

    /**
     * Get video URL from status response by taskId.
     * Uses getStatus (dispatches by model to correct endpoint) then extracts URL from response.
     *
     * @param string|null $taskId Task ID from generation response
     * @param string|null $model Optional; when provided, getStatus uses the correct endpoint (Veo / Runway / generic)
     * @return string|null Video URL or null if not found
     */
    public static function getVideo(?string $taskId, ?string $model = null): ?string
    {
        ini_set('max_execution_time', 440);
        set_time_limit(0);

        if (empty($taskId)) {
            return null;
        }

        try {
            $status = self::getStatus($taskId, null, $model);
        } catch (Exception $e) {
            Log::error('Kie.ai video retrieval failed', ['error' => $e->getMessage(), 'taskId' => $taskId]);
            return null;
        }

        $videoUrl = null;

        if (isset($status['resultUrls']) && is_array($status['resultUrls']) && !empty($status['resultUrls'])) {
            $videoUrl = $status['resultUrls'][0];
        }
        if (!$videoUrl && isset($status['response']['resultUrls']) && is_array($status['response']['resultUrls']) && !empty($status['response']['resultUrls'])) {
            $videoUrl = $status['response']['resultUrls'][0];
        }
        if (!$videoUrl && isset($status['resultJson'])) {
            $resultJson = is_string($status['resultJson']) ? json_decode($status['resultJson'], true) : $status['resultJson'];
            if (isset($resultJson['resultUrls']) && is_array($resultJson['resultUrls']) && !empty($resultJson['resultUrls'])) {
                $videoUrl = $resultJson['resultUrls'][0];
            }
        }
        if (!$videoUrl) {
            $videoUrl = $status['video_url'] ?? $status['url'] ?? $status['video'] ?? $status['result_url']
                ?? $status['data']['video_url'] ?? $status['data']['url'] ?? $status['data']['video'] ?? $status['data']['result_url'] ?? null;
        }

        if ($videoUrl) {
            return $videoUrl;
        }

        try {
            $endpoint = self::BASE_URL . '/api/v1/jobs/' . $taskId . '/result';
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
                'Accept'        => 'application/json',
            ])->timeout(300)->get($endpoint);

            if ($response->successful()) {
                $responseData = $response->json();
                if (isset($responseData['url']) || isset($responseData['video_url'])) {
                    return $responseData['url'] ?? $responseData['video_url'];
                }
            }
        } catch (Exception $e) {
            // Ignore
        }

        return null;
    }
}
