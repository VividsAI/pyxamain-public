<?php

declare(strict_types=1);

namespace App\Domains\Engine\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class KieAIImageService
{
    public const BASE_URL = 'https://api.kie.ai';

    public const GENERATE_ENDPOINT = self::BASE_URL . '/api/v1/jobs/createTask';

    /** Midjourney-specific generate endpoint (taskType, prompt, speed, etc.). */
    public const MJ_GENERATE_ENDPOINT = self::BASE_URL . '/api/v1/mj/generate';

    public const CHECK_ENDPOINT = self::BASE_URL . '/api/v1/jobs/recordInfo';

    /** Midjourney-specific status endpoint for task details. */
    public const MJ_CHECK_ENDPOINT = self::BASE_URL . '/api/v1/mj/record-info';

    /** FLUX.1 Kontext generate/status endpoints (dedicated API, not jobs/createTask). */
    public const FLUX_KONTEXT_GENERATE_ENDPOINT = self::BASE_URL . '/api/v1/flux/kontext/generate';

    public const FLUX_KONTEXT_CHECK_ENDPOINT = self::BASE_URL . '/api/v1/flux/kontext/record-info';

    /**
     * Generate image using Kie.ai API for Nano Banana (google/nano-banana)
     * 
     * @param string $prompt
     * @param array $params Optional parameters: output_format, image_size
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateNanoBanana(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $model = 'google/nano-banana';
        
        $input = [
            'prompt' => trim($prompt),
        ];

        // Add output_format (png|jpeg)
        if (isset($params['output_format']) && !empty($params['output_format'])) {
            $input['output_format'] = $params['output_format'];
        }

        // Add image_size (1:1|9:16|16:9|3:4|4:3|3:2|2:3|5:4|4:5|21:9|auto)
        if (isset($params['image_size']) && !empty($params['image_size'])) {
            $input['image_size'] = $params['image_size'];
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Nano Banana API request failed');
            
            Log::error('Kie.ai Nano Banana API request failed', [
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
            Log::error('Kie.ai Nano Banana task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Nano Banana Edit (google/nano-banana-edit).
     *
     * Image editing variant of Nano Banana: requires one or more input image URLs.
     *
     * @param string $prompt
     * @param array $params Required: image_urls (array of image URLs). Optional: output_format, image_size
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateNanoBananaEdit(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $imageUrls = $params['image_urls'] ?? null;
        if (!is_array($imageUrls)) {
            $imageUrls = [];
        }
        $imageUrls = array_values(array_filter(array_map(static function ($url) {
            return is_string($url) ? trim($url) : '';
        }, $imageUrls), static fn ($url) => $url !== ''));

        if (empty($imageUrls)) {
            throw new RuntimeException(__('At least one input image is required for Nano Banana Edit'));
        }

        $model = 'google/nano-banana-edit';

        $input = [
            'prompt'     => trim($prompt),
            'image_urls' => $imageUrls,
        ];

        // Add output_format (png|jpeg)
        if (!empty($params['output_format'])) {
            $input['output_format'] = $params['output_format'];
        }

        // Add image_size (1:1|9:16|16:9|3:4|4:3|3:2|2:3|5:4|4:5|21:9|auto)
        if (!empty($params['image_size'])) {
            $input['image_size'] = $params['image_size'];
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Nano Banana Edit API request failed');

            Log::error('Kie.ai Nano Banana Edit API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Nano Banana Edit task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Whether the entity uses Kie for Nano Banana image-to-image / edit flows.
     */
    public static function isNanoBananaKieEditEntity(EntityEnum $entity): bool
    {
        return in_array($entity, [
            EntityEnum::NANO_BANANA_EDIT,
            EntityEnum::NANO_BANANA_PRO_EDIT,
            EntityEnum::NANO_BANANA_2_EDIT,
        ], true);
    }

    /**
     * Dispatch Nano Banana edit variants through the correct Kie model.
     *
     * @param  array<int, string>  $imageUrls
     */
    public static function dispatchNanoBananaKieEdit(EntityEnum $entity, string $prompt, array $imageUrls, array $options = []): string
    {
        $imageUrls = array_values(array_filter(array_map(
            static fn ($url) => is_string($url) ? trim($url) : '',
            $imageUrls
        ), static fn ($url) => $url !== ''));

        if ($imageUrls === []) {
            throw new RuntimeException(__('At least one input image is required for Nano Banana Edit'));
        }

        return match ($entity) {
            EntityEnum::NANO_BANANA_EDIT => self::generateNanoBananaEdit($prompt, [
                'image_urls'    => $imageUrls,
                'image_size'    => $options['image_size'] ?? $options['aspect_ratio'] ?? 'auto',
                'output_format' => $options['output_format'] ?? null,
            ]),
            EntityEnum::NANO_BANANA_PRO_EDIT => self::generateNanoBananaPro($prompt, [
                'image_input'   => $imageUrls,
                'aspect_ratio'  => $options['aspect_ratio'] ?? 'auto',
                'resolution'    => $options['resolution'] ?? '1K',
                'output_format' => $options['output_format'] ?? null,
            ]),
            EntityEnum::NANO_BANANA_2_EDIT => self::generateNanoBanana2($prompt, [
                'image_input'   => $imageUrls,
                'aspect_ratio'  => $options['aspect_ratio'] ?? 'auto',
                'resolution'    => $options['resolution'] ?? '1K',
                'output_format' => $options['output_format'] ?? null,
            ]),
            default => throw new RuntimeException(__('Unsupported Nano Banana edit model: :model', ['model' => $entity->value])),
        };
    }

