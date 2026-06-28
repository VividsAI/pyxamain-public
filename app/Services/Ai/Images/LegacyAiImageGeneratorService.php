<?php

namespace App\Services\Ai\Images;

use App\Domains\Engine\Services\KieAIImageService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\Midjourney\System\Services\PiAPIService;
use App\Extensions\ZImage\System\Services\ZImageService;
use App\Services\Ai\Images\Contracts\ImageGeneratorInterface;
use BadMethodCallException;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;

/**
 * Mirrors the backend services used by /dashboard/user/openai/generator/ai_image_generator.
 *
 * AI Image Pro must use these same services for those models, regardless of EngineEnum mapping.
 */
class LegacyAiImageGeneratorService implements ImageGeneratorInterface
{
    public function generate(array $options): array
    {
        $modelSlug = (string) ($options['model'] ?? '');
        if ($modelSlug === 'flux1-kontext') {
            $tier = strtolower(trim((string) ($options['tier'] ?? 'pro')));
            $modelSlug = $tier === 'max' ? 'flux1-kontext-max' : 'flux1-kontext-pro';
        }
        $entity = EntityEnum::fromSlug($modelSlug) ?? throw new InvalidArgumentException("Unsupported model: {$modelSlug}");
        $prompt = trim((string) ($options['prompt'] ?? ''));
        if ($prompt === '') {
            throw new InvalidArgumentException(__('Prompt is required'));
        }

        // Midjourney via PiAPI (async)
        if ($entity === EntityEnum::MIDJOURNEY) {
            $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
            $requestId = PiAPIService::generate($prompt, $aspectRatio);

            return [
                'request_id' => $requestId,
                'status'     => 'IN_QUEUE',
                'model'      => $entity->value,
            ];
        }

        // Pyxal via ZImage (async)
        if ($entity === EntityEnum::PYXAL) {
            $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
            $requestId = ZImageService::generate($prompt, $aspectRatio);

            return [
                'request_id' => $requestId,
                'status'     => 'IN_QUEUE',
                'model'      => $entity->value,
            ];
        }

        // Kie-backed models used by legacy generator (all async)
        $requestId = $this->dispatchKieTask($entity, $prompt, $options);

        return [
            'request_id' => $requestId,
            'status'     => 'IN_QUEUE',
            'model'      => $entity->value,
        ];
    }

    public function supportsAsync(): bool
    {
        return true;
    }

    public function checkStatus(string $requestId, EntityEnum $entityEnum): ?array
    {
        // AIImageClient overrides checkStatus for Kie/PiAPI/Pyxal; keep this method for interface completeness.
        throw new BadMethodCallException('Use AIImageClient::checkStatus for legacy generator models.');
    }

