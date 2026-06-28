<?php

namespace App\Services\Ai;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Engine\Services\KieAIImageService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\Midjourney\System\Services\PiAPIService;
use App\Extensions\ZImage\System\Services\ZImageService;
use App\Services\Ai\Images\Contracts\ImageGeneratorInterface;
use App\Services\Ai\Images\FalAIImageService;
use App\Services\Ai\Images\OpenAIImageService;
use App\Services\Ai\Images\StableDiffusionImageService;
use BadMethodCallException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class AIImageClient
{
    /**
     * Generate images via the correct AI backend.
     *
     * @param  array  $options  Generation options
     *
     * @return array Raw image binary data or async response
     *
     * @throws Throwable
     */
    public static function generate(array $options): array
    {
        try {
            $options = self::appendStyleToPrompt($options);

            return static::resolveService($options['model'] ?? '')->generate($options);
        } catch (Throwable $e) {
            Log::error('AI image generation failed in AIImageClient', [
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
                'options' => $options,
            ]);

            throw $e;
        }
    }

    /**
     * Check generation status for async services
     */
    public static function checkStatus(string $requestId, string $entity): ?array
    {
        // Flux Kontext has its own Kie endpoint — must not use jobs/recordInfo or Fal.ai.
        if (self::isFluxKontextSlug($entity)) {
            return self::normalizeFluxKontextPollResult(
                KieAIImageService::checkFluxKontext($requestId)
            );
        }

        $entityEnum = EntityEnum::fromSlug($entity);

        if (in_array($entityEnum, [EntityEnum::FLUX1_KONTEXT_PRO, EntityEnum::FLUX1_KONTEXT_MAX], true)) {
            return self::normalizeFluxKontextPollResult(
                KieAIImageService::checkFluxKontext($requestId)
            );
        }

        // Legacy generator models use different backends than their EngineEnum might suggest.
        // Mirror /dashboard/user/openai/generator/ai_image_generator backends here.
        if (static::isLegacyKieModel($entityEnum)) {
            $result = KieAIImageService::check($requestId);
            if (! $result) {
                return null;
            }

            // Normalize to AIImagePro poller's expected shape.
            if (($result['state'] ?? null) === 'failed') {
                return [
                    'status' => 'FAILED',
                    'error'  => $result['errorMsg'] ?? null,
                ];
            }

            return $result;
        }

        if ($entityEnum === EntityEnum::MIDJOURNEY) {
            $result = PiAPIService::check($requestId);

            if (is_array($result) && isset($result['error'])) {
                return [
                    'status' => 'FAILED',
                    'error'  => $result['message'] ?? $result['error'] ?? __('Midjourney generation failed.'),
                ];
            }

            if (is_array($result) && isset($result['status'])) {
                $status = $result['status'];
                if ($status === 'failed' || $status === 400 || $status === 404) {
                    return [
                        'status' => 'FAILED',
                        'error'  => $result['message'] ?? $result['error'] ?? __('Midjourney generation failed.'),
                    ];
                }
            }

            if (! is_array($result) || $result === []) {
                return null;
            }

            if (! array_is_list($result)) {
                return null;
            }

            $urls = array_values(array_filter($result, static fn ($url) => is_string($url) && trim($url) !== ''));

            if ($urls === []) {
                return null;
            }

            return [
                'images' => array_map(static fn (string $url) => ['url' => $url], $urls),
            ];
        }

        if ($entityEnum === EntityEnum::PYXAL) {
            // ZImageService uses Kie underneath; check via Kie status endpoint.
            return KieAIImageService::check($requestId);
        }

        $service = static::resolveServiceByEngine($entityEnum->engine());

        if (! $service->supportsAsync()) {
            throw new BadMethodCallException("Entity {$entity} does not support async generation");
        }

        return $service->checkStatus($requestId, $entityEnum);
    }

    protected static function resolveService(string $modelSlug): ImageGeneratorInterface
    {
        if (self::isFluxKontextSlug($modelSlug)) {
            return app(\App\Services\Ai\Images\LegacyAiImageGeneratorService::class);
        }

        $entity = EntityEnum::fromSlug($modelSlug) ?? EntityEnum::DALL_E_2;

        // Legacy generator Kie-backed models (and PiAPI/ZImage) should NOT be routed by EngineEnum.
        if (static::isLegacyKieModel($entity) || $entity === EntityEnum::MIDJOURNEY || $entity === EntityEnum::PYXAL) {
            return app(\App\Services\Ai\Images\LegacyAiImageGeneratorService::class);
        }

        return static::resolveServiceByEngine($entity->engine());
    }

    public static function isFluxKontextSlug(string $modelSlug): bool
    {
        $modelSlug = trim($modelSlug);

        return $modelSlug === 'flux1-kontext'
            || str_starts_with($modelSlug, 'flux1-kontext-');
    }

    /**
     * @param  array<string,mixed>|null  $result
     * @return array<string,mixed>|null
     */
    private static function normalizeFluxKontextPollResult(?array $result): ?array
    {
        if ($result === null) {
            return null;
        }

        if (($result['state'] ?? null) === 'failed') {
            return [
                'status' => 'FAILED',
                'error'  => $result['errorMsg'] ?? null,
            ];
        }

        return $result;
    }

    protected static function resolveServiceByEngine(EngineEnum $engine): ImageGeneratorInterface
    {
        return match ($engine) {
            EngineEnum::OPEN_AI          => app(OpenAIImageService::class),
            EngineEnum::STABLE_DIFFUSION => app(StableDiffusionImageService::class),
            EngineEnum::FAL_AI           => app(FalAIImageService::class),
            default                      => throw new InvalidArgumentException("Unsupported engine: {$engine->value}"),
        };
    }

    public static function usesLegacyKieBackend(EntityEnum $entityEnum): bool
    {
        return self::isLegacyKieModel($entityEnum)
            || in_array($entityEnum, [EntityEnum::FLUX1_KONTEXT_PRO, EntityEnum::FLUX1_KONTEXT_MAX], true);
    }

    private static function isLegacyKieModel(EntityEnum $entityEnum): bool
    {
        return in_array($entityEnum, [
            EntityEnum::GPT_IMAGE_15_I2I_MEDIUM,
            EntityEnum::GPT_IMAGE_15_I2I_HIGH,
            EntityEnum::GPT_IMAGE_15_T2I_MEDIUM,
            EntityEnum::GPT_IMAGE_15_T2I_HIGH,
            EntityEnum::GPT_IMAGE_2_T2I_1K,
            EntityEnum::GPT_IMAGE_2_T2I_2K,
            EntityEnum::GPT_IMAGE_2_T2I_4K,
            EntityEnum::GPT_IMAGE_2_I2I_1K,
            EntityEnum::GPT_IMAGE_2_I2I_2K,
            EntityEnum::GPT_IMAGE_2_I2I_4K,
            EntityEnum::SEEDREAM_5_LITE_T2I_BASIC,
            EntityEnum::SEEDREAM_5_LITE_T2I_HIGH,
            EntityEnum::SEEDREAM_5_LITE_I2I_BASIC,
            EntityEnum::SEEDREAM_5_LITE_I2I_HIGH,
            EntityEnum::IDEOGRAM_V3_T2I_TURBO,
            EntityEnum::IDEOGRAM_V3_T2I_BALANCED,
            EntityEnum::IDEOGRAM_V3_T2I_QUALITY,
            EntityEnum::IDEOGRAM_CHARACTER_TURBO_1,
            EntityEnum::IDEOGRAM_CHARACTER_TURBO_2,
            EntityEnum::IDEOGRAM_CHARACTER_TURBO_3,
            EntityEnum::IDEOGRAM_CHARACTER_TURBO_4,
            EntityEnum::IDEOGRAM_CHARACTER_BALANCED_1,
            EntityEnum::IDEOGRAM_CHARACTER_BALANCED_2,
            EntityEnum::IDEOGRAM_CHARACTER_BALANCED_3,
            EntityEnum::IDEOGRAM_CHARACTER_BALANCED_4,
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_1,
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_2,
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_3,
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_4,
            EntityEnum::IMAGEN_4,
            EntityEnum::IMAGEN_4_FAST_1,
            EntityEnum::IMAGEN_4_FAST_2,
            EntityEnum::IMAGEN_4_FAST_3,
            EntityEnum::IMAGEN_4_FAST_4,
            EntityEnum::MJ_API_FAST,
            EntityEnum::NANO_BANANA,
            EntityEnum::NANO_BANANA_EDIT,
            EntityEnum::NANO_BANANA_PRO_EDIT,
            EntityEnum::NANO_BANANA_2_EDIT,
            EntityEnum::NANO_BANANA_PRO_1K,
            EntityEnum::NANO_BANANA_PRO_2K,
            EntityEnum::NANO_BANANA_PRO_4K,
            EntityEnum::NANO_BANANA_2_1K,
            EntityEnum::NANO_BANANA_2_2K,
            EntityEnum::NANO_BANANA_2_4K,
            EntityEnum::WAN_27_IMAGE_PRO_1K,
            EntityEnum::WAN_27_IMAGE_PRO_2K,
            EntityEnum::WAN_27_IMAGE_PRO_4K,
        ], true);
    }

    protected static function appendStyleToPrompt(array $options): array
    {
        if (! empty($options['style'])) {
            $options['prompt'] .= '. In ' . $options['style'] . ' style';
        }

        return $options;
    }
}