    /**
     * Generate image using Kie.ai API for Nano Banana Pro (nano-banana-pro)
     * 
     * @param string $prompt
     * @param array $params Optional parameters: image_input, aspect_ratio, resolution, output_format
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateNanoBananaPro(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $model = 'nano-banana-pro';
        
        $input = [
            'prompt' => trim($prompt),
        ];

        // Add image_input (array of image URLs)
        if (isset($params['image_input']) && is_array($params['image_input']) && !empty($params['image_input'])) {
            $input['image_input'] = $params['image_input'];
        }

        // Add aspect_ratio (1:1|2:3|3:2|3:4|4:3|4:5|5:4|9:16|16:9|21:9|auto)
        if (isset($params['aspect_ratio']) && !empty($params['aspect_ratio'])) {
            $input['aspect_ratio'] = $params['aspect_ratio'];
        }

        // Add resolution (1K|2K|4K)
        if (isset($params['resolution']) && !empty($params['resolution'])) {
            $input['resolution'] = $params['resolution'];
        }

        // Add output_format (png|jpg)
        if (isset($params['output_format']) && !empty($params['output_format'])) {
            $input['output_format'] = $params['output_format'];
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Nano Banana Pro API request failed');
            
            Log::error('Kie.ai Nano Banana Pro API request failed', [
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
            Log::error('Kie.ai Nano Banana Pro task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Nano Banana 2 (nano-banana-2)
     *
     * @param string $prompt
     * @param array $params Optional parameters: image_input, aspect_ratio, resolution, output_format, google_search
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateNanoBanana2(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $model = 'nano-banana-2';

        $input = [
            'prompt' => trim($prompt),
        ];

        // Add image_input (array of image URLs)
        if (isset($params['image_input']) && is_array($params['image_input']) && !empty($params['image_input'])) {
            $input['image_input'] = $params['image_input'];
        }

        // Add aspect_ratio (1:1|1:4|1:8|2:3|3:2|3:4|4:1|4:3|4:5|5:4|8:1|9:16|16:9|21:9|auto)
        if (isset($params['aspect_ratio']) && !empty($params['aspect_ratio'])) {
            $input['aspect_ratio'] = $params['aspect_ratio'];
        }

        // Add resolution (1K|2K|4K)
        if (isset($params['resolution']) && !empty($params['resolution'])) {
            $input['resolution'] = $params['resolution'];
        }

        // Add output_format (jpg|png)
        if (isset($params['output_format']) && !empty($params['output_format'])) {
            $input['output_format'] = $params['output_format'];
        }

        // Add google_search (bool) if provided
        if (isset($params['google_search'])) {
            $input['google_search'] = filter_var($params['google_search'], FILTER_VALIDATE_BOOLEAN);
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Nano Banana 2 API request failed');

            Log::error('Kie.ai Nano Banana 2 API request failed', [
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
            Log::error('Kie.ai Nano Banana 2 task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for GPT Image 1.5 image-to-image
     * Model: gpt-image/1.5-image-to-image with quality (medium|high)
     *
     * @param string $prompt
     * @param string $quality 'medium' or 'high'
     * @param string $aspectRatio e.g. 1:1, 3:2, 4:3, 16:9, 9:16
     * @param array<int, string> $imageInputUrls Required: array of image URLs (input for image-to-image)
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateGptImage15I2I(
        string $prompt,
        string $quality,
        string $aspectRatio = '1:1',
        array $imageInputUrls = []
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        if (empty($imageInputUrls)) {
            throw new RuntimeException(__('At least one input image is required for GPT Image 1.5 image-to-image'));
        }

        $validQuality = ['medium', 'high'];
        if (!in_array($quality, $validQuality, true)) {
            throw new RuntimeException(__('Quality must be medium or high'));
        }

        $model = 'gpt-image/1.5-image-to-image';

        $input = [
            'prompt' => trim($prompt),
            'quality' => $quality,
            'aspect_ratio' => $aspectRatio,
            'input_urls' => array_values($imageInputUrls),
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai GPT Image 1.5 API request failed');

            Log::error('Kie.ai GPT Image 1.5 image-to-image API request failed', [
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
            Log::error('Kie.ai GPT Image 1.5 task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for GPT Image 1.5 text-to-image
     * Model: gpt-image/1.5-text-to-image with quality (medium|high)
     *
     * @param string $prompt
     * @param string $quality 'medium' or 'high'
     * @param string $aspectRatio e.g. 1:1, 3:2, 4:3, 16:9, 9:16
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateGptImage15T2I(
        string $prompt,
        string $quality,
        string $aspectRatio = '1:1'
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $validQuality = ['medium', 'high'];
        if (!in_array($quality, $validQuality, true)) {
            throw new RuntimeException(__('Quality must be medium or high'));
        }

        $model = 'gpt-image/1.5-text-to-image';

        $input = [
            'prompt'       => trim($prompt),
            'quality'      => $quality,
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai GPT Image 1.5 T2I API request failed');

            Log::error('Kie.ai GPT Image 1.5 text-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (!$taskId) {
            Log::error('Kie.ai GPT Image 1.5 T2I task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for GPT Image 2 text-to-image
     * Model: gpt-image-2-text-to-image with resolution (1K|2K|4K)
     *
     * @param string $prompt
     * @param string $resolution '1K', '2K', or '4K'
     * @param string $aspectRatio e.g. auto, 1:1, 3:2, 2:3, 16:9, 9:16
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateGptImage2T2I(
        string $prompt,
        string $resolution = '1K',
        string $aspectRatio = '1:1'
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $aspectRatio = $aspectRatio !== '' ? trim($aspectRatio) : '1:1';
        $resolution = self::normalizeGptImage2ResolutionForAspectRatio($resolution, $aspectRatio);

        $model = 'gpt-image-2-text-to-image';

        $input = [
            'prompt'       => trim($prompt),
            'aspect_ratio' => $aspectRatio,
            'resolution'   => $resolution,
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai GPT Image 2 T2I API request failed');

            Log::error('Kie.ai GPT Image 2 text-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (! $taskId) {
            Log::error('Kie.ai GPT Image 2 T2I task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for GPT Image 2 image-to-image
     * Model: gpt-image-2-image-to-image with resolution (1K|2K|4K)
     *
     * @param string $prompt
     * @param string $resolution '1K', '2K', or '4K'
     * @param string $aspectRatio e.g. auto, 1:1, 3:2, 2:3, 16:9, 9:16
     * @param array<int, string> $inputUrls Required: array of source image URLs (max 16)
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateGptImage2I2I(
        string $prompt,
        string $resolution = '1K',
        string $aspectRatio = '1:1',
        array $inputUrls = []
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        if (empty($inputUrls)) {
            throw new RuntimeException(__('At least one input image is required for GPT Image 2 image-to-image'));
        }

        $aspectRatio = $aspectRatio !== '' ? trim($aspectRatio) : '1:1';
        $resolution = self::normalizeGptImage2ResolutionForAspectRatio($resolution, $aspectRatio);

        $model = 'gpt-image-2-image-to-image';

        $input = [
            'prompt'       => trim($prompt),
            'input_urls'   => array_values(array_slice($inputUrls, 0, 16)),
            'aspect_ratio' => $aspectRatio,
            'resolution'   => $resolution,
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai GPT Image 2 I2I API request failed');

            Log::error('Kie.ai GPT Image 2 image-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (! $taskId) {
            Log::error('Kie.ai GPT Image 2 I2I task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    private static function normalizeGptImage2Resolution(string $resolution): string
    {
        $resolution = strtoupper(trim($resolution));
        $validResolution = ['1K', '2K', '4K'];

        return in_array($resolution, $validResolution, true) ? $resolution : '1K';
    }

    /**
     * Resolutions allowed for GPT Image 2 given the selected aspect ratio (Kie API constraints).
     *
     * @return list<string>
     */
    public static function gptImage2AllowedResolutions(?string $aspectRatio): array
    {
        $aspectRatio = trim((string) ($aspectRatio ?? ''));

        if ($aspectRatio === '' || $aspectRatio === 'auto') {
            return ['1K'];
        }

        if ($aspectRatio === '1:1') {
            return ['1K', '2K'];
        }

        return ['1K', '2K', '4K'];
    }

