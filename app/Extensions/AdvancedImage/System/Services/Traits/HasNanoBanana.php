<?php

namespace App\Extensions\AdvancedImage\System\Services\Traits;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

trait HasNanoBanana
{
    private static string $baseApiUrl = 'https://api.kie.ai/api/v1/jobs';

    private static string $uploadPath = 'uploads/';

    public static function generateImage(
        string $prompt,
        EntityEnum $entity = EntityEnum::NANO_BANANA_EDIT,
        array $images = []
    ): Response {
        $request = self::buildRequest($prompt, $entity, $images);
        $response = self::makeApiRequest($entity, $request);

        return self::handleResponse($response);
    }

    private static function buildRequest(string $prompt, EntityEnum $entity, array $images): array
    {
        // Determine model based on entity
        $model = 'google/nano-banana-edit';
        if ($entity === EntityEnum::NANO_BANANA_PRO_EDIT) {
            $model = 'google/nano-banana-pro';
        }

        $input = [
            'prompt' => trim($prompt),
        ];

        // Add image_urls if provided (required for editing)
        if (!empty($images)) {
            $input['image_urls'] = $images;
        }

        // Add output_format (default to png)
        $input['output_format'] = 'png';

        // Add image_size (default to auto)
        $input['image_size'] = 'auto';

        return [
            'model' => $model,
            'input' => $input,
        ];
    }

    private static function makeApiRequest(EntityEnum $entity, array $request): Response
    {
        $url = self::$baseApiUrl . '/createTask';

        return Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setKieAIKey(),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ])->timeout(300)
            ->post($url, $request);
    }

    private static function handleResponse(Response $response): Response
    {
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
                'response' => $responseData,
                'error' => $errorMessage,
            ]);

            throw new RuntimeException($errorMessage);
        }

        // Check if we have a taskId
        $taskId = $responseData['data']['taskId'] ?? $responseData['taskId'] ?? null;
        if (!$taskId) {
            Log::error('Kie.ai Nano Banana task ID not found', [
                'response' => $responseData,
            ]);
            throw new RuntimeException(__('Failed to get task ID'));
        }

        return $response;
    }

    public static function createImageUrls(array $images): array
    {
        if (empty($images)) {
            return [];
        }

        $baseUrl = url(self::$uploadPath);

        return array_map(
            fn ($image) => $baseUrl . '/' . $image->store('falai', 'public'),
            $images
        );
    }
}