    private function dispatchKieTask(EntityEnum $entity, string $prompt, array $options): string
    {
        return match ($entity) {
            EntityEnum::GPT_IMAGE_15_I2I_MEDIUM,
            EntityEnum::GPT_IMAGE_15_I2I_HIGH => $this->generateGptImage15I2I($entity, $prompt, $options),

            EntityEnum::GPT_IMAGE_15_T2I_MEDIUM,
            EntityEnum::GPT_IMAGE_15_T2I_HIGH => $this->generateGptImage15T2I($entity, $prompt, $options),

            EntityEnum::GPT_IMAGE_2_T2I_1K,
            EntityEnum::GPT_IMAGE_2_T2I_2K,
            EntityEnum::GPT_IMAGE_2_T2I_4K => $this->generateGptImage2T2I($entity, $prompt, $options),

            EntityEnum::GPT_IMAGE_2_I2I_1K,
            EntityEnum::GPT_IMAGE_2_I2I_2K,
            EntityEnum::GPT_IMAGE_2_I2I_4K => $this->generateGptImage2I2I($entity, $prompt, $options),

            EntityEnum::SEEDREAM_5_LITE_T2I_BASIC,
            EntityEnum::SEEDREAM_5_LITE_T2I_HIGH => $this->generateSeedream5LiteT2I($entity, $prompt, $options),

            EntityEnum::SEEDREAM_5_LITE_I2I_BASIC,
            EntityEnum::SEEDREAM_5_LITE_I2I_HIGH => $this->generateSeedream5LiteI2I($entity, $prompt, $options),

            EntityEnum::FLUX1_KONTEXT_PRO,
            EntityEnum::FLUX1_KONTEXT_MAX => $this->generateFluxKontext($entity, $prompt, $options),

            EntityEnum::WAN_27_IMAGE_PRO_1K,
            EntityEnum::WAN_27_IMAGE_PRO_2K,
            EntityEnum::WAN_27_IMAGE_PRO_4K => $this->generateWan27ImagePro($entity, $prompt, $options),

            EntityEnum::IDEOGRAM_V3_T2I_TURBO,
            EntityEnum::IDEOGRAM_V3_T2I_BALANCED,
            EntityEnum::IDEOGRAM_V3_T2I_QUALITY => $this->generateIdeogramV3($entity, $prompt, $options),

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
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_4 => $this->generateIdeogramCharacter($entity, $prompt, $options),

            EntityEnum::IMAGEN_4 => KieAIImageService::generateImagen4($prompt, [
                'aspect_ratio'    => $options['aspect_ratio'] ?? null,
                'seed'            => $options['seed'] ?? null,
                'negative_prompt' => $options['negative_prompt'] ?? null,
            ]),

            EntityEnum::IMAGEN_4_FAST_1,
            EntityEnum::IMAGEN_4_FAST_2,
            EntityEnum::IMAGEN_4_FAST_3,
            EntityEnum::IMAGEN_4_FAST_4 => $this->generateImagen4Fast($entity, $prompt, $options),

            EntityEnum::MJ_API_FAST => KieAIImageService::generateMjApiFast($prompt, [
                'aspect_ratio'        => $options['aspect_ratio'] ?? null,
                'version'             => $options['version'] ?? null,
                'stylization'         => $options['stylization'] ?? null,
                'weirdness'           => $options['weirdness'] ?? null,
                'variety'             => $options['variety'] ?? null,
                'watermark'           => $options['watermark'] ?? null,
                'enable_translation'  => isset($options['enable_translation'])
                    ? (bool) ((string) $options['enable_translation'] === '1' || $options['enable_translation'] === true)
                    : null,
            ]),

            EntityEnum::NANO_BANANA => KieAIImageService::generateNanoBanana($prompt, $this->nanoBananaParams($options)),
            EntityEnum::NANO_BANANA_EDIT => KieAIImageService::generateNanoBananaEdit($prompt, $this->nanoBananaEditParams($options)),

            EntityEnum::NANO_BANANA_PRO_EDIT => KieAIImageService::generateNanoBananaPro($prompt, array_merge(
                $this->nanoBananaProParams($options),
                ['resolution' => strtoupper((string) ($options['resolution'] ?? '1K'))]
            )),

            EntityEnum::NANO_BANANA_2_EDIT => KieAIImageService::generateNanoBanana2($prompt, array_merge(
                $this->nanoBanana2Params($options),
                ['resolution' => strtoupper((string) ($options['resolution'] ?? '1K'))]
            )),

            EntityEnum::NANO_BANANA_PRO_1K,
            EntityEnum::NANO_BANANA_PRO_2K,
            EntityEnum::NANO_BANANA_PRO_4K => KieAIImageService::generateNanoBananaPro($prompt, array_merge(
                $this->nanoBananaProParams($options),
                ['resolution' => strtoupper(explode('/', $entity->value)[1] ?? '1K')]
            )),

            EntityEnum::NANO_BANANA_2_1K,
            EntityEnum::NANO_BANANA_2_2K,
            EntityEnum::NANO_BANANA_2_4K => KieAIImageService::generateNanoBanana2($prompt, array_merge(
                $this->nanoBanana2Params($options),
                ['resolution' => strtoupper(explode('/', $entity->value)[1] ?? '1K')]
            )),

            default => throw new RuntimeException("Unsupported legacy generator backend model: {$entity->value}"),
        };
    }

    private function nanoBananaParams(array $options): array
    {
        $imageSize = $options['image_size'] ?? ($options['aspect_ratio'] ?? null);

        return [
            'image_size'      => $imageSize,
            'output_format'   => $options['output_format'] ?? null,
            'image_input'     => $this->normalizeImageInputs($options['image_reference'] ?? null),
        ];
    }

    private function nanoBananaEditParams(array $options): array
    {
        $imageSize = $options['image_size'] ?? ($options['aspect_ratio'] ?? null);
        $imageUrls = array_merge(
            $this->normalizeImageInputs($options['image_reference'] ?? null),
            $this->normalizeImageInputs($options['style_reference'] ?? null),
        );

        return [
            'image_urls'    => $imageUrls,
            'image_size'    => $imageSize,
            'output_format' => $options['output_format'] ?? null,
        ];
    }

