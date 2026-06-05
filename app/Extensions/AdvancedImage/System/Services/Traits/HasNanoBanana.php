<?php

namespace App\Extensions\AdvancedImage\System\Services\Traits;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Engine\Services\KieAIImageService;
use Illuminate\Http\Client\Response;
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
        if (! KieAIImageService::isNanoBananaKieEditEntity($entity)) {
            throw new RuntimeException(__('Unsupported Nano Banana edit model for Kie: :model', ['model' => $entity->value]));
        }

        $taskId = KieAIImageService::dispatchNanoBananaKieEdit($entity, $prompt, $images, [
            'aspect_ratio'  => 'auto',
            'output_format' => 'png',
        ]);

        return self::wrapKieTaskResponse($taskId);
    }

    /**
     * Build a client Response shape expected by NanoBananaService::responseArray().
     */
    private static function wrapKieTaskResponse(string $taskId): Response
    {
        return new Response(new \GuzzleHttp\Psr7\Response(200, [
            'Content-Type' => 'application/json',
        ], json_encode([
            'code' => 200,
            'data' => ['taskId' => $taskId],
        ], JSON_THROW_ON_ERROR)));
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