    public static function normalizeGptImage2ResolutionForAspectRatio(string $resolution, ?string $aspectRatio): string
    {
        $resolution = self::normalizeGptImage2Resolution($resolution);
        $allowed = self::gptImage2AllowedResolutions($aspectRatio);

        if (in_array($resolution, $allowed, true)) {
            return $resolution;
        }

        return $allowed[0];
    }

    /**
     * Safety tolerance values allowed for FLUX.1 Kontext (Kie API constraints).
     *
     * @return list<int>
     */
    public static function fluxKontextAllowedSafetyTolerance(bool $hasInputImage): array
    {
        return $hasInputImage ? [0, 1, 2] : [0, 1, 2, 3, 4, 5, 6];
    }

    public static function normalizeFluxKontextSafetyTolerance(int|string $value, bool $hasInputImage): int
    {
        $value = (int) $value;
        $allowed = self::fluxKontextAllowedSafetyTolerance($hasInputImage);

        if (in_array($value, $allowed, true)) {
            return $value;
        }

        return 2;
    }

    public static function fluxKontextApiModel(string $tier): string
    {
        return strtolower(trim($tier)) === 'max' ? 'flux-kontext-max' : 'flux-kontext-pro';
    }

    /**
     * Generate image using Kie.ai FLUX.1 Kontext API (text-to-image or image editing).
     *
     * @param  array{
     *     input_image?: string|null,
     *     aspect_ratio?: string|null,
     *     enable_translation?: bool|string|int|null,
     *     output_format?: string|null,
     *     prompt_upsampling?: bool|string|int|null,
     *     safety_tolerance?: int|string|null,
     * }  $options
     * @throws RuntimeException
     */
    public static function generateFluxKontext(string $prompt, string $tier, array $options = []): string
    {
        if (empty(trim($prompt))) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $inputImage = trim((string) ($options['input_image'] ?? ''));
        $hasInputImage = $inputImage !== '';

        $payload = [
            'prompt' => trim($prompt),
            'model'  => self::fluxKontextApiModel($tier),
        ];

        if (isset($options['enable_translation'])) {
            $payload['enableTranslation'] = filter_var($options['enable_translation'], FILTER_VALIDATE_BOOLEAN);
        }

        if ($hasInputImage) {
            $payload['inputImage'] = $inputImage;
        }

        $aspectRatio = trim((string) ($options['aspect_ratio'] ?? ''));
        if ($aspectRatio !== '' && $aspectRatio !== 'original') {
            $validRatios = ['21:9', '16:9', '4:3', '1:1', '3:4', '9:16'];
            if (in_array($aspectRatio, $validRatios, true)) {
                $payload['aspectRatio'] = $aspectRatio;
            }
        } elseif (! $hasInputImage) {
            $payload['aspectRatio'] = '16:9';
        }

        $outputFormat = strtolower(trim((string) ($options['output_format'] ?? 'jpeg')));
        if (in_array($outputFormat, ['jpeg', 'png'], true)) {
            $payload['outputFormat'] = $outputFormat;
        }

        if (isset($options['prompt_upsampling'])) {
            $payload['promptUpsampling'] = filter_var($options['prompt_upsampling'], FILTER_VALIDATE_BOOLEAN);
        }

        if (isset($options['safety_tolerance'])) {
            $payload['safetyTolerance'] = self::normalizeFluxKontextSafetyTolerance(
                $options['safety_tolerance'],
                $hasInputImage
            );
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post(self::FLUX_KONTEXT_GENERATE_ENDPOINT, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai FLUX.1 Kontext API request failed');

            Log::error('Kie.ai FLUX.1 Kontext API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::FLUX_KONTEXT_GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId']
            ?? $responseData['data']['task_id']
            ?? $responseData['taskId']
            ?? null;

        if (! $taskId) {
            Log::error('Kie.ai FLUX.1 Kontext task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return (string) $taskId;
    }

    /**
     * Generate image using Kie.ai API for Seedream 5 Lite text-to-image
     * Model: seedream/5-lite-text-to-image with quality (basic|high)
     *
     * @param string $prompt
     * @param string $quality 'basic' or 'high'
     * @param string $aspectRatio e.g. 1:1, 4:3, 16:9
     * @param bool $nsfwChecker Defaults to false
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateSeedream5LiteT2I(
        string $prompt,
        string $quality,
        string $aspectRatio = '1:1',
        bool $nsfwChecker = false
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $validQuality = ['basic', 'high'];
        if (! in_array($quality, $validQuality, true)) {
            throw new RuntimeException(__('Quality must be basic or high'));
        }

        $validAspectRatios = ['1:1', '4:3', '3:4', '16:9', '9:16', '2:3', '3:2', '21:9'];
        $aspectRatio = trim($aspectRatio) !== '' ? trim($aspectRatio) : '1:1';
        if (! in_array($aspectRatio, $validAspectRatios, true)) {
            $aspectRatio = '1:1';
        }

        $model = 'seedream/5-lite-text-to-image';

        $input = [
            'prompt'        => trim($prompt),
            'aspect_ratio'  => $aspectRatio,
            'quality'       => $quality,
            'nsfw_checker'  => $nsfwChecker,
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Seedream 5 Lite T2I API request failed');

            Log::error('Kie.ai Seedream 5 Lite text-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (! $taskId) {
            Log::error('Kie.ai Seedream 5 Lite T2I task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Seedream 5 Lite image-to-image
     * Model: seedream/5-lite-image-to-image with quality (basic|high)
     *
     * @param string $prompt
     * @param string $quality 'basic' or 'high'
     * @param array $imageUrls Up to 14 input image URLs
     * @param string $aspectRatio e.g. 1:1, 4:3, 16:9
     * @param bool $nsfwChecker Defaults to false
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateSeedream5LiteI2I(
        string $prompt,
        string $quality,
        array $imageUrls,
        string $aspectRatio = '1:1',
        bool $nsfwChecker = false
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        if (empty($imageUrls)) {
            throw new RuntimeException(__('At least one input image is required for Seedream 5 Lite image-to-image'));
        }

        $validQuality = ['basic', 'high'];
        if (! in_array($quality, $validQuality, true)) {
            throw new RuntimeException(__('Quality must be basic or high'));
        }

        $validAspectRatios = ['1:1', '4:3', '3:4', '16:9', '9:16', '2:3', '3:2', '21:9'];
        $aspectRatio = trim($aspectRatio) !== '' ? trim($aspectRatio) : '1:1';
        if (! in_array($aspectRatio, $validAspectRatios, true)) {
            $aspectRatio = '1:1';
        }

        $model = 'seedream/5-lite-image-to-image';

        $input = [
            'prompt'        => trim($prompt),
            'image_urls'    => array_values(array_slice($imageUrls, 0, 14)),
            'aspect_ratio'  => $aspectRatio,
            'quality'       => $quality,
            'nsfw_checker'  => $nsfwChecker,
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Seedream 5 Lite I2I API request failed');

            Log::error('Kie.ai Seedream 5 Lite image-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (! $taskId) {
            Log::error('Kie.ai Seedream 5 Lite I2I task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Ideogram v3 text-to-image
     * Model: ideogram/v3-text-to-image with rendering_speed (TURBO|BALANCED|QUALITY)
     *
     * @param string $prompt
     * @param string $renderingSpeed TURBO, BALANCED, or QUALITY
     * @param array $options Optional: image_size, style (AUTO|GENERAL|REALISTIC|DESIGN), expand_prompt (bool), negative_prompt (string), seed (int)
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateIdeogramV3T2I(
        string $prompt,
        string $renderingSpeed,
        array $options = []
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $validSpeed = ['TURBO', 'BALANCED', 'QUALITY'];
        if (!in_array($renderingSpeed, $validSpeed, true)) {
            throw new RuntimeException(__('Rendering speed must be TURBO, BALANCED, or QUALITY'));
        }

        $model = 'ideogram/v3-text-to-image';

        $input = [
            'prompt'           => trim($prompt),
            'rendering_speed'  => $renderingSpeed,
        ];

        $imageSize = $options['image_size'] ?? 'square';
        if ($imageSize !== '') {
            $input['image_size'] = $imageSize;
        }

        $validStyles = ['AUTO', 'GENERAL', 'REALISTIC', 'DESIGN'];
        if (isset($options['style']) && in_array($options['style'], $validStyles, true)) {
            $input['style'] = $options['style'];
        }

        if (isset($options['expand_prompt'])) {
            $input['expand_prompt'] = filter_var($options['expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }

        if (!empty($options['negative_prompt'])) {
            $input['negative_prompt'] = trim((string) $options['negative_prompt']);
        }

        if (isset($options['seed']) && $options['seed'] !== '' && $options['seed'] !== null) {
            $input['seed'] = (int) $options['seed'];
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Ideogram V3 API request failed');

            Log::error('Kie.ai Ideogram V3 text-to-image API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Ideogram V3 task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Check status of image generation task
     * 
     * @param string $taskId
     * @return array|null Status response with image URL if completed, null otherwise
     */
    public static function check(string $taskId): ?array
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
                Log::error('Kie.ai image status check failed', [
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

                // resultUrls: return all so Ideogram Character can create one record per image
                $resultUrls = $resultJson['resultUrls'] ?? null;
                if (is_array($resultUrls) && !empty($resultUrls) && $state === 'success') {
                    return [
                        'state'      => $state,
                        'image'      => ['url' => $resultUrls[0]],
                        'resultUrls' => $resultUrls,
                    ];
                }

                $imageUrl = $resultJson['url']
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
            Log::error('Kie.ai image status check exception', [
                'error' => $e->getMessage(),
                'taskId' => $taskId,
            ]);
            return null;
        }
    }

    /**
     * Check status of Midjourney image generation task (MJ API).
     *
     * Uses the Midjourney-specific endpoint: /api/v1/mj/record-info?taskId={taskId}
     *
     * @param  string  $taskId
     * @return array<string,mixed>|null
     */
    public static function checkMidjourney(string $taskId): ?array
    {
        if (empty($taskId)) {
            return null;
        }

        try {
            $endpoint = self::MJ_CHECK_ENDPOINT . '?taskId=' . urlencode($taskId);
            $apiKey = ApiHelper::setKieAIKey();

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept'        => 'application/json',
            ])->timeout(300)
                ->get($endpoint);

            if ($response->failed()) {
                Log::error('Kie.ai Midjourney status check failed', [
                    'status'   => $response->status(),
                    'endpoint' => $endpoint,
                    'taskId'   => $taskId,
                    'response' => $response->json(),
                ]);
                return null;
            }

            $responseData = $response->json();

            if (!isset($responseData['code']) || (int) $responseData['code'] !== 200) {
                return null;
            }

            $data = $responseData['data'] ?? [];

            // Midjourney API uses successFlag (0 generating, 1 success, 2/3 failed)
            $successFlag = $data['successFlag'] ?? null;
            $state = match ($successFlag) {
                1       => 'success',
                0       => 'generating',
                2, 3    => 'failed',
                default => 'unknown',
            };

            $resultInfo = $data['resultInfoJson'] ?? null;
            if ($resultInfo) {
                if (is_string($resultInfo)) {
                    $resultInfo = json_decode($resultInfo, true);
                }

                // resultInfoJson.resultUrls is an array of { resultUrl: string }
                $resultUrls = [];
                if (isset($resultInfo['resultUrls']) && is_array($resultInfo['resultUrls'])) {
                    foreach ($resultInfo['resultUrls'] as $item) {
                        if (is_array($item) && !empty($item['resultUrl'])) {
                            $resultUrls[] = (string) $item['resultUrl'];
                        }
                    }
                }

                if (!empty($resultUrls) && $state === 'success') {
                    return [
                        'state'      => $state,
                        'image'      => ['url' => $resultUrls[0]],
                        'resultUrls' => $resultUrls,
                    ];
                }
            }

            $errorMsg = $data['errMsg'] ?? $data['msg'] ?? $data['errorMessage'] ?? $data['error'] ?? null;
            return [
                'state'    => $state,
                'errorMsg' => $errorMsg,
            ];
        } catch (\Exception $e) {
            Log::error('Kie.ai Midjourney status check exception', [
                'error'  => $e->getMessage(),
                'taskId' => $taskId,
            ]);
            return null;
        }
    }

    /**
     * Check status of FLUX.1 Kontext image generation task.
     *
     * @return array<string,mixed>|null
     */
    public static function checkFluxKontext(string $taskId): ?array
    {
        if (empty($taskId)) {
            return null;
        }

        try {
            $endpoint = self::FLUX_KONTEXT_CHECK_ENDPOINT . '?taskId=' . urlencode($taskId);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
                'Accept'        => 'application/json',
            ])->timeout(300)
                ->get($endpoint);

            if ($response->failed()) {
                Log::error('Kie.ai FLUX.1 Kontext status check failed', [
                    'status'   => $response->status(),
                    'endpoint' => $endpoint,
                    'taskId'   => $taskId,
                    'response' => $response->json(),
                ]);

                return null;
            }

            $responseData = $response->json();

            if (! isset($responseData['code']) || (int) $responseData['code'] !== 200) {
                return null;
            }

            $data = $responseData['data'] ?? [];
            if (is_string($data)) {
                $data = json_decode($data, true) ?? [];
            }
            if (! is_array($data)) {
                $data = [];
            }

            $successFlag = $data['successFlag'] ?? $data['taskStatus'] ?? $data['status'] ?? null;
            $successFlagInt = is_numeric($successFlag) ? (int) $successFlag : null;

            $responsePayload = $data['response'] ?? [];
            if (is_string($responsePayload)) {
                $responsePayload = json_decode($responsePayload, true) ?? [];
            }
            if (! is_array($responsePayload)) {
                $responsePayload = [];
            }

            $resultImageUrl = $responsePayload['resultImageUrl']
                ?? $responsePayload['result_image_url']
                ?? $data['resultImageUrl']
                ?? $data['result_image_url']
                ?? null;

            $hasImageUrl = is_string($resultImageUrl) && trim($resultImageUrl) !== '';

            $state = match ($successFlagInt) {
                1       => 'success',
                0       => 'generating',
                2, 3    => 'failed',
                default => $hasImageUrl ? 'success' : 'generating',
            };

            if ($hasImageUrl && $state === 'success') {
                return [
                    'state' => $state,
                    'image' => ['url' => trim($resultImageUrl)],
                ];
            }

            $errorMsg = $data['errorMessage']
                ?? $data['errMsg']
                ?? $data['msg']
                ?? $data['error']
                ?? null;

            if ($state === 'failed' && empty($errorMsg) && isset($data['errorCode'])) {
                $errorMsg = (string) $data['errorCode'];
            }

            return [
                'state'    => $state,
                'errorMsg' => $errorMsg,
            ];
        } catch (\Exception $e) {
            Log::error('Kie.ai FLUX.1 Kontext status check exception', [
                'error'  => $e->getMessage(),
                'taskId' => $taskId,
            ]);

            return null;
        }
    }

