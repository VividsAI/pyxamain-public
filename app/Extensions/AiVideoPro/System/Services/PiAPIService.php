<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System\Services;

use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Exception;

class PiAPIService
{
    public const BASE_URL = 'https://api.piapi.ai';

    /**
     * Generate video using PiAPI for Kling models
     * 
     * @param array $params Parameters including 'model', 'prompt', etc.
     * @return array Response with taskId for async processing
     */
    public static function generateKling(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        $model = $params['model'] ?? 'kling-2.5-turbo/pro/text-to-video';

        // Kling uses the unified PiAPI task endpoint: /api/v1/task
        $endpoint = self::BASE_URL . '/api/v1/task';

        // Build input payload according to PiAPI Kling API format
        // This will be placed under the "input" key of the unified task request
        $input = self::buildKlingPayload($params);

        $payload = [
            'model'     => 'kling',          // As per PiAPI Kling API docs
            'task_type' => 'video_generation',
            'input'     => $input,
        ];

        $response = Http::withHeaders([
            // Kling unified task endpoint uses x-api-key header (same as Midjourney PiAPIService)
            'x-api-key'    => ApiHelper::setPiAPIKey(),
            'Content-Type' => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $responseBody = $response->body();

        if ($response->failed() || ($responseData['code'] ?? 0) !== 200) {
            // Unified task error format: data.error.{code,message}
            $rawError = $responseData['data']['error'] ?? ($responseData['error'] ?? null);
            if (is_array($rawError)) {
                $errorMessage = $rawError['message'] ?? json_encode($rawError);
            } else {
                $errorMessage = $responseData['message'] ?? $rawError ?? __('PiAPI Kling API request failed');
            }
            $statusCode = $response->status();

            Log::error('PiAPI Kling API request failed', [
                'status'        => $statusCode,
                'endpoint'      => $endpoint,
                'model'         => $model,
                'payload'       => $payload,
                'response'      => $responseData,
                'response_body' => $responseBody,
                'error'         => $errorMessage,
            ]);

            throw new RuntimeException(
                sprintf(__('PiAPI Kling API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        // Normalize unified task response:
        // { code: 200, data: { task_id, status, ... }, message: "success" }
        if (isset($responseData['data']['task_id'])) {
            return [
                'code' => $responseData['code'] ?? 200,
                'msg'  => $responseData['message'] ?? '',
                'data' => [
                    'taskId' => $responseData['data']['task_id'],
                    'status' => $responseData['data']['status'] ?? 'processing',
                ],
            ];
        }
        
        return $responseData;
    }

    /**
     * Generate video using PiAPI for Luma Dream Machine
     * 
     * @param array $params Parameters including 'prompt', 'image_url', etc.
     * @return array Response with taskId for async processing
     */
    public static function generateLumaDreamMachine(array $params): array
    {
        set_time_limit(0);
        ini_set('max_execution_time', 540);

        // PiAPI Dream Machine host-your-account uses the unified task endpoint /api/v1/task
        $endpoint = self::BASE_URL . '/api/v1/task';

        // Build input payload according to PiAPI Dream Machine API format
        // This will be placed under the "input" key of the unified task request
        $input = self::buildLumaPayload($params);

        $payload = [
            'model'      => 'luma',
            'task_type'  => 'video_generation',
            'input'      => $input,
            'config'     => [
                'service_mode' => 'public', // HYA / private pool; use "public" for PAYG
            ],
        ];

        $response = Http::withHeaders([
            // Dream Machine unified task endpoint also uses x-api-key header
            'x-api-key'    => ApiHelper::setPiAPIKey(),
            'Content-Type' => 'application/json',
        ])->timeout(300)
            ->post($endpoint, $payload);

        $responseData = $response->json() ?? [];
        $responseBody = $response->body();

        if ($response->failed() || ($responseData['code'] ?? 0) !== 200) {
            // Unified task error format: data.error.{code,message}
            $rawError = $responseData['data']['error'] ?? ($responseData['error'] ?? null);
            if (is_array($rawError)) {
                $errorMessage = $rawError['message'] ?? json_encode($rawError);
            } else {
                $errorMessage = $responseData['message'] ?? $rawError ?? __('PiAPI Dream Machine API request failed');
            }
            $statusCode = $response->status();

            Log::error('PiAPI Dream Machine API request failed', [
                'status'        => $statusCode,
                'endpoint'      => $endpoint,
                'payload'       => $payload,
                'response'      => $responseData,
                'response_body' => $responseBody,
                'error'         => $errorMessage,
            ]);

            throw new RuntimeException(
                sprintf(__('PiAPI Dream Machine API request failed (Status: %d): %s'), $statusCode, $errorMessage)
            );
        }

        // Normalize unified task response:
        // { code: 200, data: { task_id, status, ... }, message: "success" }
        if (isset($responseData['data']['task_id'])) {
            return [
                'code' => $responseData['code'] ?? 200,
                'msg'  => $responseData['message'] ?? '',
                'data' => [
                    'taskId' => $responseData['data']['task_id'],
                    'status' => $responseData['data']['status'] ?? 'processing',
                ],
            ];
        }
        
        return $responseData;
    }

    /**
     * Build payload for Kling models
     */
    private static function buildKlingPayload(array $params): array
    {
        if (empty($params['prompt'])) {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }

        $payload = [
            'prompt' => $params['prompt'],
        ];

        // Add negative_prompt if provided
        if (isset($params['negative_prompt']) && !empty(trim($params['negative_prompt']))) {
            $payload['negative_prompt'] = trim($params['negative_prompt']);
        }

        // Add duration
        if (isset($params['duration'])) {
            $payload['duration'] = (int) $params['duration'];
        }

        // Add aspect_ratio (only required in text-to-video task)
        if (isset($params['aspect_ratio'])) {
            $payload['aspect_ratio'] = $params['aspect_ratio'];
        }

        // Add cfg_scale (float between 0 and 1, strongly recommended: 0.5)
        if (isset($params['cfg_scale'])) {
            $payload['cfg_scale'] = (string) $params['cfg_scale']; // API expects string
        }

        // Handle image_url - only required in image-to-video task
        if (isset($params['image_url']) && $params['image_url']) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                $payload['image_url'] = $imageUrl;
            }
        }

        // Handle image_tail_url - end frame of the video, need to be used with image_url
        if (isset($params['image_tail_url']) && $params['image_tail_url']) {
            $imageTailUrl = self::handleImageUpload($params['image_tail_url']);
            if ($imageTailUrl) {
                $payload['image_tail_url'] = $imageTailUrl;
            }
        }

        // Kling mode (std/pro) should be a top-level field, not inside camera_control
        if (isset($params['mode']) && !empty($params['mode'])) {
            $payload['mode'] = $params['mode'];
        }

        // Kling version (1.5, 1.6, 2.1, 2.5, 2.6) should also be a top-level field
        if (isset($params['version']) && !empty($params['version'])) {
            $payload['version'] = $params['version'];
        }

        return $payload;
    }

    /**
     * Build payload for Luma Dream Machine
     * Based on PiAPI docs: https://piapi.ai/docs/dream-machine/create-task
     */
    private static function buildLumaPayload(array $params): array
    {
        if (empty($params['prompt'])) {
            throw new RuntimeException(__('Prompt is required for video generation'));
        }

        $payload = [
            'prompt' => $params['prompt'],
        ];

        // Handle key_frames for image-to-video
        // key_frames can contain frame0, frame1, etc. for image-to-video tasks
        // New format: luma_frames is an array with frame_key => {type, url}
        if (isset($params['luma_frames']) && is_array($params['luma_frames']) && !empty($params['luma_frames'])) {
            $payload['key_frames'] = $params['luma_frames'];
        }
        // Backward compatibility: Handle single image_url if provided
        elseif (isset($params['image_url']) && $params['image_url']) {
            $imageUrl = self::handleImageUpload($params['image_url']);
            if ($imageUrl) {
                // For image-to-video, use key_frames with frame0
                $payload['key_frames'] = [
                    'frame0' => [
                        'type' => 'image',
                        'url' => $imageUrl,
                    ],
                ];
            }
        }
        // Backward compatibility: Handle frame0_url and frame1_url if explicitly provided
        elseif (isset($params['frame0_url']) || isset($params['frame1_url'])) {
            $keyFrames = [];
            if (isset($params['frame0_url']) && $params['frame0_url']) {
                $frame0Url = self::handleImageUpload($params['frame0_url']);
                if ($frame0Url) {
                    $keyFrames['frame0'] = [
                        'type' => 'image',
                        'url' => $frame0Url,
                    ];
                }
            }
            if (isset($params['frame1_url']) && $params['frame1_url']) {
                $frame1Url = self::handleImageUpload($params['frame1_url']);
                if ($frame1Url) {
                    $keyFrames['frame1'] = [
                        'type' => 'image',
                        'url' => $frame1Url,
                    ];
                }
            }
            if (!empty($keyFrames)) {
                $payload['key_frames'] = $keyFrames;
            }
        }

        // model_name: enum<string> (ray-v1 | ray-v2), default: ray-v1
        if (isset($params['model_name']) && in_array($params['model_name'], ['ray-v1', 'ray-v2'], true)) {
            $payload['model_name'] = $params['model_name'];
        } else {
            $payload['model_name'] = 'ray-v1'; // Default
        }

        // duration: enum<integer> (5 | 10), default: 5
        // Important: ray-v1 does NOT support 10s generation, only ray-v2 supports 10s
        // Also, 10s can only be used in text-to-video (no key_frames)
        if (isset($params['duration'])) {
            $duration = (int) $params['duration'];
            $modelName = $payload['model_name'];
            $hasKeyFrames = isset($payload['key_frames']);
            
            // Validation rules:
            // 1. ray-v1 only supports 5 seconds
            // 2. 10 seconds can only be used in text-to-video (no key_frames)
            // 3. ray-v2 supports both 5 and 10, but 10 only for text-to-video
            if ($duration === 10) {
                if ($modelName === 'ray-v1') {
                    // ray-v1 doesn't support 10s, fallback to 5
                    Log::warning('Luma Dream Machine: ray-v1 does not support 10s generation, using 5s instead', [
                        'requested_duration' => 10,
                        'model_name' => $modelName,
                    ]);
                    $payload['duration'] = 5;
                } elseif ($hasKeyFrames) {
                    // 10s can only be used in text-to-video (no key_frames)
                    Log::warning('Luma Dream Machine: 10s duration can only be used in text-to-video (without frames), using 5s instead', [
                        'requested_duration' => 10,
                        'has_key_frames' => true,
                    ]);
                    $payload['duration'] = 5;
                } else {
                    // ray-v2 with text-to-video, 10s is allowed
                    $payload['duration'] = 10;
                }
            } elseif ($duration === 5) {
                $payload['duration'] = 5;
            } else {
                $payload['duration'] = 5; // Default for invalid values
            }
        } else {
            $payload['duration'] = 5; // Default
        }

        // aspect_ratio: enum<string> (9:16 | 3:4 | 1:1 | 4:3 | 16:9 | 21:9), default: 16:9
        if (isset($params['aspect_ratio']) && in_array($params['aspect_ratio'], ['9:16', '3:4', '1:1', '4:3', '16:9', '21:9'], true)) {
            $payload['aspect_ratio'] = $params['aspect_ratio'];
        } else {
            $payload['aspect_ratio'] = '16:9'; // Default
        }

        // expand_prompt: boolean (enhance prompt feature)
        if (isset($params['expand_prompt'])) {
            $payload['expand_prompt'] = filter_var($params['expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }

        // config: optional object with webhook_config and service_mode
        if (isset($params['config']) && is_array($params['config'])) {
            $payload['config'] = $params['config'];
        }

        return $payload;
    }

    /**
     * Handle image URL - validate and return URL
     * Note: Files are now uploaded in the controller, so this only validates URLs
     */
    private static function handleImageUpload($file): ?string
    {
        // Controller now uploads files and passes URLs, so we just validate and return
        if (is_string($file) && filter_var($file, FILTER_VALIDATE_URL)) {
            return $file;
        }

        // Fallback: if somehow an UploadedFile is still passed, log warning
        if ($file instanceof UploadedFile) {
            Log::warning('PiAPIService received UploadedFile instead of URL - file should be uploaded in controller', [
                'file_name' => $file->getClientOriginalName(),
            ]);
            return null;
        }

        return null;
    }

    /**
     * Get status of a video generation task
     * 
     * Works for both Kling and Luma Dream Machine
     * 
     * @param string|null $taskId Task ID from generation response
     * @param string|null $model Optional model identifier to determine endpoint (kling/luma)
     * @return array Normalized status response
     */
    public static function getStatus(?string $taskId, ?string $model = null): array
    {
        ini_set('max_execution_time', 440);
        set_time_limit(0);

        if (empty($taskId)) {
            throw new RuntimeException(__('Task ID is required'));
        }

        // Determine endpoint based on model
        $isKling = $model && str_contains(strtolower($model), 'kling');
        $isLuma  = $model && (str_contains(strtolower($model), 'luma') || str_contains(strtolower($model), 'dream'));

        if ($isKling || $isLuma) {
            // Both Kling and Luma use the unified task status endpoint: /api/v1/task/{task_id}
            $endpoint = self::BASE_URL . '/api/v1/task/' . urlencode($taskId);
            $headers = [
                'Accept'    => 'application/json',
                'x-api-key' => ApiHelper::setPiAPIKey(),
            ];
        } else {
            // Try both endpoints if model is unknown
            try {
                return self::getKlingStatus($taskId);
            } catch (Exception $e) {
                return self::getLumaStatus($taskId);
            }
        }

        $response = Http::withHeaders($headers)
            ->timeout(300)
            ->get($endpoint);

        $statusCode = $response->status();
        $responseBody = $response->body();
        $responseData = $response->json() ?? [];

        if ($response->failed()) {
            // Extract error message from various possible formats
            $errorMessage = $responseData['message'] 
                ?? $responseData['error'] 
                ?? ($responseData['error']['message'] ?? null)
                ?? ($statusCode === 404 ? __('Task not found') : __('Failed to get status'));
            
            // If still no message, use status code description
            if (empty($errorMessage) || $errorMessage === 'No message available') {
                $errorMessage = match ($statusCode) {
                    404 => __('Task not found or has been deleted'),
                    401 => __('Unauthorized - Please check your API key'),
                    403 => __('Forbidden - Access denied'),
                    500 => __('Internal server error'),
                    default => sprintf(__('API request failed with status %d'), $statusCode),
                };
            }
            
            Log::error('PiAPI status check failed', [
                'status'      => $statusCode,
                'endpoint'    => $endpoint,
                'taskId'      => $taskId,
                'model'       => $model,
                'response'    => $responseData,
                'response_body' => $responseBody,
                'error'       => $errorMessage,
            ]);
            
            throw new RuntimeException($errorMessage);
        }

        // Normalize response format
        // Unified task response: { code, data: { status, output: {...}, error: {...} }, message }
        if (isset($responseData['data']) && is_array($responseData['data'])) {
            $normalized = array_merge($responseData, $responseData['data']);

            // Expose Luma/Kling video URL at a consistent top-level key for easier consumption
            // Luma: output.video as string (direct URL)
            if (isset($responseData['data']['output']['video']) && is_string($responseData['data']['output']['video'])) {
                $normalized['video_url'] = $responseData['data']['output']['video'];
            }
            // Dream Machine (alternate): output.video.url (object)
            if (isset($responseData['data']['output']['video']['url']) && empty($normalized['video_url'] ?? null)) {
                $normalized['video_url'] = $responseData['data']['output']['video']['url'];
            }
            // Kling: output.video_url (direct field)
            if (isset($responseData['data']['output']['video_url']) && empty($normalized['video_url'] ?? null)) {
                $normalized['video_url'] = $responseData['data']['output']['video_url'];
            }

            // Also expose error fields at the top level if present
            if (isset($responseData['data']['error']) && is_array($responseData['data']['error'])) {
                $normalized['error'] = $responseData['data']['error'];
                if (isset($responseData['data']['error']['message'])) {
                    $normalized['fail_msg'] = $responseData['data']['error']['message'];
                }
                if (isset($responseData['data']['error']['code'])) {
                    $normalized['error_code'] = $responseData['data']['error']['code'];
                }
            }

            return $normalized;
        }
        
        return $responseData;
    }

    /**
     * Get Kling status specifically
     */
    public static function getKlingStatus(?string $taskId): array
    {
        return self::getStatus($taskId, 'kling');
    }

    /**
     * Get Luma Dream Machine status specifically
     */
    public static function getLumaStatus(?string $taskId): array
    {
        return self::getStatus($taskId, 'luma');
    }

    /**
     * Get video content by task ID
     * 
     * Handles both Kling and Luma Dream Machine
     * 
     * @param string|null $taskId Task ID from generation response
     * @param string|null $model Optional model identifier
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
            $status = self::getStatus($taskId, $model);
            
            // Extract video URL from various possible locations
            $outputVideo = $status['output']['video'] ?? null;
            $videoUrl = $status['video_url']                                 // normalized top-level (our own)
                ?? $status['url']                                           // generic url
                ?? $status['video']                                         // generic video field
                ?? (is_string($outputVideo) ? $outputVideo : null)           // Luma: output.video as string
                ?? ($status['output']['video_url'] ?? null)                 // Kling: output.video_url
                ?? ($status['output']['video']['resource_without_watermark'] ?? null) // Kling: works[0].video.resource_without_watermark (if later mapped)
                ?? ($status['output']['video']['url'] ?? null)              // output.video.url (object)
                ?? $status['result_url']
                ?? ($status['data']['video_url'] ?? null)
                ?? ($status['data']['url'] ?? null)
                ?? ($status['data']['video'] ?? null)
                ?? ($status['data']['result_url'] ?? null)
                ?? null;

            if ($videoUrl) {
                // Return the URL directly - no need to download to local storage
                return $videoUrl;
            }
        } catch (Exception $e) {
            Log::error('PiAPI video retrieval failed', [
                'error' => $e->getMessage(),
                'taskId' => $taskId,
                'model' => $model,
            ]);
        }

        return null;
    }
}

