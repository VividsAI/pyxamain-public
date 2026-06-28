<?php

namespace App\Extensions\AIImagePro\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Enums\AiImageStatusEnum;
use App\Extensions\AIImagePro\System\Jobs\GenerateAIImageJob;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\MarketplaceHelper;
use App\Models\Setting;
use App\Models\Usage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AIImageProService
{
    /**
     * Entity enums that have distinct credit configs in the legacy image generator.
     * We reuse the same set so AI Image Pro can display consistent cost/unlimited badges.
     *
     * @return EntityEnum[]
     */
    public static function imageGeneratorEntityEnumsForCredits(): array
    {
        return [
            EntityEnum::MIDJOURNEY,
            EntityEnum::FLUX_SCHNELL,
            EntityEnum::NANO_BANANA,
            EntityEnum::NANO_BANANA_PRO_1K,
            EntityEnum::NANO_BANANA_PRO_2K,
            EntityEnum::NANO_BANANA_PRO_4K,
            EntityEnum::NANO_BANANA_2_1K,
            EntityEnum::NANO_BANANA_2_2K,
            EntityEnum::NANO_BANANA_2_4K,
            EntityEnum::PYXAL,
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
            EntityEnum::FLUX1_KONTEXT_PRO,
            EntityEnum::FLUX1_KONTEXT_MAX,
            EntityEnum::WAN_27_IMAGE_PRO_1K,
            EntityEnum::WAN_27_IMAGE_PRO_2K,
            EntityEnum::WAN_27_IMAGE_PRO_4K,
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
        ];
    }

    /**
     * Build credit/unlimited maps keyed by model slug.
     *
     * @return array{imageModelCreditsMap: array<string,int>, imageModelUnlimitedMap: array<string,bool>}
     */
    public static function getImageCreditMapsForUser(?\App\Models\User $user): array
    {
        if (! $user) {
            return [
                'imageModelCreditsMap'   => [],
                'imageModelUnlimitedMap' => [],
            ];
        }

        $creditsMap = [];
        $unlimitedMap = [];

        foreach (self::imageGeneratorEntityEnumsForCredits() as $entityEnum) {
            try {
                $driver = Entity::driver($entityEnum)->forUser($user);
                $credit = $driver->getCredit();
                // IMPORTANT: Use legacy credit keys (EntityEnum values) as map keys.
                // `slug()` may normalize characters (e.g. dots), which breaks frontend lookups.
                $key = $entityEnum->value;
                $creditsMap[$key] = (int) ($credit['credit'] ?? 0);
                $unlimitedMap[$key] = (bool) ($credit['isUnlimited'] ?? false);
            } catch (Throwable) {
                continue;
            }
        }

        // Backward-compatible aliases (kept in sync with legacy generator frontend keys).
        $aliases = [
            'gpt-image-1__5/medium' => 'gpt-image-1.5/medium',
            'gpt-image-1__5/high' => 'gpt-image-1.5/high',
            'gpt-image-1__5-text-to-image/medium' => 'gpt-image-1.5-text-to-image/medium',
            'gpt-image-1__5-text-to-image/high' => 'gpt-image-1.5-text-to-image/high',
        ];
        foreach ($aliases as $alias => $sourceKey) {
            if (isset($creditsMap[$sourceKey])) {
                $creditsMap[$alias] = $creditsMap[$sourceKey];
                $unlimitedMap[$alias] = $unlimitedMap[$sourceKey];
            }
        }

        // Grouped keys used by AI Image Pro UI (default to medium for display).
        if (isset($creditsMap['gpt-image-1.5/medium'])) {
            $creditsMap['gpt-image'] = $creditsMap['gpt-image-1.5/medium'];
            $unlimitedMap['gpt-image'] = $unlimitedMap['gpt-image-1.5/medium'] ?? false;
        }
        if (isset($creditsMap['gpt-image-1.5-text-to-image/medium'])) {
            $creditsMap['gpt-image-t2i'] = $creditsMap['gpt-image-1.5-text-to-image/medium'];
            $unlimitedMap['gpt-image-t2i'] = $unlimitedMap['gpt-image-1.5-text-to-image/medium'] ?? false;
        }
        if (isset($creditsMap['gpt-image-2-text-to-image-1k'])) {
            $creditsMap['gpt-image-2-text-to-image'] = $creditsMap['gpt-image-2-text-to-image-1k'];
            $unlimitedMap['gpt-image-2-text-to-image'] = $unlimitedMap['gpt-image-2-text-to-image-1k'] ?? false;
        }
        if (isset($creditsMap['gpt-image-2-image-to-image-1k'])) {
            $creditsMap['gpt-image-2-image-to-image'] = $creditsMap['gpt-image-2-image-to-image-1k'];
            $unlimitedMap['gpt-image-2-image-to-image'] = $unlimitedMap['gpt-image-2-image-to-image-1k'] ?? false;
        }
        if (isset($creditsMap['seedream/5-lite-text-to-image-basic'])) {
            $creditsMap['seedream/5-lite-text-to-image'] = $creditsMap['seedream/5-lite-text-to-image-basic'];
            $unlimitedMap['seedream/5-lite-text-to-image'] = $unlimitedMap['seedream/5-lite-text-to-image-basic'] ?? false;
        }
        if (isset($creditsMap['seedream/5-lite-image-to-image-basic'])) {
            $creditsMap['seedream/5-lite-image-to-image'] = $creditsMap['seedream/5-lite-image-to-image-basic'];
            $unlimitedMap['seedream/5-lite-image-to-image'] = $unlimitedMap['seedream/5-lite-image-to-image-basic'] ?? false;
        }
        if (isset($creditsMap['flux1-kontext-pro'])) {
            $creditsMap['flux1-kontext'] = $creditsMap['flux1-kontext-pro'];
            $unlimitedMap['flux1-kontext'] = $unlimitedMap['flux1-kontext-pro'] ?? false;
        }
        if (isset($creditsMap['wan/2-7-image-pro-2k'])) {
            $creditsMap['wan/2-7-image-pro'] = $creditsMap['wan/2-7-image-pro-2k'];
            $unlimitedMap['wan/2-7-image-pro'] = $unlimitedMap['wan/2-7-image-pro-2k'] ?? false;
        }

        if (isset($creditsMap['ideogram/v3-text-to-image/BALANCED'])) {
            $creditsMap['ideogram-v3'] = $creditsMap['ideogram/v3-text-to-image/BALANCED'];
            $unlimitedMap['ideogram-v3'] = $unlimitedMap['ideogram/v3-text-to-image/BALANCED'] ?? false;
        }
        if (isset($creditsMap['ideogram/character/balanced/1'])) {
            $creditsMap['ideogram-character'] = $creditsMap['ideogram/character/balanced/1'];
            $unlimitedMap['ideogram-character'] = $unlimitedMap['ideogram/character/balanced/1'] ?? false;
        }

        if (isset($creditsMap['google/imagen4-fast/1'])) {
            $creditsMap['imagen-4-fast'] = $creditsMap['google/imagen4-fast/1'];
            $unlimitedMap['imagen-4-fast'] = $unlimitedMap['google/imagen4-fast/1'] ?? false;
        }

        return [
            'imageModelCreditsMap'   => $creditsMap,
            'imageModelUnlimitedMap' => $unlimitedMap,
        ];
    }

    /**
     * Default entity credit key for grouped UI model tabs (dropdown cost labels).
     */
    public static function resolveDefaultCreditKeyForUiModel(string $modelSlug): string
    {
        return match ($modelSlug) {
            'nano-banana-pro'     => EntityEnum::NANO_BANANA_PRO_1K->value,
            'nano-banana-2'       => EntityEnum::NANO_BANANA_2_1K->value,
            'gpt-image'                  => EntityEnum::GPT_IMAGE_15_I2I_MEDIUM->value,
            'gpt-image-t2i'              => EntityEnum::GPT_IMAGE_15_T2I_MEDIUM->value,
            'gpt-image-2-text-to-image'  => EntityEnum::GPT_IMAGE_2_T2I_1K->value,
            'gpt-image-2-image-to-image' => EntityEnum::GPT_IMAGE_2_I2I_1K->value,
            'seedream/5-lite-text-to-image' => EntityEnum::SEEDREAM_5_LITE_T2I_BASIC->value,
            'seedream/5-lite-image-to-image' => EntityEnum::SEEDREAM_5_LITE_I2I_BASIC->value,
            'flux1-kontext'              => EntityEnum::FLUX1_KONTEXT_PRO->value,
            'wan/2-7-image-pro'          => EntityEnum::WAN_27_IMAGE_PRO_2K->value,
            'ideogram-v3'                => EntityEnum::IDEOGRAM_V3_T2I_BALANCED->value,
            'ideogram-character'  => EntityEnum::IDEOGRAM_CHARACTER_BALANCED_1->value,
            'imagen-4-fast'       => EntityEnum::IMAGEN_4_FAST_1->value,
            default               => $modelSlug,
        };
    }

    /**
     * @return array{cost: int, is_unlimited: bool}
     */
    public static function resolveDisplayCreditForUiModel(
        string $modelSlug,
        array $imageModelCreditsMap = [],
        array $imageModelUnlimitedMap = []
    ): array {
        $creditKey = self::resolveDefaultCreditKeyForUiModel($modelSlug);

        $isUnlimited = (bool) (
            $imageModelUnlimitedMap[$creditKey]
            ?? $imageModelUnlimitedMap[$modelSlug]
            ?? false
        );

        $cost = (int) (
            $imageModelCreditsMap[$creditKey]
            ?? $imageModelCreditsMap[$modelSlug]
            ?? 0
        );

        return [
            'cost'          => $cost,
            'is_unlimited'  => $isUnlimited,
        ];
    }

    /**
     * Get all available AI image models with their configuration.
     */
    public static function getAllAvailableModels(): array
    {
        // IMPORTANT: AI Image Pro must mirror the legacy /dashboard/user/openai/generator/ai_image_generator
        // model set. We intentionally do NOT include AI Image Pro's previous/extra models here.

        $models = [];

        $hasPiApi = trim((string) ApiHelper::setPiAPIKey()) !== '' && trim((string) ApiHelper::setPiAPIKey()) !== 'empty';
        $hasFal = trim((string) ApiHelper::setFalAIKey()) !== '' && trim((string) ApiHelper::setFalAIKey()) !== 'empty';
        $hasKie = trim((string) ApiHelper::setKieAIKey()) !== '' && trim((string) ApiHelper::setKieAIKey()) !== 'empty';

        // Model keys should be the legacy generator credit keys (EntityEnum values).
        // That keeps frontend keys, credit maps, and backend resolution aligned.
        $allowed = self::imageGeneratorEntityEnumsForCredits();

        // Grouped "tab" entries (mirror ai_image_generator behavior).
        // These entries are selectable in AI Image Pro and map to concrete resolution models at submit time.
        $models['nano-banana-pro'] = [
            'slug'   => 'nano-banana-pro',
            'label'  => __('Nano Banana Pro'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::referenceImageInput(true),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => 'auto', 'label' => __('Auto')],
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '4:5', 'label' => '4:5'],
                    ['value' => '5:4', 'label' => '5:4'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                ], 'auto'),
                self::selectInput('resolution', __('Resolution'), [
                    ['value' => '1K', 'label' => '1K'],
                    ['value' => '2K', 'label' => '2K'],
                    ['value' => '4K', 'label' => '4K'],
                ], '1K'),
                self::selectInput('output_format', __('Output Format'), [
                    ['value' => 'png', 'label' => 'PNG'],
                    ['value' => 'jpg', 'label' => 'JPG'],
                ], 'png', false),
                self::negativePromptInput(),
                self::seedInput(),
            ],
        ];

        $models['nano-banana-2'] = [
            'slug'   => 'nano-banana-2',
            'label'  => __('Nano Banana 2'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::referenceImageInput(true),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => 'auto', 'label' => __('Auto')],
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '1:4', 'label' => '1:4'],
                    ['value' => '1:8', 'label' => '1:8'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '4:1', 'label' => '4:1'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '4:5', 'label' => '4:5'],
                    ['value' => '5:4', 'label' => '5:4'],
                    ['value' => '8:1', 'label' => '8:1'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                ], 'auto'),
                self::selectInput('resolution', __('Resolution'), [
                    ['value' => '1K', 'label' => '1K'],
                    ['value' => '2K', 'label' => '2K'],
                    ['value' => '4K', 'label' => '4K'],
                ], '1K'),
                self::selectInput('output_format', __('Output Format'), [
                    ['value' => 'png', 'label' => 'PNG'],
                    ['value' => 'jpg', 'label' => 'JPG'],
                ], 'png', false),
                self::selectInput('google_search', __('Use Google Search grounding'), [
                    ['value' => '0', 'label' => __('Disabled')],
                    ['value' => '1', 'label' => __('Enabled')],
                ], '0', false),
                self::negativePromptInput(),
                self::seedInput(),
            ],
        ];

        // GPT Image (quality-grouped) - mirrors legacy tabs "GPT Image" and "GPT Image (T2I)"
        $models['gpt-image'] = [
            'slug'   => 'gpt-image',
            'label'  => __('GPT Image (Image to Image)'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::referenceImageInput(true, true), // required upload (I2I)
                self::selectInput('quality', __('Quality'), [
                    ['value' => 'medium', 'label' => __('Medium')],
                    ['value' => 'high', 'label' => __('High')],
                ], 'medium'),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => __('1:1 (Square)')],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '2:3', 'label' => '2:3'],
                ], '1:1'),
            ],
        ];

        $models['gpt-image-t2i'] = [
            'slug'   => 'gpt-image-t2i',
            'label'  => __('GPT Image (Text to Image)'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::selectInput('quality', __('Quality'), [
                    ['value' => 'medium', 'label' => __('Medium')],
                    ['value' => 'high', 'label' => __('High')],
                ], 'medium'),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => __('1:1 (Square)')],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '2:3', 'label' => '2:3'],
                ], '1:1'),
            ],
        ];

        $models['gpt-image-2-text-to-image'] = [
            'slug'   => 'gpt-image-2-text-to-image',
            'label'  => __('GPT Image 2 (Text to Image)'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '5:4', 'label' => '5:4'],
                    ['value' => '4:5', 'label' => '4:5'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '2:1', 'label' => '2:1'],
                    ['value' => '1:2', 'label' => '1:2'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                    ['value' => '9:21', 'label' => '9:21'],
                ], '1:1'),
                self::selectInput('resolution', __('Resolution'), [
                    ['value' => '1K', 'label' => '1K'],
                    ['value' => '2K', 'label' => '2K'],
                    ['value' => '4K', 'label' => '4K'],
                ], '1K'),
            ],
        ];

        $models['gpt-image-2-image-to-image'] = [
            'slug'   => 'gpt-image-2-image-to-image',
            'label'  => __('GPT Image 2 (Image to Image)'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::referenceImageInput(true, true),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '5:4', 'label' => '5:4'],
                    ['value' => '4:5', 'label' => '4:5'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '2:1', 'label' => '2:1'],
                    ['value' => '1:2', 'label' => '1:2'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                    ['value' => '9:21', 'label' => '9:21'],
                ], '1:1'),
                self::selectInput('resolution', __('Resolution'), [
                    ['value' => '1K', 'label' => '1K'],
                    ['value' => '2K', 'label' => '2K'],
                    ['value' => '4K', 'label' => '4K'],
                ], '1K'),
            ],
        ];

        $models['seedream/5-lite-text-to-image'] = [
            'slug'   => 'seedream/5-lite-text-to-image',
            'label'  => __('Seedream 5 Lite (Text to Image)'),
            'engine' => 'kie',
            'inputs' => [
                array_merge(self::promptInput(), ['max' => 3000]),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                ], '1:1'),
                self::selectInput('quality', __('Quality'), [
                    ['value' => 'basic', 'label' => __('Basic (2K)')],
                    ['value' => 'high', 'label' => __('High (3K)')],
                ], 'basic'),
            ],
        ];

        $models['seedream/5-lite-image-to-image'] = [
            'slug'   => 'seedream/5-lite-image-to-image',
            'label'  => __('Seedream 5 Lite (Image to Image)'),
            'engine' => 'kie',
            'inputs' => [
                array_merge(self::promptInput(), ['max' => 3000]),
                self::referenceImageInput(true, true, 14),
                self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                ], '1:1'),
                self::selectInput('quality', __('Quality'), [
                    ['value' => 'basic', 'label' => __('Basic (2K)')],
                    ['value' => 'high', 'label' => __('High (4K)')],
                ], 'basic'),
            ],
        ];

        $models['flux1-kontext'] = [
            'slug'   => 'flux1-kontext',
            'label'  => __('FLUX.1 Kontext'),
            'engine' => 'kie',
            'inputs' => self::fluxKontextInputs(includeTierSelect: true),
        ];

        $models['wan/2-7-image-pro'] = [
            'slug'   => 'wan/2-7-image-pro',
            'label'  => __('Wan 2.7 Image Pro'),
            'engine' => 'kie',
            'inputs' => self::wan27ImageProInputs(includeResolution: true),
        ];

        // Ideogram (speed/num grouped) - mirrors legacy tabs "Ideogram V3" and "Ideogram Character"
        $models['ideogram-v3'] = [
            'slug'   => 'ideogram-v3',
            'label'  => __('Ideogram V3'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::selectInput('rendering_speed', __('Rendering speed'), [
                    ['value' => 'TURBO', 'label' => __('Turbo')],
                    ['value' => 'BALANCED', 'label' => __('Balanced')],
                    ['value' => 'QUALITY', 'label' => __('Quality')],
                ], 'BALANCED'),
                self::selectInput('image_size', __('Image size'), [
                    ['value' => 'square', 'label' => __('Square')],
                    ['value' => 'square_hd', 'label' => __('Square HD')],
                    ['value' => 'portrait_4_3', 'label' => __('Portrait 3:4')],
                    ['value' => 'portrait_16_9', 'label' => __('Portrait 9:16')],
                    ['value' => 'landscape_4_3', 'label' => __('Landscape 4:3')],
                    ['value' => 'landscape_16_9', 'label' => __('Landscape 16:9')],
                ], 'square'),
                self::selectInput('style', __('Style'), [
                    ['value' => 'AUTO', 'label' => __('Auto')],
                    ['value' => 'GENERAL', 'label' => __('General')],
                    ['value' => 'REALISTIC', 'label' => __('Realistic')],
                    ['value' => 'DESIGN', 'label' => __('Design')],
                ], 'AUTO', false),
                self::checkboxInput('expand_prompt', __('MagicPrompt'), true),
                self::negativePromptInput(),
                self::seedInput(),
            ],
        ];

        $models['ideogram-character'] = [
            'slug'   => 'ideogram-character',
            'label'  => __('Ideogram Character'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::referenceImageInput(true, true), // required refs
                self::selectInput('rendering_speed', __('Rendering speed'), [
                    ['value' => 'TURBO', 'label' => __('Turbo')],
                    ['value' => 'BALANCED', 'label' => __('Balanced')],
                    ['value' => 'QUALITY', 'label' => __('Quality')],
                ], 'BALANCED'),
                self::selectInput('num_images', __('Number of images'), [
                    ['value' => '1', 'label' => '1'],
                    ['value' => '2', 'label' => '2'],
                    ['value' => '3', 'label' => '3'],
                    ['value' => '4', 'label' => '4'],
                ], '1'),
                self::selectInput('style', __('Style'), [
                    ['value' => 'AUTO', 'label' => __('Auto')],
                    ['value' => 'REALISTIC', 'label' => __('Realistic')],
                    ['value' => 'FICTION', 'label' => __('Fiction')],
                ], 'AUTO', false),
                self::selectInput('image_size', __('Image size'), [
                    ['value' => 'square', 'label' => __('Square')],
                    ['value' => 'square_hd', 'label' => __('Square HD')],
                    ['value' => 'portrait_4_3', 'label' => __('Portrait 3:4')],
                    ['value' => 'portrait_16_9', 'label' => __('Portrait 9:16')],
                    ['value' => 'landscape_4_3', 'label' => __('Landscape 4:3')],
                    ['value' => 'landscape_16_9', 'label' => __('Landscape 16:9')],
                ], 'square_hd'),
                self::checkboxInput('expand_prompt', __('MagicPrompt'), true),
                self::negativePromptInput(),
                self::seedInput(),
            ],
        ];

        // Imagen 4 Fast (num_images-grouped) - mirrors legacy "Imagen 4 Fast" tab
        $models['imagen-4-fast'] = [
            'slug'   => 'imagen-4-fast',
            'label'  => __('Imagen 4 Fast'),
            'engine' => 'kie',
            'inputs' => [
                self::promptInput(),
                self::selectInput('num_images', __('Number of images'), [
                    ['value' => '1', 'label' => '1'],
                    ['value' => '2', 'label' => '2'],
                    ['value' => '3', 'label' => '3'],
                    ['value' => '4', 'label' => '4'],
                ], '1'),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:4', '4:3', '3:2', '2:3']),
                self::negativePromptInput(),
                self::seedInput(),
            ],
        ];

        foreach ($allowed as $entityEnum) {
            // Gate by required backend key, mirroring the legacy generator conditions.
            if ($entityEnum === EntityEnum::MIDJOURNEY && ! $hasPiApi) {
                continue;
            }

            // Most non-OpenAI models used by the legacy generator are Kie-backed.
            // If the Kie key isn't configured, skip those models.
            $requiresKie = in_array($entityEnum, [
                EntityEnum::PYXAL,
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
                EntityEnum::FLUX1_KONTEXT_PRO,
                EntityEnum::FLUX1_KONTEXT_MAX,
                EntityEnum::WAN_27_IMAGE_PRO_1K,
                EntityEnum::WAN_27_IMAGE_PRO_2K,
                EntityEnum::WAN_27_IMAGE_PRO_4K,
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
                EntityEnum::NANO_BANANA_PRO_1K,
                EntityEnum::NANO_BANANA_PRO_2K,
                EntityEnum::NANO_BANANA_PRO_4K,
                EntityEnum::NANO_BANANA_2_1K,
                EntityEnum::NANO_BANANA_2_2K,
                EntityEnum::NANO_BANANA_2_4K,
            ], true);
            if ($requiresKie && ! $hasKie) {
                continue;
            }

            // Flux Schnell is Fal-backed in the legacy generator flow.
            if ($entityEnum === EntityEnum::FLUX_SCHNELL && ! $hasFal) {
                continue;
            }

            $key = $entityEnum->value; // legacy credit key

            // Hide resolution-specific models in the dropdown; user selects via grouped entry.
            $isHidden = in_array($entityEnum, [
                EntityEnum::NANO_BANANA_PRO_1K,
                EntityEnum::NANO_BANANA_PRO_2K,
                EntityEnum::NANO_BANANA_PRO_4K,
                EntityEnum::NANO_BANANA_2_1K,
                EntityEnum::NANO_BANANA_2_2K,
                EntityEnum::NANO_BANANA_2_4K,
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
                EntityEnum::FLUX1_KONTEXT_PRO,
                EntityEnum::FLUX1_KONTEXT_MAX,
                EntityEnum::WAN_27_IMAGE_PRO_1K,
                EntityEnum::WAN_27_IMAGE_PRO_2K,
                EntityEnum::WAN_27_IMAGE_PRO_4K,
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
                EntityEnum::IMAGEN_4_FAST_1,
                EntityEnum::IMAGEN_4_FAST_2,
                EntityEnum::IMAGEN_4_FAST_3,
                EntityEnum::IMAGEN_4_FAST_4,
            ], true);

            $models[$key] = [
                'slug'   => $entityEnum->slug(),
                'label'  => self::legacyLabelFor($entityEnum),
                'engine' => $entityEnum->engine()->slug(),
                'inputs' => self::legacyInputsFor($entityEnum),
                'hidden' => $isHidden,
            ];
        }

        return $models;
    }

    private static function legacyLabelFor(EntityEnum $entityEnum): string
    {
        return match ($entityEnum) {
            EntityEnum::GPT_IMAGE_1 => __('GPT-IMAGE-1'),
            EntityEnum::MIDJOURNEY => __('Midjourney'),
            EntityEnum::FLUX_SCHNELL => __('Flux Schnell'),
            EntityEnum::PYXAL => __('Pyxal'),

            EntityEnum::NANO_BANANA => __('Nano Banana'),
            EntityEnum::NANO_BANANA_PRO_1K, EntityEnum::NANO_BANANA_PRO_2K, EntityEnum::NANO_BANANA_PRO_4K => __('Nano Banana Pro'),
            EntityEnum::NANO_BANANA_2_1K, EntityEnum::NANO_BANANA_2_2K, EntityEnum::NANO_BANANA_2_4K => __('Nano Banana 2'),

            EntityEnum::GPT_IMAGE_15_I2I_MEDIUM, EntityEnum::GPT_IMAGE_15_I2I_HIGH => __('GPT Image (Image to Image)'),
            EntityEnum::GPT_IMAGE_15_T2I_MEDIUM, EntityEnum::GPT_IMAGE_15_T2I_HIGH => __('GPT Image (Text to Image)'),
            EntityEnum::GPT_IMAGE_2_T2I_1K, EntityEnum::GPT_IMAGE_2_T2I_2K, EntityEnum::GPT_IMAGE_2_T2I_4K => __('GPT Image 2 (Text to Image)'),
            EntityEnum::GPT_IMAGE_2_I2I_1K, EntityEnum::GPT_IMAGE_2_I2I_2K, EntityEnum::GPT_IMAGE_2_I2I_4K => __('GPT Image 2 (Image to Image)'),
            EntityEnum::SEEDREAM_5_LITE_T2I_BASIC, EntityEnum::SEEDREAM_5_LITE_T2I_HIGH => __('Seedream 5 Lite (Text to Image)'),
            EntityEnum::SEEDREAM_5_LITE_I2I_BASIC, EntityEnum::SEEDREAM_5_LITE_I2I_HIGH => __('Seedream 5 Lite (Image to Image)'),

            EntityEnum::FLUX1_KONTEXT_PRO, EntityEnum::FLUX1_KONTEXT_MAX => __('FLUX.1 Kontext'),

            EntityEnum::WAN_27_IMAGE_PRO_1K, EntityEnum::WAN_27_IMAGE_PRO_2K, EntityEnum::WAN_27_IMAGE_PRO_4K => __('Wan 2.7 Image Pro'),

            EntityEnum::IDEOGRAM_V3_T2I_TURBO, EntityEnum::IDEOGRAM_V3_T2I_BALANCED, EntityEnum::IDEOGRAM_V3_T2I_QUALITY => __('Ideogram V3'),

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
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_4 => __('Ideogram Character'),

            EntityEnum::IMAGEN_4 => __('Imagen 4'),
            EntityEnum::IMAGEN_4_FAST_1, EntityEnum::IMAGEN_4_FAST_2, EntityEnum::IMAGEN_4_FAST_3, EntityEnum::IMAGEN_4_FAST_4 => __('Imagen 4 Fast'),

            EntityEnum::MJ_API_FAST => __('MJ API Fast'),

            default => $entityEnum->value,
        };
    }

    private static function legacyInputsFor(EntityEnum $entityEnum): array
    {
        // Mirror legacy generator's per-model fields (names normalized for AI Image Pro payload).
        return match ($entityEnum) {
            EntityEnum::MIDJOURNEY => [
                self::promptInput(),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:4', '4:3', '3:2', '2:3']),
            ],

            EntityEnum::GPT_IMAGE_1 => [
                self::promptInput(),
                self::referenceImageInput(),
                self::background(['auto', 'transparent', 'opaque']),
                // Legacy generator exposes these fields for GPT-IMAGE-1.
                self::selectInput('aspect_ratio', __('Image resolution'), [
                    ['value' => '1024x1024', 'label' => '1024 x 1024'],
                    ['value' => '1024x1792', 'label' => '1024 x 1792'],
                    ['value' => '1792x1024', 'label' => '1792 x 1024'],
                ], '1024x1024'),
                self::selectInput('image_style', __('Art Style'), self::legacyGptImage1StyleOptions(), '', false),
                self::selectInput('image_lighting', __('Lightning Style'), self::legacyGptImage1LightingOptions(), '', false),
                self::selectInput('mood', __('Mood'), self::legacyGptImage1MoodOptions(), '', false),
                self::selectInput('quality', __('Quality of Images'), [
                    ['value' => 'auto', 'label' => 'AUTO'],
                ], 'auto', false),
            ],

            EntityEnum::FLUX_SCHNELL => [
                self::promptInput(),
                self::aspectRatioSelect(['square_hd', 'square', 'portrait_4_3', 'portrait_16_9', 'landscape_4_3', 'landscape_16_9']),
            ],

            EntityEnum::NANO_BANANA => [
                self::promptInput(),
                self::selectInput('image_size', __('Image size'), [
                    ['value' => 'auto', 'label' => __('Auto')],
                    ['value' => '1:1', 'label' => '1:1 (Square)'],
                    ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                    ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                    ['value' => '3:4', 'label' => '3:4'],
                    ['value' => '4:3', 'label' => '4:3'],
                    ['value' => '3:2', 'label' => '3:2'],
                    ['value' => '2:3', 'label' => '2:3'],
                    ['value' => '5:4', 'label' => '5:4'],
                    ['value' => '4:5', 'label' => '4:5'],
                    ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
                ], 'auto'),
                self::selectInput('output_format', __('Output Format'), [
                    ['value' => 'png', 'label' => 'PNG'],
                    ['value' => 'jpeg', 'label' => 'JPEG'],
                ], 'png', false),
            ],

            EntityEnum::NANO_BANANA_PRO_1K, EntityEnum::NANO_BANANA_PRO_2K, EntityEnum::NANO_BANANA_PRO_4K => [
                self::promptInput(),
                self::referenceImageInput(true),
                // Mirrors Kie nano-banana-pro API: (1:1|2:3|3:2|3:4|4:3|4:5|5:4|9:16|16:9|21:9|auto)
                self::aspectRatioSelect(['auto', '1:1', '21:9', '16:9', '3:2', '4:3', '5:4', '4:5', '3:4', '2:3', '9:16']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::NANO_BANANA_2_1K, EntityEnum::NANO_BANANA_2_2K, EntityEnum::NANO_BANANA_2_4K => [
                self::promptInput(),
                self::referenceImageInput(true),
                // Mirrors Kie nano-banana-2 API: (1:1|1:4|1:8|2:3|3:2|3:4|4:1|4:3|4:5|5:4|8:1|9:16|16:9|21:9|auto)
                self::aspectRatioSelect(['auto', '1:1', '21:9', '16:9', '3:2', '4:3', '5:4', '4:5', '3:4', '2:3', '9:16', '1:4', '1:8', '4:1', '8:1']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::GPT_IMAGE_15_I2I_MEDIUM, EntityEnum::GPT_IMAGE_15_I2I_HIGH => [
                self::promptInput(),
                self::referenceImageInput(true),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:2', '2:3', '4:3', '3:4']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::GPT_IMAGE_15_T2I_MEDIUM, EntityEnum::GPT_IMAGE_15_T2I_HIGH => [
                self::promptInput(),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:2', '2:3', '4:3', '3:4']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::GPT_IMAGE_2_T2I_1K, EntityEnum::GPT_IMAGE_2_T2I_2K, EntityEnum::GPT_IMAGE_2_T2I_4K => [
                self::promptInput(),
                self::aspectRatioSelect(['1:1', '3:2', '2:3', '4:3', '3:4', '5:4', '4:5', '16:9', '9:16', '2:1', '1:2', '21:9', '9:21']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::GPT_IMAGE_2_I2I_1K, EntityEnum::GPT_IMAGE_2_I2I_2K, EntityEnum::GPT_IMAGE_2_I2I_4K => [
                self::promptInput(),
                self::referenceImageInput(true, true),
                self::aspectRatioSelect(['1:1', '3:2', '2:3', '4:3', '3:4', '5:4', '4:5', '16:9', '9:16', '2:1', '1:2', '21:9', '9:21']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::SEEDREAM_5_LITE_T2I_BASIC, EntityEnum::SEEDREAM_5_LITE_T2I_HIGH => [
                array_merge(self::promptInput(), ['max' => 3000]),
                self::aspectRatioSelect(['1:1', '4:3', '3:4', '16:9', '9:16', '2:3', '3:2', '21:9']),
            ],

            EntityEnum::SEEDREAM_5_LITE_I2I_BASIC, EntityEnum::SEEDREAM_5_LITE_I2I_HIGH => [
                array_merge(self::promptInput(), ['max' => 3000]),
                self::referenceImageInput(true, true, 14),
                self::aspectRatioSelect(['1:1', '4:3', '3:4', '16:9', '9:16', '2:3', '3:2', '21:9']),
            ],

            EntityEnum::FLUX1_KONTEXT_PRO, EntityEnum::FLUX1_KONTEXT_MAX => self::fluxKontextInputs(includeTierSelect: false),

            EntityEnum::WAN_27_IMAGE_PRO_1K, EntityEnum::WAN_27_IMAGE_PRO_2K, EntityEnum::WAN_27_IMAGE_PRO_4K => self::wan27ImageProInputs(includeResolution: false),

            EntityEnum::IDEOGRAM_V3_T2I_TURBO, EntityEnum::IDEOGRAM_V3_T2I_BALANCED, EntityEnum::IDEOGRAM_V3_T2I_QUALITY => [
                self::promptInput(),
                self::selectInput('image_size', __('Image size'), [
                    ['value' => 'square', 'label' => __('Square')],
                    ['value' => 'square_hd', 'label' => __('Square HD')],
                    ['value' => 'portrait_4_3', 'label' => __('Portrait 3:4')],
                    ['value' => 'portrait_16_9', 'label' => __('Portrait 9:16')],
                    ['value' => 'landscape_4_3', 'label' => __('Landscape 4:3')],
                    ['value' => 'landscape_16_9', 'label' => __('Landscape 16:9')],
                ], 'square'),
                self::selectInput('style', __('Style'), [
                    ['value' => 'AUTO', 'label' => __('Auto')],
                    ['value' => 'GENERAL', 'label' => __('General')],
                    ['value' => 'REALISTIC', 'label' => __('Realistic')],
                    ['value' => 'DESIGN', 'label' => __('Design')],
                ], 'AUTO', false),
                self::checkboxInput('expand_prompt', __('MagicPrompt'), true),
                self::negativePromptInput(),
                self::seedInput(),
            ],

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
            EntityEnum::IDEOGRAM_CHARACTER_QUALITY_4 => [
                self::promptInput(),
                self::referenceImageInput(true),
                self::selectInput('image_size', __('Image size'), [
                    ['value' => 'square', 'label' => __('Square')],
                    ['value' => 'square_hd', 'label' => __('Square HD')],
                    ['value' => 'portrait_4_3', 'label' => __('Portrait 3:4')],
                    ['value' => 'portrait_16_9', 'label' => __('Portrait 9:16')],
                    ['value' => 'landscape_4_3', 'label' => __('Landscape 4:3')],
                    ['value' => 'landscape_16_9', 'label' => __('Landscape 16:9')],
                ], 'square'),
                self::selectInput('style', __('Style'), [
                    ['value' => 'AUTO', 'label' => __('Auto')],
                    ['value' => 'GENERAL', 'label' => __('General')],
                    ['value' => 'REALISTIC', 'label' => __('Realistic')],
                    ['value' => 'DESIGN', 'label' => __('Design')],
                ], 'AUTO', false),
                self::checkboxInput('expand_prompt', __('MagicPrompt'), true),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::IMAGEN_4,
            EntityEnum::IMAGEN_4_FAST_1, EntityEnum::IMAGEN_4_FAST_2, EntityEnum::IMAGEN_4_FAST_3, EntityEnum::IMAGEN_4_FAST_4 => [
                self::promptInput(),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:4', '4:3', '3:2', '2:3']),
                self::negativePromptInput(),
                self::seedInput(),
            ],

            EntityEnum::PYXAL => [
                self::promptInput(),
                // Mirrors `pyxal::z-image-tab-body` (Aspect Ratio only).
                self::aspectRatioSelect(['1:1', '4:3', '3:4', '16:9', '9:16']),
            ],

            EntityEnum::MJ_API_FAST => [
                self::promptInput(),
                self::aspectRatioSelect(['1:1', '16:9', '9:16', '3:2', '2:3', '4:3', '3:4']),
                self::seedInput(),
                self::negativePromptInput(),
                self::selectInput('version', __('Version'), [
                    ['value' => '7', 'label' => __('Version 7')],
                    ['value' => '6.1', 'label' => __('Version 6.1')],
                    ['value' => '6', 'label' => __('Version 6')],
                    ['value' => '5.2', 'label' => __('Version 5.2')],
                    ['value' => '5.1', 'label' => __('Version 5.1')],
                    ['value' => 'niji6', 'label' => __('Niji 6')],
                    ['value' => 'niji7', 'label' => __('Niji 7')],
                ], '7', false),
                self::numberInput('stylization', __('Stylization'), 0, 1000, 1, 100, false),
                self::numberInput('weirdness', __('Weirdness'), 0, 3000, 1, 0, false),
                self::numberInput('variety', __('Variety'), 0, 100, 1, 0, false),
                self::textInput('watermark', __('Watermark'), __('my watermark'), false),
                self::selectInput('enable_translation', __('Enable Translation'), [
                    ['value' => '0', 'label' => __('Disabled')],
                    ['value' => '1', 'label' => __('Enabled')],
                ], '0', false),
            ],

            default => [
                self::promptInput(),
                self::imageCountSelect([1]),
            ],
        };
    }

    private static function legacyGptImage1StyleOptions(): array
    {
        return [
            ['value' => '', 'label' => __('None')],
            ['value' => '3d_render', 'label' => __('3D Render')],
            ['value' => 'anime', 'label' => __('Anime')],
            ['value' => 'ballpoint_pen', 'label' => __('Ballpoint Pen Drawing')],
            ['value' => 'bauhaus', 'label' => __('Bauhaus')],
            ['value' => 'cartoon', 'label' => __('Cartoon')],
            ['value' => 'clay', 'label' => __('Clay')],
            ['value' => 'contemporary', 'label' => __('Contemporary')],
            ['value' => 'cubism', 'label' => __('Cubism')],
            ['value' => 'cyberpunk', 'label' => __('Cyberpunk')],
            ['value' => 'glitchcore', 'label' => __('Glitchcore')],
            ['value' => 'impressionism', 'label' => __('Impressionism')],
            ['value' => 'isometric', 'label' => __('Isometric')],
            ['value' => 'line', 'label' => __('Line Art')],
            ['value' => 'low_poly', 'label' => __('Low Poly')],
            ['value' => 'minimalism', 'label' => __('Minimalism')],
            ['value' => 'modern', 'label' => __('Modern')],
            ['value' => 'origami', 'label' => __('Origami')],
            ['value' => 'pencil', 'label' => __('Pencil Drawing')],
            ['value' => 'pixel', 'label' => __('Pixel')],
            ['value' => 'pointillism', 'label' => __('Pointillism')],
            ['value' => 'pop', 'label' => __('Pop')],
            ['value' => 'realistic', 'label' => __('Realistic')],
            ['value' => 'renaissance', 'label' => __('Renaissance')],
            ['value' => 'retro', 'label' => __('Retro')],
            ['value' => 'steampunk', 'label' => __('Steampunk')],
            ['value' => 'sticker', 'label' => __('Sticker')],
            ['value' => 'ukiyo', 'label' => __('Ukiyo')],
            ['value' => 'vaporwave', 'label' => __('Vaporwave')],
            ['value' => 'vector', 'label' => __('Vector')],
            ['value' => 'watercolor', 'label' => __('Watercolor')],
        ];
    }

    private static function legacyGptImage1LightingOptions(): array
    {
        return [
            ['value' => '', 'label' => __('None')],
            ['value' => 'ambient', 'label' => __('Ambient')],
            ['value' => 'backlight', 'label' => __('Backlight')],
            ['value' => 'blue_hour', 'label' => __('Blue Hour')],
            ['value' => 'cinematic', 'label' => __('Cinematic')],
            ['value' => 'cold', 'label' => __('Cold')],
            ['value' => 'dramatic', 'label' => __('Dramatic')],
            ['value' => 'foggy', 'label' => __('Foggy')],
            ['value' => 'golden_hour', 'label' => __('Golden Hour')],
            ['value' => 'hard', 'label' => __('Hard')],
            ['value' => 'natural', 'label' => __('Natural')],
            ['value' => 'neon', 'label' => __('Neon')],
            ['value' => 'studio', 'label' => __('Studio')],
            ['value' => 'warm', 'label' => __('Warm')],
        ];
    }

    private static function legacyGptImage1MoodOptions(): array
    {
        return [
            ['value' => '', 'label' => __('None')],
            ['value' => 'aggressive', 'label' => __('Aggressive')],
            ['value' => 'angry', 'label' => __('Angry')],
            ['value' => 'boring', 'label' => __('Boring')],
            ['value' => 'bright', 'label' => __('Bright')],
            ['value' => 'calm', 'label' => __('Calm')],
            ['value' => 'cheerful', 'label' => __('Cheerful')],
            ['value' => 'chilling', 'label' => __('Chilling')],
            ['value' => 'colorful', 'label' => __('Colorful')],
            ['value' => 'dark', 'label' => __('Dark')],
            ['value' => 'neutral', 'label' => __('Neutral')],
        ];
    }

    private static function textInput(string $name, string $label, string $placeholder = '', bool $required = false): array
    {
        return [
            'type'        => 'text',
            'name'        => $name,
            'label'       => $label,
            'placeholder' => $placeholder,
            'required'    => $required,
            'max'         => 5000,
        ];
    }

    private static function numberInput(
        string $name,
        string $label,
        int $min,
        int $max,
        int $step,
        int $default,
        bool $required = false
    ): array {
        return [
            'type'     => 'number',
            'name'     => $name,
            'label'    => $label,
            'required' => $required,
            'min'      => $min,
            'max'      => $max,
            'step'     => $step,
            'default'  => (string) $default,
        ];
    }

    private static function selectInput(
        string $name,
        string $label,
        array $options,
        ?string $default = null,
        bool $required = true,
    ): array {
        return [
            'type'     => 'select',
            'name'     => $name,
            'label'    => $label,
            'required' => $required,
            'options'  => $options,
            'default'  => $default ?? ($options[0]['value'] ?? ''),
        ];
    }

    private static function checkboxInput(string $name, string $label, bool $default = false): array
    {
        return [
            'type'     => 'checkbox',
            'name'     => $name,
            'label'    => $label,
            'required' => false,
            'default'  => $default,
        ];
    }

    /**
     * Generate Laravel validation rules dynamically based on model definition.
     */
    public static function getValidationRulesFor(string $modelKey): array
    {
        $models = self::getAllAvailableModels();
        if (! isset($models[$modelKey])) {
            return [
                'model' => ['required', 'string', 'in:' . implode(',', array_keys($models))],
            ];
        }

        $rules = [
            'model' => ['required', 'string', 'in:' . implode(',', array_keys($models))],
        ];

        $inputs = $models[$modelKey]['inputs'] ?? [];

        foreach ($inputs as $input) {
            $name = $input['name'];
            $inputRules = [];
            $inputRules[] = ($input['required'] ?? false) ? 'required' : 'nullable';

            switch ($input['type']) {
                case 'text':
                case 'textarea':
                    $inputRules[] = 'string';
                    if (! empty($input['max'])) {
                        $inputRules[] = 'max:' . $input['max'];
                    }

                    break;

                case 'number':
                    $inputRules[] = 'numeric';
                    if (isset($input['min'])) {
                        $inputRules[] = 'min:' . $input['min'];
                    }
                    if (isset($input['max'])) {
                        $inputRules[] = 'max:' . $input['max'];
                    }

                    break;

                case 'select':
                    $values = array_column($input['options'] ?? [], 'value');
                    if ($values) {
                        $inputRules[] = 'in:' . implode(',', $values);
                    }

                    break;

                case 'modal':
                    $inputRules[] = 'string';

                    break;

                case 'file':
                case 'image':
                    if ($input['multiple'] ?? false) {
                        $isRequired = (bool) ($input['required'] ?? false);
                        $inputRules = $isRequired
                            ? ['required', 'array', 'min:1']
                            : ['nullable', 'array'];
                        $maxFiles = (int) ($input['max'] ?? 16);
                        if ($maxFiles > 0) {
                            $inputRules[] = 'max:' . $maxFiles;
                        }
                        $rules[$name . '.*'] = ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:25600'];
                    } else {
                        $inputRules[] = 'file';
                        if (! isset($input['accept']) || str_contains((string) ($input['accept'] ?? ''), 'image')) {
                            $inputRules[] = 'image';
                            $inputRules[] = 'mimes:jpeg,jpg,png,webp';
                            $inputRules[] = 'max:25600'; // 25MB
                        }
                    }

                    break;

                case 'checkbox':
                    $inputRules[] = 'boolean';

                    break;

                case 'range':
                    $inputRules[] = 'numeric';

                    break;

                case 'color_palette':
                    $rules[$name] = ['nullable', 'array'];
                    $rules[$name . '.*.hex'] = ['required_with:' . $name, 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
                    $rules[$name . '.*.ratio'] = ['required_with:' . $name, 'string'];

                    continue 2;
            }

            $rules[$name] = $inputRules;
        }

        return $rules;
    }

    public static function getSelectedModelSlugs(): array
    {
        $selectedModelSlugs = setting('ai_image_selected_models', null);

        if (empty($selectedModelSlugs)) {
            return self::getDefaultSelectedModels();
        }

        if (is_string($selectedModelSlugs)) {
            $slugs = json_decode($selectedModelSlugs, true) ?? explode(',', $selectedModelSlugs);
        } else {
            $slugs = (array) $selectedModelSlugs;
        }

        return array_values($slugs);
    }

    public static function getActiveImageModels(): array
    {
        // AI Image Pro must mirror /dashboard/user/openai/generator/ai_image_generator.
        // That page does NOT use the "ai_image_selected_models" setting to filter models,
        // so we intentionally return the full legacy model set here.
        return self::getAllAvailableModels();
    }

    public static function getDefaultSelectedModels(): array
    {
        return array_map(
            static fn ($model) => $model['slug'],
            self::getAllAvailableModels()
        );
    }

    public static function getModelsForTagInput(): array
    {
        $allModels = self::getAllAvailableModels();

        return array_map(static function ($model) {
            return [
                'value' => $model['slug'],
                'label' => $model['label'],
            ];
        }, $allModels);
    }

    // INPUT BUILDERS
    /**
     * @return list<array<string,mixed>>
     */
    private static function fluxKontextInputs(bool $includeTierSelect = true): array
    {
        $fluxKontextSafetyOptions = array_map(
            static fn (int $value) => ['value' => (string) $value, 'label' => (string) $value],
            range(0, 6)
        );

        $inputs = [
            array_merge(self::referenceImageInput(false, false, 1), [
                'single_image_only' => true,
            ]),
            array_merge(self::promptInput(), [
                'placeholder' => __('Describe the image you want to generate (English only)'),
            ]),
            self::checkboxInput('enable_translation', __('Enable Translation'), true),
            self::selectInput('aspect_ratio', __('Ratio'), [
                ['value' => '16:9', 'label' => '16:9'],
                ['value' => '21:9', 'label' => '21:9'],
                ['value' => '4:3', 'label' => '4:3'],
                ['value' => '1:1', 'label' => '1:1'],
                ['value' => '3:4', 'label' => '3:4'],
                ['value' => '9:16', 'label' => '9:16'],
                ['value' => 'original', 'label' => __('Original (preserve input)')],
            ], '16:9'),
            self::selectInput('output_format', __('Output Format'), [
                ['value' => 'jpeg', 'label' => 'JPEG'],
                ['value' => 'png', 'label' => 'PNG'],
            ], 'jpeg', false),
        ];

        if ($includeTierSelect) {
            $inputs[] = self::selectInput('tier', __('Model'), [
                ['value' => 'pro', 'label' => __('Pro')],
                ['value' => 'max', 'label' => __('Max')],
            ], 'pro');
        }

        $inputs[] = self::checkboxInput('prompt_upsampling', __('Prompt Upsampling'), false);
        $inputs[] = array_merge(self::selectInput('safety_tolerance', __('Safety Tolerance'), $fluxKontextSafetyOptions, '2', false), [
            'advanced' => true,
        ]);

        return $inputs;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function wan27ImageProInputs(bool $includeResolution = true): array
    {
        $inputs = [
            self::promptInput(),
            self::referenceImageInput(true, false, 9),
            // Kie API: aspect_ratio only when input_urls is empty.
            self::aspectRatioSelect(['1:1', '16:9', '4:3', '21:9', '3:4', '9:16', '8:1', '1:8']),
            self::selectInput('n', __('Number of images'), [
                ['value' => '1', 'label' => '1'],
                ['value' => '2', 'label' => '2'],
                ['value' => '3', 'label' => '3'],
                ['value' => '4', 'label' => '4'],
                ['value' => '5', 'label' => '5'],
                ['value' => '6', 'label' => '6'],
                ['value' => '7', 'label' => '7'],
                ['value' => '8', 'label' => '8'],
                ['value' => '9', 'label' => '9'],
                ['value' => '10', 'label' => '10'],
                ['value' => '11', 'label' => '11'],
                ['value' => '12', 'label' => '12'],
            ], '1'),
            self::checkboxInput('thinking_mode', __('Thinking Mode'), false),
            self::checkboxInput('watermark', __('Watermark'), false),
        ];

        if ($includeResolution) {
            $inputs[] = self::selectInput('resolution', __('Resolution'), [
                ['value' => '1K', 'label' => '1K'],
                ['value' => '2K', 'label' => '2K'],
                ['value' => '4K', 'label' => '4K'],
            ], '2K');
        }

        $inputs[] = array_merge(self::seedInput(), [
            'default' => 0,
            'max'     => 2147483647,
            'tooltip' => __('Random seed (0–2147483647). Same seed + prompt yields similar results.'),
        ]);
        $inputs[] = self::colorPaletteInput();

        return $inputs;
    }

    private static function colorPaletteInput(): array
    {
        return [
            'type'       => 'color_palette',
            'name'       => 'color_palette',
            'label'      => __('Color Palette'),
            'required'   => false,
            'advanced'   => true,
            'default'    => [],
            'min_colors' => 3,
            'max_colors' => 10,
        ];
    }

    private static function promptInput(): array
    {
        return [
            'type'        => 'textarea',
            'name'        => 'prompt',
            'label'       => __('Image Description'),
            'placeholder' => __('Describe the image you want to generate...'),
            'required'    => true,
            'rows'        => 4,
            'max'         => 5000,
        ];
    }

    private static function imageCountSelect(array $availableCounts): array
    {
        $options = array_map(static fn ($count) => [
            'value' => (string) $count,
            'label' => (string) $count,
        ], $availableCounts);

        return [
            'type'      => 'select',
            'name'      => 'image_count',
            'label'     => __('Number of Images'),
            'required'  => true,
            'options'   => $options,
            'default'   => (string) $availableCounts[0],
        ];
    }

    private static function aspectRatioSelect(array $ratios): array
    {
        $ratioDescriptions = [
            '1:1'            => __('Square'),
            '256x256'        => __('Square'),
            '512x512'        => __('Square'),
            '1024x1024'      => __('Square'),
            'square'         => __('Square'),
            'square_hd'      => __('Square HD'),
            'auto'           => __('Auto'),
            'auto_2K'        => __('Auto 2K'),
            'auto_4K'        => __('Auto 4K'),
            '16:9'           => __('Landscape'),
            '21:9'           => __('Ultra Wide'),
            '4:3'            => __('Landscape'),
            '3:2'            => __('Landscape'),
            '5:4'            => __('Landscape'),
            '16:10'          => __('Landscape'),
            '1792x1024'      => __('Landscape'),
            '1536x1024'      => __('Landscape'),
            'landscape_16_9' => __('Landscape'),
            'landscape_4_3'  => __('Landscape'),
            '9:16'           => __('Portrait'),
            '9:21'           => __('Portrait'),
            '3:4'            => __('Portrait'),
            '2:3'            => __('Portrait'),
            '4:5'            => __('Portrait'),
            '10:16'          => __('Portrait'),
            '1:3'            => __('Portrait'),
            '3:1'            => __('Panorama'),
            '1024x1792'      => __('Portrait'),
            '1024x1536'      => __('Portrait'),
            'portrait_16_9'  => __('Portrait'),
            'portrait_4_3'   => __('Portrait'),
        ];

        $options = array_map(static function ($ratio) use ($ratioDescriptions) {
            $displayRatio = Str::title(str_replace(['_', 'x'], [':', ':'], $ratio));
            $description = $ratioDescriptions[$ratio] ?? '';

            return [
                'value' => $ratio,
                'label' => $description ? "{$displayRatio} {$description}" : $displayRatio,
            ];
        }, $ratios);

        return [
            'type'      => 'select',
            'name'      => 'aspect_ratio',
            'label'     => __('Aspect Ratio'),
            'required'  => true,
            'options'   => $options,
            'default'   => $ratios[0],
        ];
    }

    private static function background(array $bgOptions): array
    {
        $options = array_map(static fn ($option) => [
            'value' => $option,
            'label' => Str::title($option),
        ], $bgOptions);

        return [
            'type'      => 'select',
            'name'      => 'background',
            'label'     => __('Background'),
            'required'  => false,
            'options'   => $options,
            'default'   => $bgOptions[0],
        ];
    }

    private static function quality(array $qOptions): array
    {
        $options = array_map(static fn ($option) => [
            'value' => $option,
            'label' => Str::title($option),
        ], $qOptions);

        return [
            'type'      => 'select',
            'name'      => 'quality',
            'label'     => __('Quality'),
            'required'  => false,
            'options'   => $options,
            'default'   => $qOptions[0],
        ];
    }

    private static function styleSelect(bool $refImageAllowed = true): array
    {
        return [
            'type'      => 'modal',
            'name'      => 'style',
            'label'     => __('Style'),
            'required'  => false,
            'default'   => '',
            'component' => 'image-style-modal',
            'props'     => [
                'refImageAllowed' => $refImageAllowed,
            ],
        ];
    }

    private static function referenceImageInput(bool $multiple = false, bool $required = false, int $max = 16): array
    {
        return [
            'type'        => 'image',
            'name'        => 'image_reference',
            'label'       => null,
            'multiple'    => $multiple,
            'placeholder' => __('Upload an image to guide...'),
            'required'    => $required,
            'accept'      => 'image/*',
            'max'         => $max,
        ];
    }

    private static function negativePromptInput(): array
    {
        return [
            'type'        => 'textarea',
            'name'        => 'negative_prompt',
            'label'       => __('Negative Prompt'),
            'placeholder' => __('What to avoid in the image...'),
            'required'    => false,
            'advanced'    => true,
            'rows'        => 2,
            'max'         => 5000,
        ];
    }

    private static function seedInput(): array
    {
        return [
            'type'        => 'number',
            'name'        => 'seed',
            'label'       => __('Seed'),
            'placeholder' => __('Leave empty for random'),
            'tooltip'     => __('Optional: numeric seed for deterministic results'),
            'required'    => false,
            'advanced'    => true,
            'min'         => 0,
        ];
    }

    private static function tablerIcon(string $iconName): string
    {
        return Blade::render("<x-tabler-{$iconName} class=\"size-4\" />");
    }

    public static function dispatchImageGenerationJob(array $validated, ?int $userId, $driver): int
    {
        try {
            $calculatedCost = max(0, (int) ($validated['_credit_total'] ?? 0));
            $isUnlimited = (bool) ($validated['_is_unlimited'] ?? false);

            // Create database record for tracking
            $record = AiImageProModel::create([
                'user_id'  => $userId,
                'guest_ip' => auth()->check() ? null : (request()?->header('cf-connecting-ip') ?? request()?->ip()),
                'model'    => $validated['model'] ?? null,
                'engine'   => $validated['engine'] ?? null,
                'model_credit_cost' => $calculatedCost,
                'is_unlimited_model' => $isUnlimited,
                'image_credits_restored_at' => null,
                'prompt'   => $validated['prompt'] ?? '',
                'params'   => [
                    'style'           => $validated['style'] ?? null,
                    'aspect_ratio'    => $validated['aspect_ratio'] ?? null,
                    'image_count'     => $validated['image_count'] ?? 1,
                    'style_reference' => $validated['style_reference'] ?? null,
                    'image_reference' => $validated['image_reference'] ?? null,
                ],
                'status' => AiImageStatusEnum::PENDING,
            ]);

            // Attach record ID to job payload
            $payload = array_merge($validated, ['record_id' => $record->id]);

            Usage::getSingle()->updateImageCounts($validated['image_count'] ?? 1);

            // Dispatch image generation job
            dispatch(new GenerateAIImageJob($payload, $userId, $driver))
                ->onQueue('ai-chat-image')
                ->delay(1);

            return $record->id;
        } catch (Throwable $e) {
            Log::error('Failed to dispatch AI image generation job', [
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
                'user_id' => $userId,
                'model'   => $validated['model'] ?? null,
            ]);

            return 0;
        }
    }

    public static function enhancePrompt(?string $prompt, string $toolType): string
    {
        // tool type could be "product placement" or "social media post" or "Product Photography" or etc
        $model = Setting::getCache()->openai_default_model;
        $driver = Entity::driver(EntityEnum::fromSlug($model) ?? EntityEnum::GPT_5_MINI);

        $driver->redirectIfNoCreditBalance();

        if (empty($prompt)) {
            $prompt = 'Generate a short creative prompt for an AI image generation tool that focuses on ' . $toolType;
        } else {
            $prompt = 'Enhance the following prompt to make it more detailed and vivid for an AI image generation tool that focuses on ' . $toolType . ':\n\n"' . $prompt . '"\n\nThe enhanced prompt should inspire unique and visually striking images that effectively represent the essence of ' . $toolType . '.';
        }
        $prompt .= ' Return the prompt as a single string ready to use. Don\'t wrap the result in any additional text or quotes or brackets.';

        $responsedText = app(\App\Services\Ai\AiCompletionService::class)->completeUserOnly($prompt);
        $driver->input($responsedText)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        return $responsedText;
    }

    /**
     * Get tools configuration from JSON file.
     */
    public static function getToolsConfiguration(): array
    {
        $toolsFile = public_path('vendor/ai-image-pro/templates/tools.json');

        if (! file_exists($toolsFile)) {
            Log::warning('Tools configuration file not found', [
                'path' => $toolsFile,
            ]);

            return [];
        }

        try {
            $content = file_get_contents($toolsFile);
            $tools = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::error('Failed to parse tools configuration', [
                    'error' => json_last_error_msg(),
                ]);

                return [];
            }

            return $tools ?? [];
        } catch (Throwable $e) {
            Log::error('Failed to load tools configuration', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Get tools grouped by category.
     */
    public static function getToolsByCategory(): array
    {
        $tools = self::getToolsConfiguration();
        $grouped = [];

        foreach ($tools as $tool) {
            $category = $tool['category'] ?? 'Uncategorized';
            if (! isset($grouped[$category])) {
                $grouped[$category] = [];
            }
            $grouped[$category][] = $tool;
        }

        return $grouped;
    }

    /**
     * Get a specific tool by ID.
     */
    public static function getToolById(int $toolId): ?array
    {
        $tools = self::getToolsConfiguration();

        return collect($tools)->firstWhere('id', $toolId);
    }

    /**
     * Validate tool inputs against configuration.
     */
    public static function validateToolInputs(array $inputs, array $toolConfig): array
    {
        $errors = [];

        foreach ($toolConfig['data']['inputs'] as $inputConfig) {
            $key = $inputConfig['key'];
            $isRequired = $inputConfig['required'] ?? false;

            if ($isRequired && empty($inputs[$key])) {
                $errors[$key] = __('The :field field is required.', [
                    'field' => $inputConfig['label'] ?? $key,
                ]);
            }
        }

        return $errors;
    }
}