    /**
     * Generate image using Kie.ai API for Ideogram Character
     * Model: ideogram/character with reference_image_urls (up to 5), rendering_speed, num_images
     *
     * @param string $prompt
     * @param array $referenceImageUrls Up to 5 image URLs for character reference
     * @param string $renderingSpeed TURBO, BALANCED, or QUALITY
     * @param int $numImages 1, 2, 3, or 4
     * @param array $options Optional: style (AUTO|REALISTIC|FICTION), expand_prompt (bool), image_size, seed (int), negative_prompt (string)
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateIdeogramCharacter(
        string $prompt,
        array $referenceImageUrls,
        string $renderingSpeed,
        int $numImages,
        array $options = []
    ): string {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required for Ideogram Character'));
        }
        if (empty($referenceImageUrls)) {
            throw new RuntimeException(__('At least one reference image is required for Ideogram Character'));
        }
        $referenceImageUrls = array_slice(array_values(array_filter(array_map('trim', $referenceImageUrls))), 0, 5);
        if (empty($referenceImageUrls)) {
            throw new RuntimeException(__('At least one valid reference image URL is required'));
        }

        $validSpeed = ['TURBO', 'BALANCED', 'QUALITY'];
        if (!in_array($renderingSpeed, $validSpeed, true)) {
            throw new RuntimeException(__('Rendering speed must be TURBO, BALANCED, or QUALITY'));
        }
        if (!in_array($numImages, [1, 2, 3, 4], true)) {
            throw new RuntimeException(__('num_images must be 1, 2, 3, or 4'));
        }

        $model = 'ideogram/character';

        $input = [
            'prompt'                => trim($prompt),
            'reference_image_urls'  => $referenceImageUrls,
            'rendering_speed'       => $renderingSpeed,
            'num_images'            => (string) $numImages,
        ];

        $validStyles = ['AUTO', 'REALISTIC', 'FICTION'];
        if (isset($options['style']) && in_array($options['style'], $validStyles, true)) {
            $input['style'] = $options['style'];
        }

        if (isset($options['expand_prompt'])) {
            $input['expand_prompt'] = filter_var($options['expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }

        if (isset($options['image_size']) && $options['image_size'] !== '') {
            $input['image_size'] = $options['image_size'];
        }

        if (isset($options['seed']) && $options['seed'] !== '' && $options['seed'] !== null) {
            $input['seed'] = (int) $options['seed'];
        }

        if (!empty($options['negative_prompt'])) {
            $input['negative_prompt'] = trim((string) $options['negative_prompt']);
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Ideogram Character API request failed');

            Log::error('Kie.ai Ideogram Character API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Ideogram Character task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Google Imagen 4.
     * Model: google/imagen4 with support for aspect_ratio, seed, negative_prompt.
     *
     * @param string $prompt
     * @param array $params Optional parameters: aspect_ratio, seed, negative_prompt
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateImagen4(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $model = 'google/imagen4';

        $input = [
            'prompt' => trim($prompt),
        ];

        if (!empty($params['aspect_ratio'])) {
            $input['aspect_ratio'] = (string) $params['aspect_ratio'];
        }

        if (array_key_exists('seed', $params) && $params['seed'] !== '' && $params['seed'] !== null) {
            $input['seed'] = (int) $params['seed'];
        }

        if (!empty($params['negative_prompt'])) {
            $input['negative_prompt'] = trim((string) $params['negative_prompt']);
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Imagen 4 API request failed');

            Log::error('Kie.ai Imagen 4 API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId']
            ?? $responseData['data']['task_id']
            ?? $responseData['taskId']
            ?? $responseData['task_id']
            ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Imagen 4 task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Google Imagen 4 Fast.
     * Model: google/imagen4-fast with support for aspect_ratio, num_images, seed, negative_prompt.
     *
     * @param string $prompt
     * @param array $params Optional parameters: aspect_ratio, num_images, seed, negative_prompt
     * @return string Task ID
     * @throws RuntimeException
     */
    public static function generateImagen4Fast(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $model = 'google/imagen4-fast';

        $input = [
            'prompt' => trim($prompt),
        ];

        if (!empty($params['aspect_ratio'])) {
            $input['aspect_ratio'] = (string) $params['aspect_ratio'];
        }

        if (!empty($params['num_images'])) {
            // Kie.ai expects num_images as a string '1' | '2' | '3' | '4'
            $input['num_images'] = (string) $params['num_images'];
        }

        if (array_key_exists('seed', $params) && $params['seed'] !== '' && $params['seed'] !== null) {
            $input['seed'] = (int) $params['seed'];
        }

        if (!empty($params['negative_prompt'])) {
            $input['negative_prompt'] = trim((string) $params['negative_prompt']);
        }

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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Imagen 4 Fast API request failed');

            Log::error('Kie.ai Imagen 4 Fast API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId']
            ?? $responseData['data']['task_id']
            ?? $responseData['taskId']
            ?? $responseData['task_id']
            ?? null;

        if (!$taskId) {
            Log::error('Kie.ai Imagen 4 Fast task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Generate image using Kie.ai API for Midjourney API Fast (features/mj-api-fast).
     * Task type: mj_txt2img (text-to-image) with speed "fast".
     *
     * @param  string  $prompt
     * @param  array   $params Optional parameters: aspect_ratio, version, stylization, weirdness, variety, watermark, enable_translation, fileUrl, fileUrls
     * @return string Task ID
     *
     * @throws RuntimeException
     */
    public static function generateMjApiFast(string $prompt, array $params = []): string
    {
        if (empty($prompt)) {
            throw new RuntimeException(__('Prompt is required'));
        }

        $payload = [
            'taskType' => 'mj_txt2img',
            'speed'    => 'fast',
            'prompt'   => trim($prompt),
        ];

        if (!empty($params['aspect_ratio'])) {
            $payload['aspectRatio'] = (string) $params['aspect_ratio'];
        }

        if (!empty($params['version'])) {
            $payload['version'] = (string) $params['version'];
        }

        if (array_key_exists('stylization', $params) && $params['stylization'] !== '' && $params['stylization'] !== null) {
            $payload['stylization'] = (int) $params['stylization'];
        }

        if (array_key_exists('weirdness', $params) && $params['weirdness'] !== '' && $params['weirdness'] !== null) {
            $payload['weirdness'] = (int) $params['weirdness'];
        }

        if (array_key_exists('variety', $params) && $params['variety'] !== '' && $params['variety'] !== null) {
            $payload['variety'] = (int) $params['variety'];
        }

        if (!empty($params['watermark'])) {
            $payload['waterMark'] = (string) $params['watermark'];
        }

        if (array_key_exists('enable_translation', $params)) {
            $payload['enableTranslation'] = (bool) $params['enable_translation'];
        }

        if (!empty($params['fileUrl'])) {
            $payload['fileUrl'] = (string) $params['fileUrl'];
        }

        if (!empty($params['fileUrls']) && is_array($params['fileUrls'])) {
            $payload['fileUrls'] = array_values(array_filter($params['fileUrls']));
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
        ])->timeout(300)
            ->post(self::MJ_GENERATE_ENDPOINT, $payload);

        $responseData = $response->json() ?? [];
        $statusCode = $response->status();
        $responseCode = $responseData['code'] ?? null;

        if ($statusCode === 422 || $responseCode === 422) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Validation error');
            throw new RuntimeException($errorMessage);
        }

        if ($response->failed()) {
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Midjourney API Fast request failed');

            Log::error('Kie.ai Midjourney API Fast request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::MJ_GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId']
            ?? $responseData['data']['task_id']
            ?? $responseData['taskId']
            ?? $responseData['task_id']
            ?? null;

        if (!$taskId) {
            $apiMsg = $responseData['msg'] ?? $responseData['message'] ?? null;
            Log::error('Kie.ai Midjourney API Fast task ID not found', [
                'response' => $responseData,
                'endpoint' => self::MJ_GENERATE_ENDPOINT,
            ]);
            throw new RuntimeException($apiMsg ?: __('Failed to get task ID'));
        }

        return $taskId;
    }

    /**
     * Normalize Wan 2.7 Image Pro color palette (3–10 colors, ratios sum to 100%).
     *
     * @param  mixed  $palette
     * @return list<array{hex: string, ratio: string}>
     */
    public static function normalizeWan27ColorPalette(mixed $palette): array
    {
        if (! is_array($palette)) {
            return [];
        }

        $normalized = [];
        foreach ($palette as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $hex = strtoupper(trim((string) ($entry['hex'] ?? '')));
            if (! preg_match('/^#[0-9A-F]{6}$/', $hex)) {
                continue;
            }

            $ratioRaw = trim((string) ($entry['ratio'] ?? ''));
            if ($ratioRaw === '') {
                continue;
            }

            $ratioNum = (float) rtrim($ratioRaw, '%');
            $ratio = number_format($ratioNum, 2, '.', '') . '%';

            $normalized[] = [
                'hex'   => $hex,
                'ratio' => $ratio,
            ];
        }

        $count = count($normalized);
        if ($count < 3 || $count > 10) {
            return [];
        }

        $total = 0.0;
        foreach ($normalized as $entry) {
            $total += (float) rtrim($entry['ratio'], '%');
        }

        if (abs($total - 100.0) > 0.05) {
            return [];
        }

        return $normalized;
    }

    public static function wan27ImageProResolutionFromEntity(EntityEnum $entity): string
    {
        return match ($entity) {
            EntityEnum::WAN_27_IMAGE_PRO_1K => '1K',
            EntityEnum::WAN_27_IMAGE_PRO_4K => '4K',
            default => '2K',
        };
    }

    public static function wan27DefaultN(bool $enableSequential): int
    {
        return $enableSequential ? 12 : 1;
    }

    public static function normalizeWan27AspectRatio(string $aspectRatio): string
    {
        $allowed = ['1:1', '16:9', '4:3', '21:9', '3:4', '9:16', '8:1', '1:8'];

        $aspectRatio = trim($aspectRatio);

        return in_array($aspectRatio, $allowed, true) ? $aspectRatio : '1:1';
    }

    public static function normalizeWan27Seed(mixed $seed): int
    {
        if ($seed === '' || $seed === null) {
            return 0;
        }

        return max(0, min(2_147_483_647, (int) $seed));
    }

    /**
     * Generate image using Kie.ai Wan 2.7 Image Pro (jobs/createTask).
     *
     * @param  array<string,mixed>  $options
     * @throws RuntimeException
     */
    public static function generateWan27ImagePro(string $prompt, string $resolution, array $options = []): string
    {
        $prompt = trim($prompt);
        if ($prompt === '') {
            throw new RuntimeException(__('Prompt is required'));
        }

        if (mb_strlen($prompt) > 5000) {
            throw new RuntimeException(__('Prompt must not exceed 5000 characters'));
        }

        $resolution = strtoupper(trim($resolution));
        if (! in_array($resolution, ['1K', '2K', '4K'], true)) {
            $resolution = '2K';
        }

        $inputUrls = array_values(array_filter(
            array_map('strval', $options['input_urls'] ?? []),
            static fn (string $url) => trim($url) !== ''
        ));
        $hasInputUrls = $inputUrls !== [];

        // 4K is text-to-image only (no input_urls).
        if ($hasInputUrls && $resolution === '4K') {
            $resolution = '2K';
        }

        $enableSequential = filter_var($options['enable_sequential'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $maxN = $enableSequential ? 12 : 4;
        $defaultN = self::wan27DefaultN($enableSequential);
        $n = max(1, min($maxN, (int) ($options['n'] ?? $defaultN)));

        $input = [
            'prompt'            => $prompt,
            'resolution'        => $resolution,
            'n'                 => $n,
            'enable_sequential' => $enableSequential,
            'watermark'         => filter_var($options['watermark'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'seed'              => self::normalizeWan27Seed($options['seed'] ?? 0),
        ];

        if ($hasInputUrls) {
            $input['input_urls'] = array_values(array_slice($inputUrls, 0, 9));
        } else {
            $input['aspect_ratio'] = self::normalizeWan27AspectRatio((string) ($options['aspect_ratio'] ?? '1:1'));
        }

        // thinking_mode: only when enable_sequential=false and input_urls is empty.
        if (! $hasInputUrls && ! $enableSequential) {
            $input['thinking_mode'] = filter_var($options['thinking_mode'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        // color_palette: only when enable_sequential=false (3–10 colors).
        if (! $enableSequential) {
            $colorPalette = self::normalizeWan27ColorPalette($options['color_palette'] ?? []);
            if ($colorPalette !== []) {
                $input['color_palette'] = $colorPalette;
            }
        }

        $payload = [
            'model' => 'wan/2-7-image-pro',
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
            $errorMessage = $responseData['msg'] ?? $responseData['message'] ?? $responseData['error'] ?? __('Kie.ai Wan 2.7 Image Pro API request failed');

            Log::error('Kie.ai Wan 2.7 Image Pro API request failed', [
                'status'   => $statusCode,
                'code'     => $responseCode,
                'endpoint' => self::GENERATE_ENDPOINT,
                'payload'  => $payload,
                'response' => $responseData,
                'error'    => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;

        if (! $taskId) {
            Log::error('Kie.ai Wan 2.7 Image Pro task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $taskId;
    }
}