    private function nanoBananaProParams(array $options): array
    {
        return [
            'aspect_ratio'    => $options['aspect_ratio'] ?? null,
            'output_format'   => $options['output_format'] ?? null,
            'seed'            => $options['seed'] ?? null,
            'negative_prompt' => $options['negative_prompt'] ?? null,
            'image_input'     => $this->normalizeImageInputs($options['image_reference'] ?? null),
        ];
    }

    private function nanoBanana2Params(array $options): array
    {
        return [
            'aspect_ratio'    => $options['aspect_ratio'] ?? null,
            'output_format'   => $options['output_format'] ?? null,
            'google_search'   => $options['google_search'] ?? null,
            'seed'            => $options['seed'] ?? null,
            'negative_prompt' => $options['negative_prompt'] ?? null,
            'image_input'     => $this->normalizeImageInputs($options['image_reference'] ?? null),
        ];
    }

    private function generateGptImage15I2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $quality = $entity === EntityEnum::GPT_IMAGE_15_I2I_HIGH ? 'high' : 'medium';
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
        $images = $this->normalizeImageInputs($options['image_reference'] ?? null);
        if ($images === []) {
            throw new RuntimeException(__('At least one input image is required for GPT Image image-to-image'));
        }

        return KieAIImageService::generateGptImage15I2I($prompt, $quality, $aspectRatio, $images);
    }

    private function generateGptImage15T2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $quality = $entity === EntityEnum::GPT_IMAGE_15_T2I_HIGH ? 'high' : 'medium';
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');

        return KieAIImageService::generateGptImage15T2I($prompt, $quality, $aspectRatio);
    }

    private function generateGptImage2T2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
        $resolution = KieAIImageService::normalizeGptImage2ResolutionForAspectRatio(
            $this->resolveGptImage2Resolution($entity),
            $aspectRatio
        );

        return KieAIImageService::generateGptImage2T2I($prompt, $resolution, $aspectRatio);
    }

    private function generateSeedream5LiteT2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $quality = $entity === EntityEnum::SEEDREAM_5_LITE_T2I_HIGH ? 'high' : 'basic';
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');

        return KieAIImageService::generateSeedream5LiteT2I($prompt, $quality, $aspectRatio);
    }

    private function generateSeedream5LiteI2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $quality = $entity === EntityEnum::SEEDREAM_5_LITE_I2I_HIGH ? 'high' : 'basic';
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
        $images = $this->normalizeImageInputs($options['image_reference'] ?? null);
        if ($images === []) {
            throw new RuntimeException(__('At least one input image is required for Seedream 5 Lite image-to-image'));
        }

        return KieAIImageService::generateSeedream5LiteI2I($prompt, $quality, $images, $aspectRatio);
    }

    private function generateFluxKontext(EntityEnum $entity, string $prompt, array $options): string
    {
        $tier = $entity === EntityEnum::FLUX1_KONTEXT_MAX ? 'max' : 'pro';
        $images = $this->normalizeImageInputs($options['image_reference'] ?? null);
        $inputImage = $images[0] ?? null;

        return KieAIImageService::generateFluxKontext($prompt, $tier, [
            'input_image'        => $inputImage,
            'aspect_ratio'       => $options['aspect_ratio'] ?? null,
            'enable_translation' => $options['enable_translation'] ?? true,
            'output_format'      => $options['output_format'] ?? 'jpeg',
            'prompt_upsampling'  => $options['prompt_upsampling'] ?? false,
            'safety_tolerance'   => $options['safety_tolerance'] ?? 2,
        ]);
    }

    private function generateWan27ImagePro(EntityEnum $entity, string $prompt, array $options): string
    {
        $resolution = KieAIImageService::wan27ImageProResolutionFromEntity($entity);
        $images = $this->normalizeImageInputs($options['image_reference'] ?? null);

        $enableSequential = filter_var($options['enable_sequential'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return KieAIImageService::generateWan27ImagePro($prompt, $resolution, [
            'input_urls'        => $images,
            'aspect_ratio'      => $options['aspect_ratio'] ?? '1:1',
            'n'                 => $options['n'] ?? KieAIImageService::wan27DefaultN($enableSequential),
            'enable_sequential' => $enableSequential,
            'thinking_mode'     => $options['thinking_mode'] ?? false,
            'watermark'         => $options['watermark'] ?? false,
            'seed'              => $options['seed'] ?? 0,
            'color_palette'     => $options['color_palette'] ?? [],
        ]);
    }

    private function generateGptImage2I2I(EntityEnum $entity, string $prompt, array $options): string
    {
        $aspectRatio = (string) ($options['aspect_ratio'] ?? '1:1');
        $resolution = KieAIImageService::normalizeGptImage2ResolutionForAspectRatio(
            $this->resolveGptImage2Resolution($entity),
            $aspectRatio
        );
        $images = $this->normalizeImageInputs($options['image_reference'] ?? null);
        if ($images === []) {
            throw new RuntimeException(__('At least one input image is required for GPT Image 2 image-to-image'));
        }

        return KieAIImageService::generateGptImage2I2I($prompt, $resolution, $aspectRatio, $images);
    }

    private function resolveGptImage2Resolution(EntityEnum $entity): string
    {
        return match ($entity) {
            EntityEnum::GPT_IMAGE_2_T2I_2K, EntityEnum::GPT_IMAGE_2_I2I_2K => '2K',
            EntityEnum::GPT_IMAGE_2_T2I_4K, EntityEnum::GPT_IMAGE_2_I2I_4K => '4K',
            default => '1K',
        };
    }

    private function generateIdeogramV3(EntityEnum $entity, string $prompt, array $options): string
    {
        $renderingSpeed = match ($entity) {
            EntityEnum::IDEOGRAM_V3_T2I_TURBO => 'TURBO',
            EntityEnum::IDEOGRAM_V3_T2I_QUALITY => 'QUALITY',
            default => 'BALANCED',
        };

        return KieAIImageService::generateIdeogramV3T2I($prompt, $renderingSpeed, [
            'image_size'      => $options['image_size'] ?? 'square',
            'style'           => $options['style'] ?? 'AUTO',
            'expand_prompt'   => isset($options['expand_prompt'])
                ? filter_var($options['expand_prompt'], FILTER_VALIDATE_BOOLEAN)
                : true,
            'seed'            => $options['seed'] ?? null,
            'negative_prompt' => $options['negative_prompt'] ?? null,
        ]);
    }

    private function generateIdeogramCharacter(EntityEnum $entity, string $prompt, array $options): string
    {
        $parts = explode('/', $entity->value);
        $speed = strtoupper($parts[2] ?? 'BALANCED');
        $num = (int) ($parts[3] ?? 1);
        if (! in_array($num, [1, 2, 3, 4], true)) {
            $num = 1;
        }

        $refs = $this->normalizeImageInputs($options['image_reference'] ?? null);
        if ($refs === []) {
            throw new RuntimeException(__('At least one reference image is required for Ideogram Character'));
        }

        return KieAIImageService::generateIdeogramCharacter($prompt, $refs, $speed, $num, [
            'image_size'      => $options['image_size'] ?? 'square',
            'style'           => $options['style'] ?? 'AUTO',
            'expand_prompt'   => isset($options['expand_prompt'])
                ? filter_var($options['expand_prompt'], FILTER_VALIDATE_BOOLEAN)
                : true,
            'seed'            => $options['seed'] ?? null,
            'negative_prompt' => $options['negative_prompt'] ?? null,
        ]);
    }

    private function generateImagen4Fast(EntityEnum $entity, string $prompt, array $options): string
    {
        $num = (int) (explode('/', $entity->value)[2] ?? 1);
        if (! in_array($num, [1, 2, 3, 4], true)) {
            $num = 1;
        }

        return KieAIImageService::generateImagen4Fast($prompt, [
            'aspect_ratio'    => $options['aspect_ratio'] ?? null,
            'num_images'      => (string) $num,
            'seed'            => $options['seed'] ?? null,
            'negative_prompt' => $options['negative_prompt'] ?? null,
        ]);
    }

    /**
     * Normalize uploaded files / local paths into absolute URLs for Kie APIs.
     *
     * @return string[]
     */
    private function normalizeImageInputs(string|array|UploadedFile|null $input): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        $items = is_array($input) ? $input : [$input];
        $out = [];

        foreach ($items as $item) {
            if ($item instanceof UploadedFile) {
                continue;
            }
            if (! is_string($item) || trim($item) === '') {
                continue;
            }

            $out[] = filter_var($item, FILTER_VALIDATE_URL) ? $item : url($item);
        }

        return array_values(array_unique($out));
    }
}

