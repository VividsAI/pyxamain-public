<?php

namespace App\Extensions\ZImage\System\Services;

use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ZImageService
{
    public const BASE_URL = 'https://api.kie.ai';
    public const GENERATE_ENDPOINT = self::BASE_URL . '/api/v1/jobs/createTask';
    public const CHECK_ENDPOINT = self::BASE_URL . '/api/v1/jobs/recordInfo';

    /**
     * Convert width and height to aspect ratio
     * 
     * @param int $width
     * @param int $height
     * @return string Aspect ratio (1:1 | 4:3 | 3:4 | 16:9 | 9:16)
     */
    public static function calculateAspectRatio(int $width, int $height): string
    {
        $ratio = $width / $height;
        
        // Calculate which aspect ratio is closest
        $ratios = [
            '1:1' => 1.0,
            '4:3' => 4/3,
            '3:4' => 3/4,
            '16:9' => 16/9,
            '9:16' => 9/16,
        ];
        
        $closest = '1:1';
        $minDiff = abs($ratio - 1.0);
        
        foreach ($ratios as $aspectRatio => $value) {
            $diff = abs($ratio - $value);
            if ($diff < $minDiff) {
                $minDiff = $diff;
                $closest = $aspectRatio;
            }
        }
        
        return $closest;
    }

    /**
     * Generate image using Kie.ai API for Pyxal
     * Based on: https://kie.ai/z-image
     * 
     * @param string $prompt
     * @param string $aspectRatio Aspect ratio (1:1 | 4:3 | 3:4 | 16:9 | 9:16)
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generate(
        string $prompt,
        string $aspectRatio = '1:1'
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        // Validate aspect ratio
        $validAspectRatios = ['1:1', '4:3', '3:4', '16:9', '9:16'];
        if (!in_array($aspectRatio, $validAspectRatios, true)) {
            throw new RuntimeException(__('Invalid aspect ratio. Must be one of: 1:1, 4:3, 3:4, 16:9, 9:16'));
        }

        $model = 'z-image';
        
        $input = [
            'prompt' => trim($prompt),
            'aspect_ratio' => $aspectRatio,
        ];

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post(self::GENERATE_ENDPOINT, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Pyxal API request failed');
            
            Log::error('Kie.ai Pyxal API request failed', [
                'status' => $statusCode,
                'code' => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload' => $payload,
                'response' => $responseData,
                'error' => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Pyxal task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Check status of Pyxal generation task
     * 
     * @param string $taskId
     * @return array|null Status response with image URL if completed, null otherwise
     */
    public static function check($taskId)
    {
        if (empty($taskId)) {
            return null;
        }

        try {
            $endpoint = self::CHECK_ENDPOINT . '?taskId=' . urlencode($taskId);
            $apiKey = ApiHelper::setKieAIKey();

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept'        => 'application/json',
            ])->timeout(300)
                ->get($endpoint);

            if ($response->failed()) {
                Log::error('Kie.ai Pyxal status check failed', [
                    'status' => $response->status(),
                    'endpoint' => $endpoint,
                    'taskId' => $taskId,
                    'response' => $response->json(),
                ]);
                return null;
            }

            $responseData = $response->json();
            
            if (!isset($responseData['code']) || $responseData['code'] !== 200) {
                return null;
            }

            $data = $responseData['data'] ?? [];
            $state = $data['state'] ?? 'unknown';

            // Normalize fail variants to a single canonical value
            if (in_array($state, ['fail', 'failed', 'error', 'FAILED'], true)) {
                $state = 'failed';
            }

            // Parse resultJson to get image URL or error details
            $resultJson = $data['resultJson'] ?? null;
            if ($resultJson) {
                if (is_string($resultJson)) {
                    $resultJson = json_decode($resultJson, true);
                }

                // Check for image URL in various possible locations
                $imageUrl = $resultJson['resultUrls'][0]
                    ?? $resultJson['url']
                    ?? $resultJson['image_url']
                    ?? $resultJson['output']
                    ?? null;

                if ($imageUrl && $state === 'success') {
                    return [
                        'state' => $state,
                        'image' => ['url' => $imageUrl],
                    ];
                }

                // Extract error message from resultJson for failed tasks
                if ($state === 'failed') {
                    $errorMsg = $resultJson['errorMessage'] ?? $resultJson['error'] ?? $resultJson['msg'] ?? $resultJson['message'] ?? null;
                    if ($errorMsg) {
                        return [
                            'state'    => $state,
                            'errorMsg' => $errorMsg,
                        ];
                    }
                }
            }

            $errorMsg = $data['failMsg'] ?? $data['errMsg'] ?? $data['msg'] ?? $data['errorMessage'] ?? $data['error'] ?? null;
            return [
                'state'    => $state,
                'errorMsg' => $errorMsg,
            ];
        } catch (\Exception $e) {
            Log::error('Kie.ai Pyxal status check exception', [
                'error' => $e->getMessage(),
                'taskId' => $taskId,
            ]);
            return null;
        }
    }

    public static function downloadImageToStorage($url = null, $filename = null)
    {
        if (! $url) {
            return null;
        }

        // Download from URL
        $response = Http::get($url);

        // If file downloaded successfully, continue
        if ($response->successful()) {
            // Get file content
            $fileContent = $response->body();

            // Determine file extension
            $extension = pathinfo($url, PATHINFO_EXTENSION);

            // If filename not provided, create one
            if (! $filename) {
                $filename = uniqid('image_') . '.' . $extension;
            } else {
                $filename .= '.' . $extension;
            }

            $image_storage = Helper::settingTwo('ai_image_storage');

            if ($image_storage === 'r2') {
                Storage::disk('r2')->put($filename, $fileContent);

                return Storage::disk('r2')->url($filename);
            } elseif ($image_storage === 's3') {
                Storage::disk('s3')->put($filename, $fileContent);

                return Storage::disk('s3')->url($filename);
            }

            // save file on local storage or aws s3
            Storage::disk('thumbs')->put($filename, $fileContent);

            $dump = Storage::disk('public')->put($filename, $fileContent);

            if ($dump) {
                return '/uploads/' . $filename;
            }

            return 'error';
        }

        // return false when fail
        return null;
    }
}

