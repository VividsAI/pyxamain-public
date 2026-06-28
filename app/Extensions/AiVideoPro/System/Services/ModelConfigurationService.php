<?php

namespace App\Extensions\AiVideoPro\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\AiVideoPro\System\Http\Controllers\AiVideoProController;
use App\Packages\FalAI\Enums\AspectRatioEnum;

class ModelConfigurationService
{
    /**
     * Resolve (base feature + duration) to Sora entity for credits. No size/aspect ratio mapping.
     */
    public static function getSoraDurationEntity(string $base, int $seconds): ?EntityEnum
    {
        $value = $base . '-' . $seconds . 's';

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to Fal Sora 2 image-to-video granular entity for credits.
     * Currently supports 4s, 8s, 12s at 720p only.
     */
    public static function getFalSoraI2VGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        if ($resolution !== '720p') {
            return null;
        }

        return match ($seconds) {
            4 => EntityEnum::FAL_SORA2_I2V_720_4S,
            8 => EntityEnum::FAL_SORA2_I2V_720_8S,
            12 => EntityEnum::FAL_SORA2_I2V_720_12S,
            default => null,
        };
    }

    /**
     * Resolve (duration + resolution) to Fal Sora 2 Pro image-to-video granular entity for credits.
     * Supports 4s, 8s, 12s at 720p and 1080p.
     */
    public static function getFalSoraProI2VGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        return match ([$seconds, $resolution]) {
            [4, '720p']  => EntityEnum::FAL_SORA2_PRO_I2V_720_4S,
            [8, '720p']  => EntityEnum::FAL_SORA2_PRO_I2V_720_8S,
            [12, '720p'] => EntityEnum::FAL_SORA2_PRO_I2V_720_12S,
            [4, '1080p']  => EntityEnum::FAL_SORA2_PRO_I2V_1080_4S,
            [8, '1080p']  => EntityEnum::FAL_SORA2_PRO_I2V_1080_8S,
            [12, '1080p'] => EntityEnum::FAL_SORA2_PRO_I2V_1080_12S,
            default       => null,
        };
    }

    /**
     * Resolve (duration + resolution) to Fal Sora 2 Pro text-to-video granular entity for credits.
     * Supports 4s, 8s, 12s at 720p and 1080p.
     */
    public static function getFalSoraProTTVGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        return match ([$seconds, $resolution]) {
            [4, '720p']  => EntityEnum::FAL_SORA2_PRO_TTV_720_4S,
            [8, '720p']  => EntityEnum::FAL_SORA2_PRO_TTV_720_8S,
            [12, '720p'] => EntityEnum::FAL_SORA2_PRO_TTV_720_12S,
            [4, '1080p']  => EntityEnum::FAL_SORA2_PRO_TTV_1080_4S,
            [8, '1080p']  => EntityEnum::FAL_SORA2_PRO_TTV_1080_8S,
            [12, '1080p'] => EntityEnum::FAL_SORA2_PRO_TTV_1080_12S,
            default       => null,
        };
    }

    /**
     * Resolve (duration + resolution) to Fal Sora 2 text-to-video granular entity for credits.
     * Currently supports 4s, 8s, 12s at 720p only.
     */
    public static function getFalSoraTTVGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        if ($resolution !== '720p') {
            return null;
        }

        return match ($seconds) {
            4 => EntityEnum::FAL_SORA2_TTV_720_4S,
            8 => EntityEnum::FAL_SORA2_TTV_720_8S,
            12 => EntityEnum::FAL_SORA2_TTV_720_12S,
            default => null,
        };
    }

    /**
     * Resolve duration to Luma Dream Machine entity for credits (no aspect-ratio mapping).
     */
    public static function getLumaDurationEntity(int $seconds): ?EntityEnum
    {
        $value = 'luma-dream-machine-' . $seconds . 's';

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (feature + duration + mode) to Kling entity for credits (no aspect-ratio mapping).
     */
    public static function getKlingDurationModeEntity(string $feature, int $seconds, string $mode): ?EntityEnum
    {
        $value = $feature . '-' . $seconds . 's-' . $mode;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Wan 2.6 Text-to-Video entity for credits.
     * UI shows parent feature + Duration + Resolution dropdowns; backend uses per-combination credits.
     */
    public static function getWanGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'wan-2-6-text-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Wan 2.6 Image-to-Video entity for credits.
     */
    public static function getWanI2VGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'wan-2-6-image-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Wan 2.6 Video-to-Video entity for credits.
     */
    public static function getWanV2VGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'wan-2-6-video-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Bytedance V1 Pro Image-to-Video entity for credits.
     */
    public static function getBytedanceV1ProGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'bytedance/v1-pro-image-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Bytedance V1 Pro Fast Image-to-Video entity for credits.
     */
    public static function getBytedanceV1ProFastGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'bytedance/v1-pro-fast-image-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to Bytedance V1 Pro Text-to-Video entity for credits (no aspect-ratio in key).
     */
    public static function getBytedanceV1ProTextDurationResolutionEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'bytedance/v1-pro-text-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to granular Bytedance V1 Lite Image-to-Video entity for credits.
     */
    public static function getBytedanceV1LiteGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'bytedance/v1-lite-image-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to Bytedance V1 Lite Text-to-Video entity for credits (no aspect-ratio in key).
     */
    public static function getBytedanceV1LiteTextDurationResolutionEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'bytedance/v1-lite-text-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve resolution to granular Infinitalk From Audio entity for credits.
     */
    public static function getInfinitalkGranularEntity(string $resolution): ?EntityEnum
    {
        $value = 'infinitalk-from-audio-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve resolution to granular Wan 2.7 entity for credits.
     */
    public static function getWan27GranularEntity(string $feature, string $resolution): ?EntityEnum
    {
        if (! in_array($resolution, ['720p', '1080p'], true)) {
            return null;
        }

        return EntityEnum::tryFrom($feature . '-' . $resolution);
    }

    /**
     * Resolve duration + resolution to granular Gemini Omni Video entity for credits.
     */
    public static function getGeminiOmniVideoGranularEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $resolution = strtolower($resolution);
        if (! in_array($seconds, [4, 6, 8, 10], true) || ! in_array($resolution, ['720p', '1080p', '4k'], true)) {
            return null;
        }

        return EntityEnum::tryFrom('gemini-omni-video-' . $seconds . 's-' . $resolution);
    }

    /**
     * Kie.ai Wan 2.7 API model slug (resolution is passed in input).
     */
    public static function getWan27KieModel(string $feature): string
    {
        if (str_contains($feature, 'text-to-video')) {
            return 'wan/2-7-text-to-video';
        }

        if (str_contains($feature, 'image-to-video')) {
            return 'wan/2-7-image-to-video';
        }

        if (str_contains($feature, '2-7-r2v')) {
            return 'wan/2-7-r2v';
        }

        if (str_contains($feature, 'videoedit')) {
            return 'wan/2-7-videoedit';
        }

        return $feature;
    }

    /**
     * Resolve resolution to granular HappyHorse entity for credits.
     */
    public static function getHappyhorseGranularEntity(string $feature, string $resolution): ?EntityEnum
    {
        return EntityEnum::tryFrom(self::getHappyhorseFeatureBase($feature) . '-' . $resolution);
    }

    /**
     * Kie.ai HappyHorse API model slug (resolution is passed in input).
     */
    public static function getHappyhorseKieModel(string $feature): string
    {
        return self::getHappyhorseFeatureBase($feature);
    }

    private static function getHappyhorseFeatureBase(string $feature): string
    {
        if (str_contains($feature, 'reference-to-video')) {
            return 'happyhorse/reference-to-video';
        }
        if (str_contains($feature, 'video-edit')) {
            return 'happyhorse/video-edit';
        }
        if (str_contains($feature, 'image-to-video')) {
            return 'happyhorse/image-to-video';
        }

        return 'happyhorse/text-to-video';
    }

    /**
     * Resolve (duration + resolution) to Runway Text-to-Video entity for credits (no aspect-ratio in key).
     */
    public static function getRunwayTtvDurationResolutionEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'runway-text-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (duration + resolution) to Runway Image-to-Video entity for credits (no aspect-ratio in key).
     */
    public static function getRunwayItvDurationResolutionEntity(int $seconds, string $resolution): ?EntityEnum
    {
        $value = 'runway-image-to-video-' . $seconds . 's-' . $resolution;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Resolve (character_orientation + mode) to granular Kling 2.6 Motion Control entity for credits.
     * character_orientation: "image" | "video", mode: "720p" | "1080p".
     */
    public static function getKlingMotionControlGranularEntity(string $characterOrientation, string $mode): ?EntityEnum
    {
        $orientation = strtolower($characterOrientation) === 'video' ? 'video' : 'image';
        $res = in_array(strtolower($mode), ['1080p', '720p'], true) ? strtolower($mode) : '720p';
        $value = 'kling-2.6/motion-control-' . $orientation . '-' . $res;

        return EntityEnum::tryFrom($value);
    }

    /**
     * Build per-feature sub-options (resolution, aspect ratio, duration) for the Select Feature picker.
     * Returns [action][subModel][featureKey] => [ ['entityKey' => ..., 'subLabel' => ..., 'formPrefill' => [...]], ... ].
     * When sub-options exist, the picker shows one row per combination; selecting one sets the base feature and formPrefill.
     */
    public static function getFeatureSubOptions(array $models): array
    {
        $out = [];

        foreach (['sora-2' => [10, 15], 'sora-2-pro' => [10, 15], 'sora-2-pro-storyboard' => [10, 15, 25]] as $base => $durations) {
            if (! isset($models['sora']['subModels']['sora2']['features'][$base])) {
                continue;
            }
            $featureLabel = $models['sora']['subModels']['sora2']['features'][$base]['label'] ?? $base;
            $list = [];
            foreach ($durations as $sec) {
                $entityKey = $base . '-' . $sec . 's';
                $list[] = [
                    'entityKey'   => $entityKey,
                    'subLabel'    => $featureLabel . ' · ' . $sec . 's',
                    'formPrefill' => ['sora_seconds' => (string) $sec],
                ];
            }
            $out['sora']['sora2'][$base] = $list;
        }

        // Fal Sora 2 I2V (fal-ai/sora-2/image-to-video) – 4s/8s/12s at 720p
        if (isset($models['fal-sora']['subModels']['fal-sora']['features'][EntityEnum::FAL_SORA2_I2V_720_4S->value])) {
            $featureLabel = $models['fal-sora']['subModels']['fal-sora']['features'][EntityEnum::FAL_SORA2_I2V_720_4S->value]['label']
                ?? EntityEnum::FAL_SORA2_I2V_720_4S->label();

            $durations = [
                ['value' => '4', 'label' => '4s'],
                ['value' => '8', 'label' => '8s'],
                ['value' => '12', 'label' => '12s'],
            ];

            $list = [];
            foreach ($durations as $d) {
                $entity = self::getFalSoraI2VGranularEntity((int) $d['value'], '720p');
                if (! $entity) {
                    continue;
                }

                $list[] = [
                    'entityKey'   => $entity->value,
                    'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · 720p',
                    'formPrefill' => [
                        'fal_sora_duration'   => $d['value'],
                        'fal_sora_resolution' => '720p',
                        'fal_sora_aspect_ratio' => '16:9',
                    ],
                ];
            }

            $out['fal-sora']['fal-sora'][EntityEnum::FAL_SORA2_I2V_720_4S->value] = $list;
        }

        // Fal Sora 2 TTV (fal-ai/sora-2/text-to-video) – 4s/8s/12s at 720p
        if (isset($models['fal-sora']['subModels']['fal-sora-ttv']['features'][EntityEnum::FAL_SORA2_TTV_720_4S->value])) {
            $featureLabel = $models['fal-sora']['subModels']['fal-sora-ttv']['features'][EntityEnum::FAL_SORA2_TTV_720_4S->value]['label']
                ?? EntityEnum::FAL_SORA2_TTV_720_4S->label();

            $durations = [
                ['value' => '4', 'label' => '4s'],
                ['value' => '8', 'label' => '8s'],
                ['value' => '12', 'label' => '12s'],
            ];

            $list = [];
            foreach ($durations as $d) {
                $entity = self::getFalSoraTTVGranularEntity((int) $d['value'], '720p');
                if (! $entity) {
                    continue;
                }

                $list[] = [
                    'entityKey'   => $entity->value,
                    'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · 720p',
                    'formPrefill' => [
                        'fal_sora_ttv_duration'   => $d['value'],
                        'fal_sora_ttv_resolution' => '720p',
                        'fal_sora_ttv_aspect_ratio' => '16:9',
                    ],
                ];
            }

            $out['fal-sora']['fal-sora-ttv'][EntityEnum::FAL_SORA2_TTV_720_4S->value] = $list;
        }

        // Fal Sora 2 Pro I2V (fal-ai/sora-2/image-to-video/pro) – 4s/8s/12s × 720p/1080p
        if (isset($models['fal-sora']['subModels']['fal-sora-pro']['features'][EntityEnum::FAL_SORA2_PRO_I2V_720_4S->value])) {
            $featureLabel = $models['fal-sora']['subModels']['fal-sora-pro']['features'][EntityEnum::FAL_SORA2_PRO_I2V_720_4S->value]['label']
                ?? EntityEnum::FAL_SORA2_PRO_I2V_720_4S->label();

            $durations = [
                ['value' => '4', 'label' => '4s'],
                ['value' => '8', 'label' => '8s'],
                ['value' => '12', 'label' => '12s'],
            ];

            $resolutions = [
                ['value' => '720p', 'label' => '720p'],
                ['value' => '1080p', 'label' => '1080p'],
            ];

            $list = [];
            foreach ($durations as $d) {
                foreach ($resolutions as $r) {
                    $entity = self::getFalSoraProI2VGranularEntity((int) $d['value'], $r['value']);
                    if (! $entity) {
                        continue;
                    }

                    $list[] = [
                        'entityKey'   => $entity->value,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => [
                            'fal_sora_pro_duration'     => $d['value'],
                            'fal_sora_pro_resolution'   => $r['value'],
                            'fal_sora_pro_aspect_ratio' => '16:9',
                        ],
                    ];
                }
            }

            $out['fal-sora']['fal-sora-pro'][EntityEnum::FAL_SORA2_PRO_I2V_720_4S->value] = $list;
        }

        // Fal Sora 2 Pro TTV (fal-ai/sora-2/text-to-video/pro) – 4s/8s/12s × 720p/1080p
        if (isset($models['fal-sora']['subModels']['fal-sora-pro-ttv']['features'][EntityEnum::FAL_SORA2_PRO_TTV_720_4S->value])) {
            $featureLabel = $models['fal-sora']['subModels']['fal-sora-pro-ttv']['features'][EntityEnum::FAL_SORA2_PRO_TTV_720_4S->value]['label']
                ?? EntityEnum::FAL_SORA2_PRO_TTV_720_4S->label();

            $durations = [
                ['value' => '4', 'label' => '4s'],
                ['value' => '8', 'label' => '8s'],
                ['value' => '12', 'label' => '12s'],
            ];

            $resolutions = [
                ['value' => '720p', 'label' => '720p'],
                ['value' => '1080p', 'label' => '1080p'],
            ];

            $list = [];
            foreach ($durations as $d) {
                foreach ($resolutions as $r) {
                    $entity = self::getFalSoraProTTVGranularEntity((int) $d['value'], $r['value']);
                    if (! $entity) {
                        continue;
                    }

                    $list[] = [
                        'entityKey'   => $entity->value,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => [
                            'fal_sora_pro_ttv_duration'     => $d['value'],
                            'fal_sora_pro_ttv_resolution'   => $r['value'],
                            'fal_sora_pro_ttv_aspect_ratio' => '16:9',
                        ],
                    ];
                }
            }

            $out['fal-sora']['fal-sora-pro-ttv'][EntityEnum::FAL_SORA2_PRO_TTV_720_4S->value] = $list;
        }

        // VEO 3.1 Fast: three features; no aspect-ratio mapping in sub-models
        $veoFeatures = [
            EntityEnum::VEO_3_1_TEXT_TO_VIDEO_FAST->value,
            EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_FAST->value,
            EntityEnum::VEO_3_1_REFERENCE_TO_VIDEO_FAST->value,
        ];
        foreach ($veoFeatures as $feat) {
            if (! isset($models['veo']['subModels']['veo3.1']['features'][$feat])) {
                continue;
            }
            $featureLabel = $models['veo']['subModels']['veo3.1']['features'][$feat]['label'] ?? $feat;
            $out['veo']['veo3.1'][$feat] = [
                [
                    'entityKey'   => $feat,
                    'subLabel'    => $featureLabel,
                    'formPrefill' => [],
                ],
            ];
        }
        // VEO 3.1 Quality: text-to-video and image-to-video
        $veoQualityFeatures = [
            EntityEnum::VEO_3_1_TEXT_TO_VIDEO_QUALITY->value,
            EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_QUALITY->value,
        ];
        foreach ($veoQualityFeatures as $feat) {
            if (! isset($models['veo']['subModels']['veo3.1-quality']['features'][$feat])) {
                continue;
            }
            $featureLabel = $models['veo']['subModels']['veo3.1-quality']['features'][$feat]['label'] ?? $feat;
            $out['veo']['veo3.1-quality'][$feat] = [
                [
                    'entityKey'   => $feat,
                    'subLabel'    => $featureLabel,
                    'formPrefill' => [],
                ],
            ];
        }

        // Luma: credit by duration only (5s, 10s); UI shows duration-only sub-models (aspect chosen in form)
        $lumaDurations = [['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s']];
        $lumaBase = EntityEnum::LUMA_DREAM_MACHINE->value;
        if (isset($models['luma-dream-machine']['subModels']['luma-dream-machine']['features'][$lumaBase])) {
            $featureLabel = $models['luma-dream-machine']['subModels']['luma-dream-machine']['features'][$lumaBase]['label'] ?? $lumaBase;
            $list = [];
            foreach ($lumaDurations as $d) {
                $list[] = [
                    'entityKey'   => 'luma-dream-machine-' . $d['value'] . 's',
                    'subLabel'    => $featureLabel . ' · ' . $d['label'],
                    'formPrefill' => ['luma_duration' => $d['value']],
                ];
            }
            $out['luma-dream-machine']['luma-dream-machine'][$lumaBase] = $list;
        }

        // Luma Labs (Ray-2 / Ray-Flash-2): credit by model × resolution × duration
        $lumaLabsResolutions = [
            ['value' => '540p',  'label' => '540p'],
            ['value' => '720p',  'label' => '720p'],
            ['value' => '1080p', 'label' => '1080p'],
            ['value' => '4k',    'label' => '4K'],
        ];
        $lumaLabsDurations = [
            ['value' => '5s', 'label' => '5s'],
            ['value' => '9s', 'label' => '9s'],
        ];
        $lumaLabsFeatures = [
            EntityEnum::LUMA_RAY2->value        => ['subModel' => 'luma-ray2',      'prefix' => 'luma-ray2'],
            EntityEnum::LUMA_RAY_FLASH2->value  => ['subModel' => 'luma-ray-flash2', 'prefix' => 'luma-ray-flash2'],
        ];
        foreach ($lumaLabsFeatures as $feat => $meta) {
            if (! isset($models['luma-labs']['subModels'][$meta['subModel']]['features'][$feat])) {
                continue;
            }
            $featureLabel = $models['luma-labs']['subModels'][$meta['subModel']]['features'][$feat]['label'] ?? $feat;
            $list = [];
            foreach ($lumaLabsResolutions as $r) {
                foreach ($lumaLabsDurations as $d) {
                    $entityKey = $meta['prefix'] . '-' . $r['value'] . '-' . $d['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $r['label'] . ' · ' . $d['label'],
                        'formPrefill' => ['luma_resolution' => $r['value'], 'luma_duration' => $d['value']],
                    ];
                }
            }
            $out['luma-labs'][$meta['subModel']][$feat] = $list;
        }

        $wanDurations = [['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s'], ['value' => '15', 'label' => '15s']];
        $wanRes = [['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']];
        foreach ([EntityEnum::WAN_2_6_TEXT_TO_VIDEO->value, EntityEnum::WAN_2_6_IMAGE_TO_VIDEO->value] as $feat) {
            if (! isset($models['wan']['subModels']['wan']['features'][$feat])) {
                continue;
            }
            $featureLabel = $models['wan']['subModels']['wan']['features'][$feat]['label'] ?? $feat;
            $list = [];
            foreach ($wanDurations as $d) {
                foreach ($wanRes as $r) {
                    $entityKey = $feat . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['wan_duration' => $d['value'], 'wan_resolution' => $r['value']],
                    ];
                }
            }
            $out['wan']['wan'][$feat] = $list;
        }
        $wanV2V = EntityEnum::WAN_2_6_VIDEO_TO_VIDEO->value;
        if (isset($models['wan']['subModels']['wan']['features'][$wanV2V])) {
            $featureLabel = $models['wan']['subModels']['wan']['features'][$wanV2V]['label'] ?? $wanV2V;
            $list = [];
            foreach ([['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s']] as $d) {
                foreach ($wanRes as $r) {
                    $entityKey = $wanV2V . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['wan_duration' => $d['value'], 'wan_resolution' => $r['value']],
                    ];
                }
            }
            $out['wan']['wan'][$wanV2V] = $list;
        }

        $runwayDurations = [['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s']];
        $runwayRes = [['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']];
        foreach ([EntityEnum::RUNWAY_TEXT_TO_VIDEO->value, EntityEnum::RUNWAY_IMAGE_TO_VIDEO->value] as $feat) {
            if (! isset($models['runway']['subModels']['runway']['features'][$feat])) {
                continue;
            }
            $featureLabel = $models['runway']['subModels']['runway']['features'][$feat]['label'] ?? $feat;
            $list = [];
            foreach ($runwayDurations as $d) {
                foreach ($runwayRes as $r) {
                    // Runway API does not support 10s with 1080p
                    if ($d['value'] === '10' && $r['value'] === '1080p') {
                        continue;
                    }
                    $entityKey = $feat . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['runway_duration' => $d['value'], 'runway_resolution' => $r['value'], 'aspect_ratio' => '16:9'],
                    ];
                }
            }
            $out['runway']['runway'][$feat] = $list;
        }

        $infRes = [['value' => '480p', 'label' => '480p'], ['value' => '720p', 'label' => '720p']];
        $infBase = EntityEnum::INFINITALK_FROM_AUDIO->value;
        if (isset($models['infinitalk']['subModels']['infinitalk']['features'][$infBase])) {
            $list = [];
            foreach ($infRes as $r) {
                $list[] = [
                    'entityKey'   => $infBase . '-' . $r['value'],
                    'subLabel'    => __('From Audio') . ' · ' . $r['label'],
                    'formPrefill' => ['infinitalk_resolution' => $r['value']],
                ];
            }
            $out['infinitalk']['infinitalk'][$infBase] = $list;
        }

        $hhRes = [['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']];
        foreach ([
            EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO->value,
            EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO->value,
            EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO->value,
            EntityEnum::HAPPYHORSE_VIDEO_EDIT->value,
        ] as $hhBase) {
            if (! isset($models['happyhorse']['subModels']['happyhorse']['features'][$hhBase])) {
                continue;
            }
            $featureLabel = $models['happyhorse']['subModels']['happyhorse']['features'][$hhBase]['label'] ?? $hhBase;
            $list = [];
            foreach ($hhRes as $r) {
                $list[] = [
                    'entityKey'   => $hhBase . '-' . $r['value'],
                    'subLabel'    => $featureLabel . ' · ' . $r['label'],
                    'formPrefill' => ['happyhorse_resolution' => $r['value']],
                ];
            }
            $out['happyhorse']['happyhorse'][$hhBase] = $list;
        }

        $wan27Res = [['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']];
        foreach ([
            EntityEnum::WAN_2_7_TEXT_TO_VIDEO->value,
            EntityEnum::WAN_2_7_IMAGE_TO_VIDEO->value,
            EntityEnum::WAN_2_7_R2V->value,
            EntityEnum::WAN_2_7_VIDEO_EDIT->value,
        ] as $wan27Base) {
            if (! isset($models['wan-2-7']['subModels']['wan-2-7']['features'][$wan27Base])) {
                continue;
            }
            $featureLabel = $models['wan-2-7']['subModels']['wan-2-7']['features'][$wan27Base]['label'] ?? $wan27Base;
            $list = [];
            foreach ($wan27Res as $r) {
                $list[] = [
                    'entityKey'   => $wan27Base . '-' . $r['value'],
                    'subLabel'    => $featureLabel . ' · ' . $r['label'],
                    'formPrefill' => ['wan27_resolution' => $r['value']],
                ];
            }
            $out['wan-2-7']['wan-2-7'][$wan27Base] = $list;
        }

        $geminiOmniDurations = [['value' => '4', 'label' => '4s'], ['value' => '6', 'label' => '6s'], ['value' => '8', 'label' => '8s'], ['value' => '10', 'label' => '10s']];
        $geminiOmniRes = [['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p'], ['value' => '4k', 'label' => '4k']];
        $geminiOmniFeat = EntityEnum::GEMINI_OMNI_VIDEO->value;
        if (isset($models['gemini-omni']['subModels']['gemini-omni']['features'][$geminiOmniFeat])) {
            $featureLabel = $models['gemini-omni']['subModels']['gemini-omni']['features'][$geminiOmniFeat]['label'] ?? $geminiOmniFeat;
            $list = [];
            foreach ($geminiOmniDurations as $d) {
                foreach ($geminiOmniRes as $r) {
                    $entityKey = $geminiOmniFeat . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => [
                            'gemini_omni_duration'   => $d['value'],
                            'gemini_omni_resolution' => $r['value'],
                        ],
                    ];
                }
            }
            $out['gemini-omni']['gemini-omni'][$geminiOmniFeat] = $list;
        }

        // Kling 2.5 Turbo: credit by duration + mode only; UI shows duration + mode only (aspect chosen in form)
        $klingDurations = [['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s']];
        $klingModes = [['value' => 'std', 'label' => 'Std'], ['value' => 'pro', 'label' => 'Pro']];
        foreach ([EntityEnum::KLING_2_5_TURBO_PRO_TTV->value, EntityEnum::KLING_2_5_TURBO_PRO_ITV->value] as $klingFeat) {
            if (! isset($models['kling']['subModels']['kling-v2.5']['features'][$klingFeat])) {
                continue;
            }
            $featureLabel = $models['kling']['subModels']['kling-v2.5']['features'][$klingFeat]['label'] ?? $klingFeat;
            $list = [];
            foreach ($klingDurations as $d) {
                foreach ($klingModes as $mode) {
                    $list[] = [
                        'entityKey'   => $klingFeat . '-' . $d['value'] . 's-' . $mode['value'],
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $mode['label'],
                        'formPrefill' => ['kling25turbo_duration' => $d['value'], 'kling_mode' => $mode['value'], 'aspect_ratio' => '16:9'],
                    ];
                }
            }
            $out['kling']['kling-v2.5'][$klingFeat] = $list;
        }

        // Kling 2.6 Motion Control: image/video × 720p/1080p
        $klingMcBase = EntityEnum::KLING_26_MOTION_CONTROL->value;
        if (isset($models['kling-motion-control']['subModels']['kling-2.6-motion-control']['features'][$klingMcBase])) {
            $featureLabel = $models['kling-motion-control']['subModels']['kling-2.6-motion-control']['features'][$klingMcBase]['label'] ?? $klingMcBase;
            $list = [];
            foreach ([['value' => 'image', 'label' => 'Image'], ['value' => 'video', 'label' => 'Video']] as $orient) {
                foreach ([['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']] as $res) {
                    $entityKey = $klingMcBase . '-' . $orient['value'] . '-' . $res['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $orient['label'] . ' · ' . $res['label'],
                        'formPrefill' => ['character_orientation' => $orient['value'], 'kling26_mode' => $res['value']],
                    ];
                }
            }
            $out['kling-motion-control']['kling-2.6-motion-control'][$klingMcBase] = $list;
        }

        // Bytedance V1 Pro Image-to-Video: 5s/10s × 480p/720p/1080p
        $bdRes = [['value' => '480p', 'label' => '480p'], ['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']];
        $bdDuration = [['value' => '5', 'label' => '5s'], ['value' => '10', 'label' => '10s']];
        $bdProI2V = EntityEnum::BYTEDANCE_V1_PRO_IMAGE_TO_VIDEO->value;
        if (isset($models['bytedance-v1-pro']['subModels']['bytedance-v1-pro']['features'][$bdProI2V])) {
            $featureLabel = $models['bytedance-v1-pro']['subModels']['bytedance-v1-pro']['features'][$bdProI2V]['label'] ?? $bdProI2V;
            $list = [];
            foreach ($bdDuration as $d) {
                foreach ($bdRes as $r) {
                    $entityKey = $bdProI2V . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['bytedance_duration' => $d['value'], 'bytedance_resolution' => $r['value']],
                    ];
                }
            }
            $out['bytedance-v1-pro']['bytedance-v1-pro'][$bdProI2V] = $list;
        }

        // Bytedance V1 Pro Text-to-Video: 5s/10s × 480p/720p/1080p (credit key = duration + resolution only; aspect ratio for UI/API only)
        $bdProTTV = EntityEnum::BYTEDANCE_V1_PRO_TEXT_TO_VIDEO->value;
        if (isset($models['bytedance-v1-pro']['subModels']['bytedance-v1-pro']['features'][$bdProTTV])) {
            $featureLabel = $models['bytedance-v1-pro']['subModels']['bytedance-v1-pro']['features'][$bdProTTV]['label'] ?? $bdProTTV;
            $list = [];
            foreach ($bdDuration as $d) {
                foreach ($bdRes as $r) {
                    $entityKey = $bdProTTV . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['bytedance_duration' => $d['value'], 'bytedance_resolution' => $r['value'], 'bytedance_aspect_ratio' => '16:9'],
                    ];
                }
            }
            $out['bytedance-v1-pro']['bytedance-v1-pro'][$bdProTTV] = $list;
        }

        // Bytedance V1 Pro Fast Image-to-Video: 5s/10s × 720p/1080p (480p removed)
        $bdFastI2V = EntityEnum::BYTEDANCE_V1_PRO_FAST_IMAGE_TO_VIDEO->value;
        if (isset($models['bytedance-v1-pro-fast']['subModels']['bytedance-v1-pro-fast']['features'][$bdFastI2V])) {
            $featureLabel = $models['bytedance-v1-pro-fast']['subModels']['bytedance-v1-pro-fast']['features'][$bdFastI2V]['label'] ?? $bdFastI2V;
            $list = [];
            foreach ($bdDuration as $d) {
                // Only 720p and 1080p resolutions for the Fast variant
                foreach ([['value' => '720p', 'label' => '720p'], ['value' => '1080p', 'label' => '1080p']] as $r) {
                    $entityKey = $bdFastI2V . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['bytedance_fast_duration' => $d['value'], 'bytedance_fast_resolution' => $r['value']],
                    ];
                }
            }
            $out['bytedance-v1-pro-fast']['bytedance-v1-pro-fast'][$bdFastI2V] = $list;
        }

        // Bytedance V1 Lite Image-to-Video: 5s/10s × 480p/720p/1080p
        $bdLiteI2V = EntityEnum::BYTEDANCE_V1_LITE_IMAGE_TO_VIDEO->value;
        if (isset($models['bytedance-v1-lite']['subModels']['bytedance-v1-lite']['features'][$bdLiteI2V])) {
            $featureLabel = $models['bytedance-v1-lite']['subModels']['bytedance-v1-lite']['features'][$bdLiteI2V]['label'] ?? $bdLiteI2V;
            $list = [];
            foreach ($bdDuration as $d) {
                foreach ($bdRes as $r) {
                    $entityKey = $bdLiteI2V . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['bytedance_lite_duration' => $d['value'], 'bytedance_lite_resolution' => $r['value']],
                    ];
                }
            }
            $out['bytedance-v1-lite']['bytedance-v1-lite'][$bdLiteI2V] = $list;
        }

        // Bytedance V1 Lite Text-to-Video: 5s/10s × 480p/720p/1080p (credit key = duration + resolution only; aspect ratio for UI/API only)
        $bdLiteTTV = EntityEnum::BYTEDANCE_V1_LITE_TEXT_TO_VIDEO->value;
        if (isset($models['bytedance-v1-lite']['subModels']['bytedance-v1-lite']['features'][$bdLiteTTV])) {
            $featureLabel = $models['bytedance-v1-lite']['subModels']['bytedance-v1-lite']['features'][$bdLiteTTV]['label'] ?? $bdLiteTTV;
            $list = [];
            foreach ($bdDuration as $d) {
                foreach ($bdRes as $r) {
                    $entityKey = $bdLiteTTV . '-' . $d['value'] . 's-' . $r['value'];
                    $list[] = [
                        'entityKey'   => $entityKey,
                        'subLabel'    => $featureLabel . ' · ' . $d['label'] . ' · ' . $r['label'],
                        'formPrefill' => ['bytedance_lite_duration' => $d['value'], 'bytedance_lite_resolution' => $r['value'], 'bytedance_lite_aspect_ratio' => '16:9'],
                    ];
                }
            }
            $out['bytedance-v1-lite']['bytedance-v1-lite'][$bdLiteTTV] = $list;
        }

        return $out;
    }

    public static function getConfig(): array
    {
        return [
            // 'sora' => [
            //     'label'     => __('Generate video with Sora'),
            //     'isActive'  => setting('sora_active', 1) == 1,
            //     'subModels' => [
            //         'sora2' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::SORA_2->value => [
            //                     'label'  => EntityEnum::SORA_2->label(),
            //                     'inputs' => [
            //                         self::promptInput(),
            //                         self::imageUpload(null, 'image_url', __('Upload Image (Optional)'), false),
            //                         self::selectInput('sora_seconds', __('Duration'), [
            //                             ['value' => '10', 'label' => '10 seconds'],
            //                             ['value' => '15', 'label' => '15 seconds'],
            //                         ], '10', __('Select video duration (10 or 15 seconds).')),
            //                         self::selectInput('sora_size', __('Aspect Ratio'), [
            //                             ['value' => '720x1280', 'label' => 'Portrait (720×1280)'],
            //                             ['value' => '1280x720', 'label' => 'Landscape (1280×720)'],
            //                             ['value' => '1024x1792', 'label' => 'Portrait (1024×1792)'],
            //                             ['value' => '1792x1024', 'label' => 'Landscape (1792×1024)'],
            //                         ], '720x1280', __('Select video aspect ratio.')),
            //                         // self::selectInput('remove_watermark', __('Remove Watermark'), [
            //                         //     ['value' => '0', 'label' => __('No')],
            //                         //     ['value' => '1', 'label' => __('Yes')],
            //                         // ], '0', __('Remove watermark from the generated video.')),
            //                     ],
            //                 ],
            //                 EntityEnum::SORA_2_PRO->value => [
            //                     'label'  => EntityEnum::SORA_2_PRO->label(),
            //                     'inputs' => [
            //                         self::promptInput(),
            //                         self::imageUpload(null, 'image_url', __('Upload Image (Optional)'), false),
            //                         self::selectInput('sora_seconds', __('Duration'), [
            //                             ['value' => '10', 'label' => '10 seconds'],
            //                             ['value' => '15', 'label' => '15 seconds'],
            //                         ], '10', __('Select video duration (10 or 15 seconds).')),
            //                         self::selectInput('sora_size', __('Aspect Ratio'), [
            //                             ['value' => '720x1280', 'label' => 'Portrait (720×1280)'],
            //                             ['value' => '1280x720', 'label' => 'Landscape (1280×720)'],
            //                             ['value' => '1024x1792', 'label' => 'Portrait (1024×1792)'],
            //                             ['value' => '1792x1024', 'label' => 'Landscape (1792×1024)'],
            //                         ], '720x1280', __('Select video aspect ratio.')),
            //                         self::selectInput('sora_size_quality', __('Quality'), [
            //                             ['value' => 'standard', 'label' => 'Standard (720p)'],
            //                             ['value' => 'high', 'label' => 'High (1080p)'],
            //                         ], 'standard', __('Select video quality.')),
            //                         self::selectInput('remove_watermark', __('Remove Watermark'), [
            //                             ['value' => '0', 'label' => __('No')],
            //                             ['value' => '1', 'label' => __('Yes')],
            //                         ], '0', __('Remove watermark from the generated video.')),
            //                     ],
            //                 ],
            //                 EntityEnum::SORA_2_PRO_STORYBOARD->value => [
            //                     'label'  => EntityEnum::SORA_2_PRO_STORYBOARD->label(),
            //                     'inputs' => [
            //                         self::promptInput('Storyboard Description', 'Describe your storyboard (optional if using shots below). Use new lines or "---" to separate multiple scenes.', 4, false),
            //                         self::shotsInput('shots', __('Shots'), __('Add multiple scenes with descriptions and durations. If provided, shots will be used instead of the storyboard description above.')),
            //                         self::imageUpload(null, 'image_url', __('Upload Storyboard Images '), false),
            //                         self::selectInput('sora_seconds', __('Duration (n_frames)'), [
            //                             ['value' => '10', 'label' => '10 seconds'],
            //                             ['value' => '15', 'label' => '15 seconds'],
            //                             ['value' => '25', 'label' => '25 seconds'],
            //                         ], '15', __('Total video duration. Sum of all shot durations must not exceed this value.')),
            //                         self::selectInput('sora_size', __('Aspect Ratio'), [
            //                             ['value' => '720x1280', 'label' => 'Portrait (720×1280)'],
            //                             ['value' => '1280x720', 'label' => 'Landscape (1280×720)'],
            //                             ['value' => '1024x1792', 'label' => 'Portrait (1024×1792)'],
            //                             ['value' => '1792x1024', 'label' => 'Landscape (1792×1024)'],
            //                         ], '720x1280', __('Select video aspect ratio.')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            // 'fal-sora' => [
            //     'label'     => __('Generate video with Sora 2'),
            //     'isActive'  => true,
            //     'subModels' => [
            //         // Image to Video
            //         'fal-sora' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::FAL_SORA2_I2V_720_4S->value => [
            //                     'label'  => __('Sora 2 · Image to Video'),
            //                     'inputs' => [
            //                         self::promptInput('Video description*', __('The text prompt describing the video you want to generate.'), 4, true),
            //                         self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('The URL of the image to use as the first frame.')),
            //                         self::selectInput('fal_sora_duration', __('Duration'), [
            //                             ['value' => '4', 'label' => '4 seconds'],
            //                             ['value' => '8', 'label' => '8 seconds'],
            //                             ['value' => '12', 'label' => '12 seconds'],
            //                         ], '4', __('Duration of the generated video in seconds.')),
            //                         self::selectInput('fal_sora_resolution', __('Resolution'), [
            //                             ['value' => '720p', 'label' => '720p'],
            //                         ], '720p', __('The resolution of the generated video.')),
            //                         self::selectInput('fal_sora_aspect_ratio', __('Aspect Ratio'), [
            //                             ['value' => '16:9', 'label' => '16:9'],
            //                             ['value' => '9:16', 'label' => '9:16'],
            //                         ], '16:9', __('The aspect ratio of the generated video.')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //         // Text to Video
            //         'fal-sora-ttv' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::FAL_SORA2_TTV_720_4S->value => [
            //                     'label'  => __('Sora 2 · Text to Video'),
            //                     'inputs' => [
            //                         self::promptInput('Video description*', __('The text prompt describing the video you want to generate.'), 4, true),
            //                         self::selectInput('fal_sora_ttv_duration', __('Duration'), [
            //                             ['value' => '4', 'label' => '4 seconds'],
            //                             ['value' => '8', 'label' => '8 seconds'],
            //                             ['value' => '12', 'label' => '12 seconds'],
            //                         ], '4', __('Duration of the generated video in seconds.')),
            //                         self::selectInput('fal_sora_ttv_resolution', __('Resolution'), [
            //                             ['value' => '720p', 'label' => '720p'],
            //                         ], '720p', __('The resolution of the generated video.')),
            //                         self::selectInput('fal_sora_ttv_aspect_ratio', __('Aspect Ratio'), [
            //                             ['value' => '16:9', 'label' => '16:9'],
            //                             ['value' => '9:16', 'label' => '9:16'],
            //                         ], '16:9', __('The aspect ratio of the generated video.')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //         // Pro Text to Video
            //         'fal-sora-pro-ttv' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::FAL_SORA2_PRO_TTV_720_4S->value => [
            //                     'label'  => __('Sora 2 Pro · Text to Video'),
            //                     'inputs' => [
            //                         self::promptInput('Video description*', __('The text prompt describing the video you want to generate.'), 4, true),
            //                         self::selectInput('fal_sora_pro_ttv_duration', __('Duration'), [
            //                             ['value' => '4', 'label' => '4 seconds'],
            //                             ['value' => '8', 'label' => '8 seconds'],
            //                             ['value' => '12', 'label' => '12 seconds'],
            //                         ], '4', __('Duration of the generated video in seconds.')),
            //                         self::selectInput('fal_sora_pro_ttv_resolution', __('Resolution'), [
            //                             ['value' => '720p', 'label' => '720p'],
            //                             ['value' => '1080p', 'label' => '1080p'],
            //                         ], '720p', __('The resolution of the generated video.')),
            //                         self::selectInput('fal_sora_pro_ttv_aspect_ratio', __('Aspect Ratio'), [
            //                             ['value' => '16:9', 'label' => '16:9'],
            //                             ['value' => '9:16', 'label' => '9:16'],
            //                         ], '16:9', __('The aspect ratio of the generated video.')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //         // Pro Image to Video
            //         'fal-sora-pro' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::FAL_SORA2_PRO_I2V_720_4S->value => [
            //                     'label'  => __('Sora 2 Pro · Image to Video'),
            //                     'inputs' => [
            //                         self::promptInput('Video description*', __('The text prompt describing the video you want to generate.'), 4, true),
            //                         self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('The URL of the image to use as the first frame.')),
            //                         self::selectInput('fal_sora_pro_duration', __('Duration'), [
            //                             ['value' => '4', 'label' => '4 seconds'],
            //                             ['value' => '8', 'label' => '8 seconds'],
            //                             ['value' => '12', 'label' => '12 seconds'],
            //                         ], '4', __('Duration of the generated video in seconds.')),
            //                         self::selectInput('fal_sora_pro_resolution', __('Resolution'), [
            //                             ['value' => '720p', 'label' => '720p'],
            //                             ['value' => '1080p', 'label' => '1080p'],
            //                         ], '720p', __('The resolution of the generated video.')),
            //                         self::selectInput('fal_sora_pro_aspect_ratio', __('Aspect Ratio'), [
            //                             ['value' => '16:9', 'label' => '16:9'],
            //                             ['value' => '9:16', 'label' => '9:16'],
            //                         ], '16:9', __('The aspect ratio of the generated video.')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            'veo' => [
                'label'     => __('Generate video with Google VEO 3.1'),
                'isActive'  => true,
                'subModels' => [
                    'veo3.1' => [
                        'isActive' => true,
                        'features' => [
                            // Parent features (previous UI); granular entity resolved from feature + aspect_ratio in backend
                            EntityEnum::VEO_3_1_TEXT_TO_VIDEO_FAST->value => [
                                'label'  => EntityEnum::VEO_3_1_TEXT_TO_VIDEO_FAST->label(),
                                'inputs' => [
                                    self::promptInput('Prompt'),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Select video aspect ratio.')),
                                ],
                            ],
                            EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_FAST->value => [
                                'label'  => EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_FAST->label(),
                                'inputs' => [
                                    self::imageUpload(null, 'first_frame_url', __('Upload First Frame Image'), true),
                                    self::imageUpload(null, 'last_frame_url', __('Upload Last Frame Image'), true),
                                    self::promptInput('Motion Description', 'Describe how the image should animate...', 3),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Select video aspect ratio.')),
                                ],
                            ],
                            EntityEnum::VEO_3_1_REFERENCE_TO_VIDEO_FAST->value => [
                                'label'  => EntityEnum::VEO_3_1_REFERENCE_TO_VIDEO_FAST->label(),
                                'inputs' => [
                                    self::imageUpload(null, 'reference_image_1_url', __('Reference Image 1 (of 3) (Required)'), true, __('First of three reference images for video generation. This one is required.')),
                                    self::imageUpload(null, 'reference_image_2_url', __('Reference Image 2 (of 3) (Optional)'), false, __('Second of three reference images (optional).')),
                                    self::imageUpload(null, 'reference_image_3_url', __('Reference Image 3 (of 3) (Optional)'), false, __('Third of three reference images (optional).')),
                                    self::promptInput('Motion Description', 'Describe the motion or story across the reference images...', 3),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Select video aspect ratio.')),
                                ],
                            ],
                        ],
                    ],
                    'veo3.1-quality' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::VEO_3_1_TEXT_TO_VIDEO_QUALITY->value => [
                                'label'  => EntityEnum::VEO_3_1_TEXT_TO_VIDEO_QUALITY->label(),
                                'inputs' => [
                                    self::promptInput('Prompt'),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Select video aspect ratio.')),
                                ],
                            ],
                            EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_QUALITY->value => [
                                'label'  => EntityEnum::VEO_3_1_IMAGE_TO_VIDEO_QUALITY->label(),
                                'inputs' => [
                                    self::imageUpload(null, 'first_frame_url', __('Upload First Frame Image'), true),
                                    self::imageUpload(null, 'last_frame_url', __('Upload Last Frame Image'), true),
                                    self::promptInput('Motion Description', 'Describe how the image should animate...', 3),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Select video aspect ratio.')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            // 'luma-dream-machine' => [
            //     'label'     => __('Generate video with Luma Dream Machine'),
            //     'isActive'  => true,
            //     'subModels' => [
            //         'luma-dream-machine' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::LUMA_DREAM_MACHINE->value => [
            //                     'label'  => EntityEnum::LUMA_DREAM_MACHINE->label(),
            //                     'inputs' => [
            //                         self::promptInput('Dream Prompt', 'Describe your dream video...'),
            //                         self::framesInput('luma_frames', __('Key Frames (Optional)'), __('Add key frames (frame0, frame1, etc.) for image-to-video generation. Leave empty for text-to-video.')),
            //                         self::selectInput('luma_model_name', __('Model Name'), [
            //                             ['value' => 'ray-v2', 'label' => 'Ray v2'],
            //                         ], 'ray-v2', __('Select the model version.'), false),
            //                         self::selectInput('luma_duration', __('Duration'), [
            //                             ['value' => '5', 'label' => '5 seconds'],
            //                             ['value' => '10', 'label' => '10 seconds'],
            //                         ], '5', __('Select video duration. 10 seconds is only available for Ray v2 model in text-to-video mode (without frames). Ray v1 only supports 5 seconds.'), false),
            //                         self::selectInput('luma_aspect_ratio', __('Aspect Ratio'), [
            //                             ['value' => '9:16', 'label' => '9:16 (Portrait)'],
            //                             ['value' => '3:4', 'label' => '3:4 (Portrait)'],
            //                             ['value' => '1:1', 'label' => '1:1 (Square)'],
            //                             ['value' => '4:3', 'label' => '4:3 (Landscape)'],
            //                             ['value' => '16:9', 'label' => '16:9 (Landscape)'],
            //                             ['value' => '21:9', 'label' => '21:9 (Ultra Wide)'],
            //                         ], '16:9', __('Select video aspect ratio.'), false),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            'luma-labs' => [
                'label'     => __('Generate video with Luma Dream Machine'),
                'isActive'  => true,
                'subModels' => [
                    'luma-ray2' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::LUMA_RAY2->value => [
                                'label'  => __('Ray-2'),
                                'inputs' => [
                                    self::promptInput(__('Video prompt*'), __('A serene lake surrounded by mountains at golden hour, gentle mist on the water'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Start Frame (Optional)'), false, __('Optional image as the starting frame (image-to-video).')),
                                    self::imageUpload(null, 'image_tail_url', __('End Frame (Optional)'), false, __('Optional image as the ending frame.')),
                                    self::selectInput('luma_resolution', __('Resolution'), [
                                        ['value' => '540p',  'label' => '540p'],
                                        ['value' => '720p',  'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                        ['value' => '4k',    'label' => '4K'],
                                    ], '540p', __('The resolution of the generation.')),
                                    self::selectInput('luma_duration', __('Duration'), [
                                        ['value' => '5s', 'label' => '5 seconds'],
                                        ['value' => '9s', 'label' => '9 seconds'],
                                    ], '5s', __('The duration of the generation.')),
                                    self::selectInput('luma_aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9',  'label' => '16:9'],
                                        ['value' => '9:16',  'label' => '9:16'],
                                        ['value' => '1:1',   'label' => '1:1'],
                                        ['value' => '4:3',   'label' => '4:3'],
                                        ['value' => '3:4',   'label' => '3:4'],
                                        ['value' => '21:9',  'label' => '21:9'],
                                        ['value' => '9:21',  'label' => '9:21'],
                                    ], '16:9', __('The aspect ratio of the generation.')),
                                    self::selectInput('luma_labs_audio', __('AI audio'), [
                                        ['value' => '0', 'label' => __('Disabled')],
                                        ['value' => '1', 'label' => __('Enabled — adds extra video credits (see note below)')],
                                    ], '0', __('If enabled, we add an extra cost of :credits video credits.', ['credits' => AiVideoProController::lumaLabsAudioExtraVideoCredits()]), false),
                                    array_merge(self::textareaInput('luma_labs_audio_prompt', __('Audio description'), __('Describe the sound, music, or dialogue. Include the language explicitly (e.g. “Urdu narration: …”). Required when AI audio is enabled.'), 2, false), ['show_if' => 'luma_labs_audio']),
                                    array_merge(self::textareaInput('luma_labs_audio_negative_prompt', __('Audio negative prompt (optional)'), __('What to avoid in the generated audio.'), 2, false), ['show_if' => 'luma_labs_audio']),
                                ],
                            ],
                        ],
                    ],
                    'luma-ray-flash2' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::LUMA_RAY_FLASH2->value => [
                                'label'  => __('Ray-Flash-2'),
                                'inputs' => [
                                    self::promptInput(__('Video prompt*'), __('A serene lake surrounded by mountains at golden hour, gentle mist on the water'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Start Frame (Optional)'), false, __('Optional image as the starting frame (image-to-video).')),
                                    self::imageUpload(null, 'image_tail_url', __('End Frame (Optional)'), false, __('Optional image as the ending frame.')),
                                    self::selectInput('luma_resolution', __('Resolution'), [
                                        ['value' => '540p',  'label' => '540p'],
                                        ['value' => '720p',  'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                        ['value' => '4k',    'label' => '4K'],
                                    ], '540p', __('The resolution of the generation.')),
                                    self::selectInput('luma_duration', __('Duration'), [
                                        ['value' => '5s', 'label' => '5 seconds'],
                                        ['value' => '9s', 'label' => '9 seconds'],
                                    ], '5s', __('The duration of the generation.')),
                                    self::selectInput('luma_aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9',  'label' => '16:9'],
                                        ['value' => '9:16',  'label' => '9:16'],
                                        ['value' => '1:1',   'label' => '1:1'],
                                        ['value' => '4:3',   'label' => '4:3'],
                                        ['value' => '3:4',   'label' => '3:4'],
                                        ['value' => '21:9',  'label' => '21:9'],
                                        ['value' => '9:21',  'label' => '9:21'],
                                    ], '16:9', __('The aspect ratio of the generation.')),
                                    self::selectInput('luma_labs_audio', __('AI audio'), [
                                        ['value' => '0', 'label' => __('Disabled')],
                                        ['value' => '1', 'label' => __('Enabled — adds extra video credits (see note below)')],
                                    ], '0', __('If enabled, we add an extra cost of :credits video credits.', ['credits' => AiVideoProController::lumaLabsAudioExtraVideoCredits()]), false),
                                    array_merge(self::textareaInput('luma_labs_audio_prompt', __('Audio description'), __('Describe the sound, music, or dialogue. Include the language explicitly (e.g. “Urdu narration: …”). Required when AI audio is enabled.'), 2, false), ['show_if' => 'luma_labs_audio']),
                                    array_merge(self::textareaInput('luma_labs_audio_negative_prompt', __('Audio negative prompt (optional)'), __('What to avoid in the generated audio.'), 2, false), ['show_if' => 'luma_labs_audio']),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'wan' => [
                'label'     => __('Generate video with Wan 2.6'),
                'isActive'  => true,
                'subModels' => [
                    'wan' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::WAN_2_6_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::WAN_2_6_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video Description*', __('Text prompts for video generation. Supports both Chinese and English, with a minimum of 1 characters and a maximum of 5,000 characters.'), 4, true),
                                    self::selectInput('wan_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5 seconds'],
                                        ['value' => '10', 'label' => '10 seconds'],
                                        ['value' => '15', 'label' => '15 seconds'],
                                    ], '5', __('The duration of the generated video in seconds.')),
                                    self::selectInput('wan_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Video resolution tier.')),
                                ],
                            ],
                            EntityEnum::WAN_2_6_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::WAN_2_6_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video Description*', __('Text prompts for video generation. Supports both Chinese and English, with a minimum of 2 characters and a maximum of 5,000 characters..'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Upload Image*'), true, __('A list of image URLs. All images must be at least 256x256px.')),
                                    self::selectInput('wan_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5 seconds'],
                                        ['value' => '10', 'label' => '10 seconds'],
                                        ['value' => '15', 'label' => '15 seconds'],
                                    ], '5', __('The duration of the generated video in seconds.')),
                                    self::selectInput('wan_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Video resolution tier.')),
                                ],
                            ],
                            EntityEnum::WAN_2_6_VIDEO_TO_VIDEO->value => [
                                'label'  => EntityEnum::WAN_2_6_VIDEO_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video Description*', __('Text prompts for video generation. Supports both Chinese and English, with a minimum of 2 characters and a maximum of 5,000 characters..'), 4, true),
                                    self::videoUpload('wan_video_1', __('Video 1 (required)'), true, __('The URL of the image used to generate video.')),
                                    self::videoUpload('wan_video_2', __('Video 2 (optional)'), false, __('The URL of the image used to generate video.')),
                                    self::videoUpload('wan_video_3', __('Video 3 (optional)'), false, __('The URL of the image used to generate video.')),
                                    self::selectInput('wan_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5 seconds'],
                                        ['value' => '10', 'label' => '10 seconds'],
                                    ], '5', __('The duration of the generated video in seconds.')),
                                    self::selectInput('wan_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Video resolution tier.')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'wan-2-7' => [
                'label'     => __('Generate video with Wan 2.7'),
                'isActive'  => true,
                'subModels' => [
                    'wan-2-7' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::WAN_2_7_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::WAN_2_7_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Prompt', __('The positive prompt for the generation. Max 5,000 characters.'), 5, true),
                                    self::textareaInput('wan27_negative_prompt', __('Negative prompt'), __('The negative prompt for the generation. Max 500 characters.'), 2, false),
                                    self::audioUpload(
                                        'wan27_audio_url',
                                        __('Audio (optional)'),
                                        false,
                                        __('Optional audio for the generation. Supported formats: MPEG, WAV, X-WAV, AAC, MP4, OGG. Maximum file size: 50MB.'),
                                        ['mpeg', 'mpg', 'mp3', 'wav', 'aac', 'm4a', 'mp4', 'ogg', 'oga'],
                                        51200,
                                        'audio/mpeg,audio/wav,audio/x-wav,audio/aac,audio/mp4,audio/ogg,.mp3,.wav,.aac,.mp4,.ogg,.mpeg,.mpg,.m4a,.oga'
                                    ),
                                    self::selectInput('wan27_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('The resolution of output.'), true),
                                    self::selectInput('wan27_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9', __('The ratio of output.')),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'wan27_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 2,
                                        'max'      => 15,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Total duration of output in seconds (2–15).'),
                                    ],
                                    self::numberInput(
                                        'wan27_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        '0',
                                        __('Random seed. Range: [0, 2147483647].'),
                                        false,
                                        false
                                    ),
                                    self::checkboxInput('wan27_watermark', __('Watermark'), false, __('Whether to enable the watermark.')),
                                ],
                            ],
                            EntityEnum::WAN_2_7_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::WAN_2_7_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Prompt', __('The positive prompt for the generation. Max 5,000 characters.'), 5, true),
                                    self::textareaInput('wan27_negative_prompt', __('Negative prompt'), __('The negative prompt for the generation. Max 500 characters.'), 2, false),
                                    self::imageUpload(10, 'wan27_first_frame_url', __('First Frame'), false, __('The first frame of output. JPG/PNG/WEBP, max 10MB.')),
                                    self::imageUpload(10, 'wan27_last_frame_url', __('Last Frame'), false, __('The last frame of output. JPG/PNG/WEBP, max 10MB.')),
                                    self::videoUpload(
                                        'wan27_first_clip_url',
                                        __('First Clip'),
                                        false,
                                        __('Video clip for continuation. MP4, MOV, or MKV. Maximum 30MB.'),
                                        ['mp4', 'mov', 'mkv'],
                                        30720,
                                        'video/mp4,video/quicktime,video/x-matroska,.mp4,.mov,.mkv'
                                    ),
                                    self::audioUpload(
                                        'wan27_driving_audio_url',
                                        __('Driving Audio (optional)'),
                                        false,
                                        __('Audio URL for the generation. Supported formats: MPEG, WAV, X-WAV, AAC, MP4, OGG. Maximum file size: 50MB.'),
                                        ['mpeg', 'mpg', 'mp3', 'wav', 'aac', 'm4a', 'mp4', 'ogg', 'oga'],
                                        51200,
                                        'audio/mpeg,audio/wav,audio/x-wav,audio/aac,audio/mp4,audio/ogg,.mp3,.wav,.aac,.mp4,.ogg,.mpeg,.mpg,.m4a,.oga'
                                    ),
                                    self::selectInput('wan27_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('The resolution of output.'), true),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'wan27_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 2,
                                        'max'      => 15,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Total duration of output in seconds (2–15).'),
                                    ],
                                    self::numberInput(
                                        'wan27_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        '0',
                                        __('Random seed. Range: [0, 2147483647].'),
                                        false,
                                        false
                                    ),
                                    self::checkboxInput('wan27_watermark', __('Watermark'), false, __('Whether to enable the watermark.')),
                                ],
                            ],
                            EntityEnum::WAN_2_7_R2V->value => [
                                'label'  => EntityEnum::WAN_2_7_R2V->label(),
                                'inputs' => [
                                    self::promptInput('Prompt', __('The positive prompt for the generation. Max 5,000 characters.'), 5, true),
                                    self::textareaInput('wan27_negative_prompt', __('Negative prompt'), __('The negative prompt for the generation. Max 500 characters.'), 2, false),
                                    [
                                        'type'      => 'file',
                                        'name'      => 'wan27_reference_image',
                                        'label'     => __('Reference Images'),
                                        'accept'    => 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp',
                                        'required'  => false,
                                        'multiple'  => true,
                                        'max_count' => 5,
                                        'max_size'  => 10240,
                                        'tooltip'   => __('Reference image URLs. At least one reference image or reference video is required. Combined total cannot exceed 5. JPEG, PNG, or WEBP. Max 10MB each.'),
                                    ],
                                    [
                                        'type'      => 'file',
                                        'name'      => 'wan27_reference_video',
                                        'label'     => __('Reference Videos'),
                                        'accept'    => 'video/mp4,video/quicktime,video/x-matroska,.mp4,.mov,.mkv',
                                        'required'  => false,
                                        'multiple'  => true,
                                        'max_count' => 5,
                                        'mimes'     => ['mp4', 'mov', 'mkv'],
                                        'max_size'  => 30720,
                                        'tooltip'   => __('Reference video URLs. At least one reference image or reference video is required. Combined total cannot exceed 5. MP4, MOV, or MKV. Max 30MB each.'),
                                    ],
                                    self::imageUpload(
                                        30720,
                                        'wan27_first_frame',
                                        __('First Frame'),
                                        false,
                                        __('Optional first frame image. At most one image. JPEG, PNG, or WEBP. Max 30MB. When provided, aspect ratio is derived from this image.')
                                    ),
                                    self::audioUpload(
                                        'wan27_reference_voice',
                                        __('Reference Voice (optional)'),
                                        false,
                                        __('Audio to specify voice timbre. WAV or MP3. Duration 1–10 seconds. Max 15MB.'),
                                        ['wav', 'mp3'],
                                        15360,
                                        'audio/wav,audio/mpeg,audio/mp3,.wav,.mp3'
                                    ),
                                    self::selectInput('wan27_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('The resolution of output.'), true),
                                    self::selectInput('wan27_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9', __('The ratio of output. Ignored when a first frame image is provided.')),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'wan27_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 2,
                                        'max'      => 10,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Total duration of output in seconds (2–10).'),
                                    ],
                                    self::numberInput(
                                        'wan27_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        '0',
                                        __('Random seed. Range: [0, 2147483647].'),
                                        false,
                                        false
                                    ),
                                    self::checkboxInput('wan27_watermark', __('Watermark'), false, __('Whether to enable the watermark.')),
                                ],
                            ],
                            EntityEnum::WAN_2_7_VIDEO_EDIT->value => [
                                'label'  => EntityEnum::WAN_2_7_VIDEO_EDIT->label(),
                                'inputs' => [
                                    self::promptInput('Prompt', __('The positive prompt for the edit. Max 5,000 characters.'), 5, false),
                                    self::textareaInput('wan27_negative_prompt', __('Negative prompt'), __('The negative prompt for the generation. Max 500 characters.'), 2, false),
                                    self::videoUpload(
                                        'wan27_video',
                                        __('Source Video'),
                                        true,
                                        __('Source video to edit. MP4 or MOV. Duration 2–10 seconds. Max 100MB.'),
                                        ['mp4', 'mov'],
                                        102400,
                                        'video/mp4,video/quicktime,.mp4,.mov'
                                    ),
                                    self::imageUpload(
                                        30720,
                                        'wan27_reference_image',
                                        __('Reference Image'),
                                        false,
                                        __('Optional reference image for character, clothing, or style guidance. JPEG, JPG, PNG, BMP, or WEBP. Max 30MB.')
                                    ),
                                    self::selectInput('wan27_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Output video resolution.'), true),
                                    self::selectInput('wan27_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9', __('Output aspect ratio. Omitted uses a ratio close to the input video.')),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'wan27_duration',
                                        'label'    => __('Duration'),
                                        'required' => false,
                                        'min'      => 0,
                                        'max'      => 10,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Output duration in seconds. 0 = full input video length. Otherwise 2–10 seconds.'),
                                    ],
                                    self::selectInput('wan27_audio_setting', __('Audio'), [
                                        ['value' => 'auto', 'label' => __('Auto')],
                                        ['value' => 'origin', 'label' => __('Origin')],
                                    ], 'auto', __('Auto: model decides whether to regenerate audio. Origin: keep original input audio.')),
                                    self::numberInput(
                                        'wan27_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        '',
                                        __('Random seed. Range: [0, 2147483647].'),
                                        false,
                                        false
                                    ),
                                    self::checkboxInput('wan27_watermark', __('Watermark'), false, __('Whether to enable the watermark.')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'runway' => [
                'label'     => __('Generate video with Runway'),
                'isActive'  => true,
                'subModels' => [
                    'runway' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::RUNWAY_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::RUNWAY_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video Description*', __('Describe your idea'), 4, true),
                                    self::selectInput('runway_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5 seconds'],
                                        ['value' => '10', 'label' => '10 seconds'],
                                    ], '5', __('Select video duration.')),
                                    self::selectInput('runway_resolution', __('Quality'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Select video quality.')),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9'],
                                        ['value' => '9:16', 'label' => '9:16'],
                                        ['value' => '1:1', 'label' => '1:1'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9', __('Select aspect ratio.')),
                                ],
                            ],
                            EntityEnum::RUNWAY_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::RUNWAY_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video Description*', __('Describe your idea'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Upload Image*'), true, __('Upload your image Supported formats: JPG, JPEG, PNG; each file max 10MB')),
                                    self::selectInput('runway_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5 seconds'],
                                        ['value' => '10', 'label' => '10 seconds'],
                                    ], '5', __('Select video duration.')),
                                    self::selectInput('runway_resolution', __('Quality'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Select video quality.p.')),
                                    self::selectInput('aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9'],
                                        ['value' => '9:16', 'label' => '9:16'],
                                        ['value' => '1:1', 'label' => '1:1'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9', __('Select aspect ratio.')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'bytedance-v1-pro' => [
                'label'     => __('Generate video with Bytedance V1 Pro'),
                'isActive'  => true,
                'subModels' => [
                    'bytedance-v1-pro' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::BYTEDANCE_V1_PRO_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::BYTEDANCE_V1_PRO_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt*', __('Describe the video you want to generate...'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('The URL or uploaded image used to generate video. Required.')),
                                    self::selectInput('bytedance_resolution', __('Resolution'), [
                                        ['value' => '480p', 'label' => '480p'],
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Video resolution - 480p for faster generation, 720p/1080p for higher quality.'), true),
                                    self::selectInput('bytedance_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '5', __('Duration of the video in seconds.'), true),
                                    self::numberInput(
                                        'bytedance_seed',
                                        __('Seed'),
                                        -1,
                                        2147483647,
                                        1,
                                        '-1',
                                        __('Random seed to control video generation. Use -1 for random; valid range -1 to 2147483647.'),
                                        false,
                                        false
                                    ),
                                    self::selectInput('bytedance_enable_safety_checker', __('Enable safety checker'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'true', __('Whether to enable the safety checker.'), false),
                                ],
                            ],
                            EntityEnum::BYTEDANCE_V1_PRO_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::BYTEDANCE_V1_PRO_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt*', __('Describe the video you want to generate...'), 4, true),
                                    self::selectInput('bytedance_aspect_ratio', __('Aspect ratio'), [
                                        ['value' => '21:9', 'label' => '21:9'],
                                        ['value' => '16:9', 'label' => '16:9'],
                                        ['value' => '4:3',  'label' => '4:3'],
                                        ['value' => '1:1',  'label' => '1:1'],
                                        ['value' => '3:4',  'label' => '3:4'],
                                        ['value' => '9:16', 'label' => '9:16'],
                                    ], '16:9', __('Aspect ratio of the generated video.'), true),
                                    self::selectInput('bytedance_resolution', __('Resolution'), [
                                        ['value' => '480p', 'label' => '480p'],
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Video resolution.'), true),
                                    self::selectInput('bytedance_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '5', __('Duration of the video in seconds.'), true),
                                    self::selectInput('bytedance_camera_fixed', __('Camera fixed'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'false', __('Whether to fix the camera position.'), false),
                                    self::numberInput(
                                        'bytedance_seed',
                                        __('Seed'),
                                        -1,
                                        2147483647,
                                        1,
                                        '-1',
                                        __('Random seed to control video generation. Use -1 for random; valid range -1 to 2147483647.'),
                                        false,
                                        false
                                    ),
                                    self::selectInput('bytedance_enable_safety_checker', __('Enable safety checker'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'true', __('Whether to enable the safety checker.'), false),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'bytedance-v1-pro-fast' => [
                'label'     => __('Generate video with Bytedance V1 Pro Fast'),
                'isActive'  => true,
                'subModels' => [
                    'bytedance-v1-pro-fast' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::BYTEDANCE_V1_PRO_FAST_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::BYTEDANCE_V1_PRO_FAST_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt*', __('Describe the video you want to generate...'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('The URL of the image used to generate video. Required.')),
                                    self::selectInput('bytedance_fast_resolution', __('Resolution'), [
                                        ['value' => '480p', 'label' => '480p'],
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Video resolution - 480p for faster generation, 720p for balance, 1080p for higher quality.'), true),
                                    self::selectInput('bytedance_fast_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '5', __('Duration of the video in seconds.'), true),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'bytedance-v1-lite' => [
                'label'     => __('Generate video with Bytedance V1 Lite'),
                'isActive'  => true,
                'subModels' => [
                    'bytedance-v1-lite' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::BYTEDANCE_V1_LITE_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::BYTEDANCE_V1_LITE_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt*', __('Describe the video you want to generate...'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Start image*'), true, __('The URL of the image used to generate video (starting frame). Required.')),
                                    self::imageUpload(null, 'end_image_url', __('End frame image'), false, __('The URL of the image the video ends with. Optional; defaults to None. Different from the start image above.')),
                                    self::selectInput('bytedance_lite_resolution', __('Resolution'), [
                                        ['value' => '480p', 'label' => '480p'],
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Video resolution - 480p for faster generation, 720p/1080p for higher quality.'), true),
                                    self::selectInput('bytedance_lite_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '5', __('Duration of the video in seconds.'), true),
                                    self::selectInput('bytedance_lite_camera_fixed', __('Camera fixed'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'false', __('Whether to fix the camera position.'), false),
                                    self::numberInput(
                                        'bytedance_lite_seed',
                                        __('Seed'),
                                        -1,
                                        2147483647,
                                        1,
                                        '-1',
                                        __('Random seed to control video generation. Use -1 for random; valid range -1 to 2147483647.'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                            EntityEnum::BYTEDANCE_V1_LITE_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::BYTEDANCE_V1_LITE_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt'),
                                    self::selectInput('bytedance_lite_aspect_ratio', __('Aspect ratio'), [
                                        ['value' => '16:9', 'label' => '16:9'],
                                        ['value' => '4:3',  'label' => '4:3'],
                                        ['value' => '1:1',  'label' => '1:1'],
                                        ['value' => '3:4',  'label' => '3:4'],
                                        ['value' => '9:16', 'label' => '9:16'],
                                        ['value' => '9:21', 'label' => '9:21'],
                                    ], '16:9', __('Aspect ratio of the generated video.'), true),
                                    self::selectInput('bytedance_lite_resolution', __('Resolution'), [
                                        ['value' => '480p', 'label' => '480p'],
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Video resolution.'), true),
                                    self::selectInput('bytedance_lite_duration', __('Duration'), [
                                        ['value' => '5', 'label' => '5s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '5', __('Duration of the video in seconds.'), true),
                                    self::selectInput('bytedance_lite_camera_fixed', __('Camera fixed'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'false', __('Whether to fix the camera position.'), false),
                                    self::numberInput(
                                        'bytedance_lite_seed',
                                        __('Seed'),
                                        -1,
                                        2147483647,
                                        1,
                                        '-1',
                                        __('Random seed to control video generation. Use -1 for random; valid range -1 to 2147483647.'),
                                        false,
                                        false
                                    ),
                                    self::selectInput('bytedance_lite_enable_safety_checker', __('Enable safety checker'), [
                                        ['value' => 'true', 'label' => __('True')],
                                        ['value' => 'false', 'label' => __('False')],
                                    ], 'true', __('Whether to enable the safety checker.'), false),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'kling-ai-avatar' => [
                'label'     => __('Generate video with Kling AI Avatar'),
                'isActive'  => true,
                'subModels' => [
                    'kling-ai-avatar' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::KLING_AI_AVATAR_STANDARD->value => [
                                'label'  => EntityEnum::KLING_AI_AVATAR_STANDARD->label(),
                                'inputs' => [
                                    self::promptInput('Avatar prompt*', __('The prompt to use for the video generation.'), 3, true),
                                    self::imageUpload(null, 'image_url', __('Avatar Image*'), true, __('The image to use as your avatar.')),
                                    self::audioUpload('audio_url', __('Upload Audio*'), true, __('The audio file for lip sync.')),
                                ],
                            ],
                            EntityEnum::KLING_AI_AVATAR_PRO->value => [
                                'label'  => EntityEnum::KLING_AI_AVATAR_PRO->label(),
                                'inputs' => [
                                    self::promptInput('Avatar prompt*', __('The prompt to use for the video generation.'), 3, true),
                                    self::imageUpload(null, 'image_url*', __('Avatar Image*'), true, __('The image to use as your avatar.')),
                                    self::audioUpload('audio_url*', __('Upload Audio*'), true, __('The audio file for lip sync..')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'kling-motion-control' => [
                'label'     => __('Generate video with Kling 2.6 Motion Control'),
                'isActive'  => true,
                'subModels' => [
                    'kling-2.6-motion-control' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::KLING_26_MOTION_CONTROL->value => [
                                'label'  => EntityEnum::KLING_26_MOTION_CONTROL->label(),
                                'inputs' => [
                                    self::promptInput('Motion prompt*', __('A text description of the desired output. Maximum length is 2500 characters.'), 4, true),
                                    self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('Reference image. The characters, backgrounds, and other elements in the generated video are based on the reference image. Supports .jpg/.jpeg/.png, max 10MB, size needs to be greater than 300px, aspect ratio 2:5 to 5:2.')),
                                    self::videoUpload('kling26_video', __('Reference Video*'), true, __('Reference video. The character actions in the generated video are consistent with the reference video. Supports .mp4/.mov, max 100MB, 3-30 seconds duration depending on character_orientation.')),
                                    self::selectInput('character_orientation', __('Character Orientation'), [
                                        ['value' => 'image', 'label' => __('Image (max 10s video)')],
                                        ['value' => 'video', 'label' => __('Video (max 30s video)')],
                                    ], 'image', __('Generate the orientation of the characters in the video. image: same orientation as the person in the picture (max 10s video) video: consistent with the orientation of the characters in the video (max 30s video).')),
                                    self::selectInput('kling26_mode', __('Output Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '720p', __('Output resolution mode. Use std for 720p or pro for 1080p.')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            // 'mj-api' => [
            //     'label'     => __('Generate video with Midjourney'),
            //     'isActive'  => true,
            //     'subModels' => [
            //         'mj-api' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::MJ_API_IMAGE_TO_VIDEO->value => [
            //                     'label'  => EntityEnum::MJ_API_IMAGE_TO_VIDEO->label(),
            //                     'inputs' => [
            //                         self::promptInput('Video prompt*', __('Text prompt for video generation.'), 4, true),
            //                         self::imageUpload(null, 'image_url', __('Reference Image*'), true, __('Image to video uses this as the starting frame.')),
            //                         self::selectInput('enable_translation', __('Enable translation'), [
            //                             ['value' => '0', 'label' => __('No')],
            //                             ['value' => '1', 'label' => __('Yes')],
            //                         ], '0', __('Enable translation for the prompt.'), false),
            //                         [
            //                             'type'        => 'text',
            //                             'name'        => 'mj_api_watermark',
            //                             'label'       => __('Watermark'),
            //                             'placeholder' => __('my watermark'),
            //                             'required'    => false,
            //                             'tooltip'     => __('Watermark identifier (optional).'),
            //                         ],
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            // 'infinitalk' => [
            //     'label'     => __('Generate video with Infinitalk'),
            //     'isActive'  => true,
            //     'subModels' => [
            //         'infinitalk' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::INFINITALK_FROM_AUDIO->value => [
            //                     'label'  => EntityEnum::INFINITALK_FROM_AUDIO->label(),
            //                     'inputs' => [
            //                         self::promptInput('Video Description*', __('The text prompt to guide video generation.'), 4, true),
            //                         self::imageUpload(null, 'image_url', __('Upload Image*'), true, __('If the image does not match the chosen aspect ratio, it is resized and center cropped.')),
            //                         self::audioUpload('audio_url', __('Upload Audio*'), true, __('Audio duration must not exceed 15 seconds..')),
            //                         self::selectInput('infinitalk_resolution', __('Resolution'), [
            //                             ['value' => '480p', 'label' => '480p'],
            //                             ['value' => '720p', 'label' => '720p'],
            //                         ], '720p', __('Resolution of the video to generate. Must be either 480p or 720p..')),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            // 'kling' => [
            //     'label'     => __('Generate video with Kling'),
            //     'isActive'  => true,
            //     'subModels' => [
            //         'kling-v2.5' => [
            //             'isActive' => true,
            //             'features' => [
            //                 EntityEnum::KLING_2_5_TURBO_PRO_TTV->value => [
            //                     'label'  => "Text to video",
            //                     'inputs' => [
            //                         self::promptInput('Video Description', 'Describe your video in detail (max 2500 characters)...', 5),
            //                         self::textareaInput('negative_prompt', __('Negative Prompt'), __('What to avoid in the video (max 2500 characters)'), 3, false),
            //                         self::selectInput('kling25turbo_duration', __('Duration'), [
            //                             ['value' => '5', 'label' => '5s'],
            //                             ['value' => '10', 'label' => '10s'],
            //                         ], '5', __('Video duration (5 or 10 seconds)')),
            //                         self::aspectRatioSelect([
            //                             ['value' => '16:9', 'label' => '16:9 (Landscape)'],
            //                             ['value' => '9:16', 'label' => '9:16 (Portrait)'],
            //                             ['value' => '1:1', 'label' => '1:1 (Square)'],
            //                         ], '16:9'),
            //                         // Kling mode (std/pro) as per PiAPI docs
            //                         self::selectInput('kling_mode', __('Mode'), [
            //                             ['value' => 'std', 'label' => __('Standard')],
            //                             ['value' => 'pro', 'label' => __('Pro')],
            //                         ], 'pro', __('Quality / speed trade-off for Kling')),
            //                         self::numberInput('cfg_scale', __('CFG Scale'), 0, 1, 0.1, '0.5', __('Guidance scale (0.0-1.0). Strongly recommended: 0.5'), false, true),
            //                     ],
            //                 ],
            //                 EntityEnum::KLING_2_5_TURBO_PRO_ITV->value => [
            //                     'label'  => "Image to video",
            //                     'inputs' => [
            //                         self::promptInput('Video Prompt*', __('Describe the video transformation (max 2500 characters)...'), 4, true),
            //                         self::imageUpload(null, 'image_url', __('Upload Image*'), true, __('Starting frame image for the video. Required.')),
            //                         self::imageUpload(null, 'image_tail_url', __('Upload End Frame Image (Optional)'), false, __('End frame image for the video. Must be used with image. Requires Pro mode.')),
            //                         self::textareaInput('negative_prompt', __('Negative Prompt'), __('What to avoid in the video (max 2500 characters)'), 3, false),
            //                         self::selectInput('kling25turbo_duration', __('Duration'), [
            //                             ['value' => '5', 'label' => '5s'],
            //                             ['value' => '10', 'label' => '10s'],
            //                         ], '5', __('Video duration (5 or 10 seconds)')),
            //                         self::aspectRatioSelect([
            //                             ['value' => '16:9', 'label' => '16:9 (Landscape)'],
            //                             ['value' => '9:16', 'label' => '9:16 (Portrait)'],
            //                             ['value' => '1:1', 'label' => '1:1 (Square)'],
            //                         ], '16:9'),
            //                         // Kling mode (std/pro) as per PiAPI docs
            //                         self::selectInput('kling_mode', __('Mode'), [
            //                             ['value' => 'std', 'label' => __('Standard')],
            //                             ['value' => 'pro', 'label' => __('Pro')],
            //                         ], 'pro', __('Quality / speed trade-off for Kling')),
            //                         self::numberInput('cfg_scale', __('CFG Scale'), 0, 1, 0.1, '0.5', __('Guidance scale (0.0-1.0). Strongly recommended: 0.5'), false, true),
            //                     ],
            //                 ],
            //             ],
            //         ],
            //     ],
            // ],
            'kling-3-video' => [
                'label'     => __('Generate video with Kling 3'),
                'isActive'  => true,
                'subModels' => [
                    'kling-3-video' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::KLING_3_VIDEO_STD_NO_AUDIO->value => [
                                'label'  => __('Std · No audio'),
                                'inputs' => [
                                    self::imageUpload(10, 'image_url', __('Start Frame'), true, __('Start frame image is required. JPG/PNG, max 10MB.')),
                                    [
                                        'type'     => 'file',
                                        'name'     => 'image_tail_url',
                                        'label'    => __('End Frame (optional)'),
                                        'accept'   => 'image/*',
                                        'required' => false,
                                        'multiple' => false,
                                        'max_size' => 10,
                                        'tooltip'  => __('Optional end frame image. JPG/PNG, max 10MB.'),
                                        // Only show end frame when multi_shots is OFF
                                        'show_if'  => '!multi_shots',
                                    ],
                                    self::checkboxInput(
                                        'sound',
                                        __('sound'),
                                        false,
                                        __('Enable sound in the generated video.')
                                    ),
                                    [
                                        'type'     => 'shots',
                                        'name'     => 'kling3_shots',
                                        'label'    => __('Shots'),
                                        'tooltip'  => __('Define each shot prompt and duration. Total duration must not exceed 15 seconds.'),
                                    ],
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                    ], '16:9'),
                                ],
                            ],
                            EntityEnum::KLING_3_VIDEO_STD_AUDIO->value => [
                                'label'  => __('Std · Audio'),
                                'inputs' => [
                                    self::imageUpload(10, 'image_url', __('Start Frame'), true, __('Start frame image is required. JPG/PNG, max 10MB.')),
                                    [
                                        'type'     => 'file',
                                        'name'     => 'image_tail_url',
                                        'label'    => __('End Frame'),
                                        'accept'   => 'image/*',
                                        'required' => false,
                                        'multiple' => false,
                                        'max_size' => 10,
                                        'tooltip'  => __('end frame image. JPG/PNG, max 10MB.'),
                                        'show_if'  => '!multi_shots',
                                    ],
                                    self::checkboxInput(
                                        'multi_shots',
                                        __('multi shots'),
                                        false,
                                        __('Create multiple shots of the same video (up to 5 shots). The total duration of all shots cannot exceed 15 seconds.')
                                    ),
                                    self::checkboxInput(
                                        'sound',
                                        __('sound'),
                                        true,
                                        __('Enable sound in the generated video.')
                                    ),
                                    [
                                        'type'     => 'shots',
                                        'name'     => 'kling3_shots',
                                        'label'    => __('Shots'),
                                        'tooltip'  => __('Define each shot prompt and duration. Total duration must not exceed 15 seconds.'),
                                    ],
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                    ], '16:9'),
                                ],
                            ],
                            EntityEnum::KLING_3_VIDEO_PRO_NO_AUDIO->value => [
                                'label'  => __('Pro · No audio'),
                                'inputs' => [
                                    self::imageUpload(10, 'image_url', __('Start Frame'), true, __('Start frame image is required. JPG/PNG, max 10MB.')),
                                    [
                                        'type'     => 'file',
                                        'name'     => 'image_tail_url',
                                        'label'    => __('End Frame (optional)'),
                                        'accept'   => 'image/*',
                                        'required' => false,
                                        'multiple' => false,
                                        'max_size' => 10,
                                        'tooltip'  => __('Optional end frame image. JPG/PNG, max 10MB.'),
                                        'show_if'  => '!multi_shots',
                                    ],
                                    self::checkboxInput(
                                        'sound',
                                        __('sound'),
                                        false,
                                        __('Enable sound in the generated video.')
                                    ),
                                    [
                                        'type'     => 'shots',
                                        'name'     => 'kling3_shots',
                                        'label'    => __('Shots'),
                                        'tooltip'  => __('Define each shot prompt and duration. Total duration must not exceed 15 seconds.'),
                                    ],
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                    ], '16:9'),
                                ],
                            ],
                            EntityEnum::KLING_3_VIDEO_PRO_AUDIO->value => [
                                'label'  => __('Pro · Audio'),
                                'inputs' => [
                                    self::imageUpload(10, 'image_url', __('Start Frame'), true, __('Start frame image is required. JPG/PNG, max 10MB.')),
                                    [
                                        'type'     => 'file',
                                        'name'     => 'image_tail_url',
                                        'label'    => __('End Frame (optional)'),
                                        'accept'   => 'image/*',
                                        'required' => false,
                                        'multiple' => false,
                                        'max_size' => 10,
                                        'tooltip'  => __('Optional end frame image. JPG/PNG, max 10MB.'),
                                        'show_if'  => '!multi_shots',
                                    ],
                                    self::checkboxInput(
                                        'multi_shots',
                                        __('multi_shots'),
                                        false,
                                        __('Create multiple shots of the same video (up to 5 shots). The total duration of all shots cannot exceed 15 seconds.')
                                    ),
                                    self::checkboxInput(
                                        'sound',
                                        __('sound'),
                                        true,
                                        __('Enable sound in the generated video.'),
                                    ),
                                    [
                                        'type'     => 'shots',
                                        'name'     => 'kling3_shots',
                                        'label'    => __('Shots'),
                                        'tooltip'  => __('Define each shot prompt and duration. Total duration must not exceed 15 seconds.'),
                                    ],
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                    ], '16:9'),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'happyhorse' => [
                'label'     => __('Generate video with HappyHorse'),
                'isActive'  => true,
                'subModels' => [
                    'happyhorse' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO->value => [
                                'label'  => EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt', __('Describe the video you want to generate...'), 5, true),
                                    self::selectInput('happyhorse_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Output video resolution. Valid values: 720p, 1080p (default).'), true),
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9'),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'happyhorse_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 3,
                                        'max'      => 15,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Output duration in seconds (integer). Must be between 3 and 15. Defaults to 5.'),
                                    ],
                                    self::numberInput(
                                        'happyhorse_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        null,
                                        __('Random seed. Range: [0, 2147483647]. If not specified, the system generates a seed automatically.'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                            EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO->value => [
                                'label'  => EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::imageUpload(10, 'image_url', __('First Frame Image'), true, __('Exactly one image is required. JPEG, JPG, PNG, or WEBP. Min 300×300px. Max 10MB.')),
                                    self::promptInput('Video prompt', __('Describe the motion or changes in the video...'), 5, false),
                                    self::selectInput('happyhorse_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Output video resolution. Valid values: 720p, 1080p (default).'), true),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'happyhorse_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 3,
                                        'max'      => 15,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Output duration in seconds (integer). Must be between 3 and 15. Defaults to 5.'),
                                    ],
                                    self::numberInput(
                                        'happyhorse_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        null,
                                        __('Random seed. Range: [0, 2147483647]. If not specified, the system generates a seed automatically.'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                            EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO->value => [
                                'label'  => EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Video prompt', __('Describe the video. Use character1, character2, ... to refer to images in order...'), 5, true),
                                    [
                                        'type'      => 'file',
                                        'name'      => 'happyhorse_reference_image',
                                        'label'     => __('Reference Images'),
                                        'accept'    => 'image/*',
                                        'required'  => true,
                                        'multiple'  => true,
                                        'max_count' => 9,
                                        'max_size'  => 10,
                                        'tooltip'   => __('Provide 1–9 reference images. Order defines character1, character2, etc. JPEG, PNG, or WEBP. Min 400px short side. Max 10MB each.'),
                                    ],
                                    self::selectInput('happyhorse_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Output video resolution. Valid values: 720p, 1080p (default).'), true),
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9'),
                                    [
                                        'type'     => 'range',
                                        'name'     => 'happyhorse_duration',
                                        'label'    => __('Duration'),
                                        'required' => true,
                                        'min'      => 3,
                                        'max'      => 15,
                                        'step'     => 1,
                                        'default'  => '5',
                                        'tooltip'  => __('Output duration in seconds (integer). Must be between 3 and 15. Defaults to 5.'),
                                    ],
                                    self::numberInput(
                                        'happyhorse_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        null,
                                        __('Random seed. Range: [0, 2147483647]. If not specified, the system generates a seed automatically.'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                            EntityEnum::HAPPYHORSE_VIDEO_EDIT->value => [
                                'label'  => EntityEnum::HAPPYHORSE_VIDEO_EDIT->label(),
                                'inputs' => [
                                    self::promptInput(
                                        'Edit prompt',
                                        __('Required edit instruction describing the intended change (e.g., style transfer / local replacement). Max 5,000 characters.'),
                                        5,
                                        true
                                    ),
                                    self::videoUpload(
                                        'happyhorse_video',
                                        __('Source Video'),
                                        true,
                                        __('Exactly one video required. Duration 3–60 seconds. Long side ≤ 2160px; short side ≥ 320px. Aspect ratio between 1:2.5 and 2.5:1. Frame rate > 8 fps.')
                                    ),
                                    [
                                        'type'      => 'file',
                                        'name'      => 'happyhorse_edit_reference_image',
                                        'label'     => __('Reference Images (optional)'),
                                        'accept'    => 'image/*',
                                        'required'  => false,
                                        'multiple'  => true,
                                        'max_count' => 5,
                                        'tooltip'   => __('Optional reference images (0–5). JPEG, PNG, WEBP, or JPG. Min 300×300px. Max 10MB each.'),
                                    ],
                                    self::selectInput('happyhorse_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                    ], '1080p', __('Output video resolution. Valid values: 720p, 1080p (default).'), true),
                                    self::selectInput('happyhorse_audio_setting', __('Audio'), [
                                        ['value' => 'auto', 'label' => __('Auto')],
                                        ['value' => 'origin', 'label' => __('Origin')],
                                    ], 'auto', __('Audio handling strategy for the output video.')),
                                    self::numberInput(
                                        'happyhorse_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        null,
                                        __('Random seed. Range: [0, 2147483647]. If not specified, the system generates a seed automatically.'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'gemini-omni' => [
                'label'     => __('Generate video with Gemini Omni'),
                'isActive'  => true,
                'subModels' => [
                    'gemini-omni' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::GEMINI_OMNI_VIDEO->value => [
                                'label'  => EntityEnum::GEMINI_OMNI_VIDEO->label(),
                                'inputs' => [
                                    self::promptInput('Prompt', __('Describe the target content, style, camera language, or character actions. Max 20,000 characters.'), 5, true),
                                    [
                                        'type'      => 'file',
                                        'name'      => 'gemini_omni_image_urls',
                                        'label'     => __('Reference Images'),
                                        'accept'    => 'image/jpeg,image/jpg,image/png,image/webp,.jpg,.jpeg,.png,.webp',
                                        'required'  => false,
                                        'multiple'  => true,
                                        'max_count' => 7,
                                        'max_size'  => 20480,
                                        'tooltip'   => __('Optional reference images. Max 7 images, 20MB each. Video input uses 2 slots; each character ID uses 1 slot.'),
                                    ],
                                    [
                                        'type'    => 'gemini_omni_audio_picker',
                                        'name'    => 'gemini_omni_audio_ids',
                                        'label'   => __('Audio IDs'),
                                        'tooltip' => __('Optional audio voices from Gemini Omni Audio. Select up to 3 from your library or generate new voices.'),
                                        'required'=> false,
                                        'rows'    => 2,
                                    ],
                                    [
                                        'type'    => 'gemini_omni_character_picker',
                                        'name'    => 'gemini_omni_character_ids',
                                        'label'   => __('Character IDs'),
                                        'tooltip' => __('Optional characters from Gemini Omni Character. Select up to 3 for your video.'),
                                        'required'=> false,
                                        'rows'    => 2,
                                    ],
                                    self::videoUpload(
                                        'gemini_omni_video',
                                        __('Source Video'),
                                        false,
                                        __('Optional source video. MP4 or MOV. Max 100MB, up to 30 seconds. Clip trim max 10 seconds.'),
                                        ['mp4', 'mov'],
                                        102400,
                                        'video/mp4,video/quicktime,.mp4,.mov'
                                    ),
                                    array_merge(self::numberInput('gemini_omni_video_start', __('Video Start (sec)'), 0, 30, 0.1, '0', __('Trim start time in seconds.'), false, false), ['show_if_video' => true]),
                                    array_merge(self::numberInput('gemini_omni_video_end', __('Video End (sec)'), 0, 30, 0.1, '10', __('Trim end time in seconds. Must be greater than start; clip max 10 seconds.'), false, false), ['show_if_video' => true]),
                                    self::selectInput('gemini_omni_duration', __('Duration'), [
                                        ['value' => '4', 'label' => '4s'],
                                        ['value' => '6', 'label' => '6s'],
                                        ['value' => '8', 'label' => '8s'],
                                        ['value' => '10', 'label' => '10s'],
                                    ], '8', __('Output duration in seconds. Ignored when source video is provided.')),
                                    self::selectInput('gemini_omni_aspect_ratio', __('Aspect Ratio'), [
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                    ], '16:9', __('Output video aspect ratio.')),
                                    self::selectInput('gemini_omni_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '1080p', 'label' => '1080p'],
                                        ['value' => '4k', 'label' => '4k'],
                                    ], '720p', __('Output video resolution.')),
                                    self::numberInput(
                                        'gemini_omni_seed',
                                        __('Seed'),
                                        0,
                                        2147483647,
                                        1,
                                        '',
                                        __('Random seed. Range: [0, 2147483647].'),
                                        false,
                                        false
                                    ),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'grok-imagine-video' => [
                'label'     => __('Generate video with Grok Imagine'),
                'isActive'  => true,
                'subModels' => [
                    'grok-imagine-video' => [
                        'isActive' => true,
                        'features' => [
                            EntityEnum::GROK_IMAGINE_VIDEO_TTV->value => [
                                'label'  => EntityEnum::GROK_IMAGINE_VIDEO_TTV->label(),
                                'inputs' => [
                                    self::promptInput('Video Description', 'Describe the video you want to generate...', 5),
                                    self::selectInput('grok_video_duration', __('Duration'), [
                                        ['value' => '3', 'label' => '3s'],
                                        ['value' => '6', 'label' => '6s'],
                                        ['value' => '9', 'label' => '9s'],
                                        ['value' => '12', 'label' => '12s'],
                                        ['value' => '15', 'label' => '15s'],
                                    ], '6', __('Video duration (1-15 seconds)')),
                                    self::aspectRatioSelect([
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:2', 'label' => '3:2'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                        ['value' => '2:3', 'label' => '2:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                    ], '16:9'),
                                    self::selectInput('grok_video_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '480p', 'label' => '480p'],
                                    ], '720p', __('Video resolution quality')),
                                ],
                            ],
                            EntityEnum::GROK_IMAGINE_VIDEO_ITV->value => [
                                'label'  => EntityEnum::GROK_IMAGINE_VIDEO_ITV->label(),
                                'inputs' => [
                                    self::imageUpload(null, 'image_url', __('Upload Image for Image-to-Video')),
                                    self::promptInput('Motion Description', 'Describe the desired changes or motion...', 4),
                                    self::selectInput('grok_video_duration', __('Duration'), [
                                        ['value' => '3', 'label' => '3s'],
                                        ['value' => '6', 'label' => '6s'],
                                        ['value' => '9', 'label' => '9s'],
                                        ['value' => '12', 'label' => '12s'],
                                        ['value' => '15', 'label' => '15s'],
                                    ], '6', __('Video duration (1-15 seconds)')),
                                    self::aspectRatioSelect([
                                        ['value' => 'auto', 'label' => 'Auto'],
                                        ['value' => '16:9', 'label' => '16:9 (Landscape)'],
                                        ['value' => '9:16', 'label' => '9:16 (Portrait)'],
                                        ['value' => '4:3', 'label' => '4:3'],
                                        ['value' => '3:4', 'label' => '3:4'],
                                        ['value' => '1:1', 'label' => '1:1 (Square)'],
                                    ], 'auto'),
                                    self::selectInput('grok_video_resolution', __('Resolution'), [
                                        ['value' => '720p', 'label' => '720p'],
                                        ['value' => '480p', 'label' => '480p'],
                                    ], '720p', __('Video resolution quality')),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    // ============== GENERAL INPUT BUILDERS ==============

    private static function promptInput(
        string $label = 'Video Description',
        string $placeholder = 'Describe the video you want to generate...',
        int $rows = 4,
        bool $required = true
    ): array {
        return [
            'type'        => 'textarea',
            'name'        => 'prompt',
            'label'       => $label,
            'placeholder' => $placeholder,
            'required'    => $required,
            'rows'        => $rows,
        ];
    }

    private static function negativePromptInput(): array
    {
        return [
            'type'        => 'textarea',
            'name'        => 'negative_prompt',
            'label'       => __('Negative Prompt'),
            'placeholder' => __('What to avoid in the video...'),
            'required'    => false,
            'rows'        => 3,
            'advanced'    => true,
        ];
    }

    private static function selectInput(
        string $name,
        string $label,
        array $options,
        string $default,
        ?string $tooltip = null,
        bool $required = true
    ): array {
        $input = [
            'type'     => 'select',
            'name'     => $name,
            'label'    => $label,
            'required' => $required,
            'options'  => $options,
            'default'  => $default,
        ];

        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }

        return $input;
    }

    private static function numberInput(
        string $name,
        string $label,
        ?float $min = null,
        ?float $max = null,
        ?float $step = null,
        ?string $placeholder = null,
        ?string $tooltip = null,
        bool $required = true,
        bool $advanced = false
    ): array {
        $input = [
            'type'     => 'number',
            'name'     => $name,
            'label'    => $label,
            'required' => $required,
        ];

        if ($min !== null) {
            $input['min'] = $min;
        }
        if ($max !== null) {
            $input['max'] = $max;
        }
        if ($step !== null) {
            $input['step'] = $step;
        }
        if ($placeholder !== null) {
            $input['placeholder'] = $placeholder;
        }
        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }
        if ($advanced) {
            $input['advanced'] = true;
        }

        return $input;
    }

    private static function checkboxInput(
        string $name,
        string $label,
        bool $default = false,
        ?string $tooltip = null,
        bool $advanced = false
    ): array {
        $input = [
            'type'     => 'checkbox',
            'name'     => $name,
            'label'    => $label,
            'default'  => $default,
            'required' => false,
        ];

        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }

        if ($advanced) {
            $input['advanced'] = true;
        }

        return $input;
    }

    private static function imageUpload(
        ?int $maxSize = null,
        string $name = 'image_url',
        string $label = 'Upload Image',
        bool $required = true,
        ?string $tooltip = null
    ): array {
        $input = [
            'type'     => 'file',
            'name'     => $name,
            'label'    => $label,
            'accept'   => 'image/*',
            'required' => $required,
            'multiple' => false, // Only allow single file selection
        ];

        if ($maxSize !== null) {
            $input['max_size'] = $maxSize;
        }

        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }

        return $input;
    }

 

    private static function videoUpload(
        string $name,
        string $label,
        bool $required = true,
        ?string $tooltip = null,
        ?array $mimes = null,
        ?int $maxSizeKb = null,
        ?string $accept = null
    ): array {
        $input = [
            'type'     => 'file',
            'name'     => $name,
            'label'    => $label,
            'accept'   => $accept ?? 'video/*',
            'required' => $required,
            'multiple' => false,
        ];
        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }
        if ($mimes !== null) {
            $input['mimes'] = $mimes;
        }
        if ($maxSizeKb !== null) {
            $input['max_size'] = $maxSizeKb;
        }

        return $input;
    }

    private static function audioUpload(
        string $name,
        string $label,
        bool $required = true,
        ?string $tooltip = null,
        ?array $mimes = null,
        ?int $maxSizeKb = null,
        ?string $accept = null
    ): array {
        $input = [
            'type'     => 'file',
            'name'     => $name,
            'label'    => $label,
            'accept'   => $accept ?? 'audio/*',
            'required' => $required,
            'multiple' => false,
        ];
        if ($tooltip !== null) {
            $input['tooltip'] = $tooltip;
        }
        if ($mimes !== null) {
            $input['mimes'] = $mimes;
        }
        if ($maxSizeKb !== null) {
            $input['max_size'] = $maxSizeKb;
        }

        return $input;
    }

    private static function seedInput(?int $min = null, ?int $max = null): array
    {
        return self::numberInput(
            'seed',
            __('Seed'),
            $min,
            $max,
            null,
            __('Leave empty for random'),
            __('Optional: numeric seed for deterministic results'),
            false,
            true
        );
    }

    // ============== SPECIALIZED INPUT BUILDERS ==============

    private static function durationSelect(string $default, array $options): array
    {
        $formattedOptions = array_map(fn ($d) => [
            'value' => $d,
            'label' => $d,
        ], $options);

        $tooltip = count($options) === 1
            ? __('Video duration (8 seconds only for this mode)')
            : __('Video duration');

        return self::selectInput('duration', __('Duration'), $formattedOptions, $default, $tooltip);
    }

    private static function aspectRatioSelect(string|array $optionsOrEnum, ?string $default = null): array
    {
        // If enum class string is passed, build options from it
        if (is_string($optionsOrEnum) && class_exists($optionsOrEnum) && method_exists($optionsOrEnum, 'cases')) {
            $options = [];
            foreach ($optionsOrEnum::cases() as $ratio) {
                $options[] = ['value' => $ratio->value, 'label' => $ratio->label()];
            }
            $default = $default ?? '16:9';
        } else {
            // Direct options array passed
            $options = $optionsOrEnum;
            $default = $default ?? $options[0]['value'];
        }

        return self::selectInput(
            'aspect_ratio',
            __('Aspect Ratio'),
            $options,
            $default,
            __('Aspect ratio of the output video')
        );
    }

    /**
     * Build shots input for storyboard models
     * Shots are an array of scenes with descriptions and durations
     */
    private static function shotsInput(string $name, string $label, string $tooltip = ''): array
    {
        return [
            'type'     => 'shots',
            'name'     => $name,
            'label'    => $label,
            'tooltip'  => $tooltip,
            'required' => false,
        ];
    }

    /**
     * Build frames input for image-to-video models
     * Frames are limited to frame0 and frame1 for key frame generation (per API spec)
     */
    private static function framesInput(string $name, string $label, string $tooltip = ''): array
    {
        return [
            'type'     => 'frames',
            'name'     => $name,
            'label'    => $label,
            'tooltip'  => $tooltip ?: __('Add key frames (frame0 and/or frame1) for image-to-video generation. Leave empty for text-to-video.'),
            'required' => false,
            'default'  => [ // Default to one empty frame (frame0)
                ['frame_key' => 'frame0', 'image' => null],
            ],
        ];
    }

    /**
     * Build textarea input
     */
    private static function textareaInput(string $name, string $label, ?string $tooltip = null, int $rows = 3, bool $required = false): array
    {
        return [
            'type'     => 'textarea',
            'name'     => $name,
            'label'    => $label,
            'tooltip'  => $tooltip,
            'required' => $required,
            'rows'     => $rows,
        ];
    }
}
