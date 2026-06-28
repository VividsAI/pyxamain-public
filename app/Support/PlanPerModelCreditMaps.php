<?php

namespace App\Support;

use App\Domains\Entity\Enums\EntityEnum;
use RuntimeException;

/**
 * Shared per-model credit maps for plan creation / maintenance commands.
 */
class PlanPerModelCreditMaps
{
    /**
     * Word, embedding, voice, search, and utility entity credits (slug => credit).
     */
    public static function wordAndUtilityCredits(): array
    {
        return [
            'gpt-4o'                   => 350_000,
            'whisper-1'                => 10_000,
            'text-embedding-3-small'   => 50_000,
            'text-embedding-ada-002'   => 50_000,
            'gpt-5.4-mini'             => 50_000,
            'gpt-5.4'                  => 500_000,
            'deepseek-reasoner'        => 100_000,
            'deepseek-v4-pro'          => 150_000,
            'claude-sonnet-4-6'        => 200_000,
            'gemini-3.1-pro-preview'   => 300_000,
            'gemini-3.5-flash'         => 200_000,
            'elevenlabs'               => 75,
            'isolator'                 => 10_000,
            'serper'                   => 100_000,
            'perplexity'               => 50_000,
            'plagiarismcheck'          => 50_000,
            'heygen'                   => 15,
            'grok-4.3'                 => 350_000,
        ];
    }

    /**
     * @return array<string, array<string, float|int>>
     */
    public static function imageModelCredits(): array
    {
        return [
            'piapi' => [
                'midjourney' => 28,
            ],
            'fal_ai' => [
                'flux/schnell'                        => 1,
                'nano-banana'                         => 3,
                'nano-banana-pro/1k'                  => 8,
                'nano-banana-pro/2k'                  => 8,
                'nano-banana-pro/4k'                  => 14,
                'nano-banana-2/1k'                    => 5,
                'nano-banana-2/2k'                    => 8,
                'nano-banana-2/4k'                    => 12,
                'features/mj-api-fast'                => 8,
                'pyxal'                               => 1,
                'imagen4'                             => 4,
                'gpt-image-1__5/medium'               => 4,
                'gpt-image-1__5/high'                 => 22,
                'gpt-image-1__5-text-to-image/medium' => 4,
                'gpt-image-1__5-text-to-image/high'   => 22,
                'ideogram/v3-text-to-image/TURBO'     => 4,
                'ideogram/v3-text-to-image/BALANCED'  => 7,
                'ideogram/v3-text-to-image/QUALITY'   => 10,
                'ideogram/character/turbo/1'          => 12,
                'ideogram/character/turbo/2'          => 24,
                'ideogram/character/turbo/3'          => 36,
                'ideogram/character/turbo/4'          => 48,
                'ideogram/character/balanced/1'       => 18,
                'ideogram/character/balanced/2'       => 36,
                'ideogram/character/balanced/3'       => 54,
                'ideogram/character/balanced/4'       => 72,
                'ideogram/character/quality/1'        => 24,
                'ideogram/character/quality/2'        => 48,
                'ideogram/character/quality/3'        => 72,
                'ideogram/character/quality/4'        => 96,
                'google/imagen4-fast/1'               => 4,
                'google/imagen4-fast/2'               => 8,
                'google/imagen4-fast/3'               => 12,
                'google/imagen4-fast/4'               => 16,
                'flux1-kontext-pro'                   => 4,
                'flux1-kontext-max'                    => 8,
                'wan/2-7-image-pro-1k'                => 5,
                'wan/2-7-image-pro-2k'                => 5,
                'wan/2-7-image-pro-4k'                => 12,
            ],
        ];
    }

    /**
     * FLUX.1 Kontext + Wan 2.7 Image Pro credits (fal_ai engine).
     * Used by plan/user maintenance commands to merge into existing records.
     *
     * @return array<string, array<string, float|int>>
     */
    public static function fluxKontextAndWan27ImageProCredits(): array
    {
        return [
            'fal_ai' => [
                'gpt-image-2-text-to-image-1k' => 3,
                'gpt-image-2-text-to-image-2k' => 5,
                'gpt-image-2-text-to-image-4k' => 8,
                'gpt-image-2-image-to-image-1k' => 3,
                'gpt-image-2-image-to-image-2k' => 5,
                'gpt-image-2-image-to-image-4k' => 8,
                'seedream/5-lite-text-to-image-basic' => 6,
                'seedream/5-lite-text-to-image-high' => 6,
                'seedream/5-lite-image-to-image-basic' => 6,
                'seedream/5-lite-image-to-image-high' => 6,
                'flux1-kontext-pro'    => 4,
                'flux1-kontext-max'    => 8,
                'wan/2-7-image-pro-1k' => 5,
                'wan/2-7-image-pro-2k' => 5,
                'wan/2-7-image-pro-4k' => 12,
            ],
        ];
    }

    /**
     * @return array<string, array<string, float|int>>
     */
    public static function videoModelCredits(): array
    {
        return [
            'fal_ai' => [
                'veo3__1/fast/text-to-video'        => 20,
                'veo3__1/fast/image-to-video'       => 20,
                'veo3__1/fast/reference-to-video'   => 20,
                'veo3__1/quality/text-to-video'     => 150,
                'veo3__1/quality/image-to-video'    => 150,
                'luma-dream-machine-5s'             => 50,
                'luma-dream-machine-10s'            => 100,
                'luma-ray2-540p-5s'                 => 80,
                'luma-ray2-540p-9s'                 => 150,
                'luma-ray2-720p-5s'                 => 150,
                'luma-ray2-720p-9s'                 => 260,
                'luma-ray2-1080p-5s'                => 175,
                'luma-ray2-1080p-9s'                => 310,
                'luma-ray2-4k-5s'                   => 200,
                'luma-ray2-4k-9s'                   => 350,
                'luma-ray-flash2-540p-5s'           => 30,
                'luma-ray-flash2-540p-9s'           => 50,
                'luma-ray-flash2-720p-5s'           => 50,
                'luma-ray-flash2-720p-9s'           => 90,
                'luma-ray-flash2-1080p-5s'          => 80,
                'luma-ray-flash2-1080p-9s'          => 150,
                'luma-ray-flash2-4k-5s'             => 100,
                'luma-ray-flash2-4k-9s'             => 180,
                'wan-2-6-text-to-video-5s-720p'     => 70,
                'wan-2-6-text-to-video-5s-1080p'    => 105,
                'wan-2-6-text-to-video-10s-720p'    => 140,
                'wan-2-6-text-to-video-10s-1080p'   => 210,
                'wan-2-6-text-to-video-15s-720p'    => 210,
                'wan-2-6-text-to-video-15s-1080p'   => 315,
                'wan-2-6-image-to-video-5s-720p'    => 70,
                'wan-2-6-image-to-video-5s-1080p'   => 105,
                'wan-2-6-image-to-video-10s-720p'   => 140,
                'wan-2-6-image-to-video-10s-1080p'  => 210,
                'wan-2-6-image-to-video-15s-720p'   => 210,
                'wan-2-6-image-to-video-15s-1080p'  => 315,
                'wan-2-6-video-to-video-5s-720p'    => 70,
                'wan-2-6-video-to-video-5s-1080p'   => 105,
                'wan-2-6-video-to-video-10s-720p'   => 140,
                'wan-2-6-video-to-video-10s-1080p'  => 210,
                'infinitalk-from-audio-480p'        => 3,
                'infinitalk-from-audio-720p'        => 12,
                'kling-ai-avatar-standard'          => 8,
                'kling-ai-avatar-pro'               => 16,
                'kling-2__6/motion-control-image-720p'  => 6,
                'kling-2__6/motion-control-image-1080p' => 9,
                'kling-2__6/motion-control-video-720p'  => 6,
                'kling-2__6/motion-control-video-1080p' => 9,
                'kling-3/video-std-no-audio'        => 20,
                'kling-3/video-std-audio'           => 30,
                'kling-3/video-pro-no-audio'        => 27,
                'kling-3/video-pro-audio'           => 40,
                'bytedance/v1-pro-image-to-video-5s-480p'   => 14,
                'bytedance/v1-pro-image-to-video-5s-720p'   => 30,
                'bytedance/v1-pro-image-to-video-5s-1080p'  => 70,
                'bytedance/v1-pro-image-to-video-10s-480p'  => 28,
                'bytedance/v1-pro-image-to-video-10s-720p'  => 60,
                'bytedance/v1-pro-image-to-video-10s-1080p' => 140,
                'bytedance/v1-pro-fast-image-to-video-5s-720p'   => 16,
                'bytedance/v1-pro-fast-image-to-video-5s-1080p'  => 36,
                'bytedance/v1-pro-fast-image-to-video-10s-720p'  => 36,
                'bytedance/v1-pro-fast-image-to-video-10s-1080p' => 72,
                'bytedance/v1-pro-text-to-video-5s-480p'    => 14,
                'bytedance/v1-pro-text-to-video-5s-720p'    => 30,
                'bytedance/v1-pro-text-to-video-5s-1080p'   => 70,
                'bytedance/v1-pro-text-to-video-10s-480p'   => 28,
                'bytedance/v1-pro-text-to-video-10s-720p'   => 60,
                'bytedance/v1-pro-text-to-video-10s-1080p'  => 140,
                'bytedance/v1-lite-image-to-video-5s-480p'  => 10,
                'bytedance/v1-lite-image-to-video-5s-720p'  => 23,
                'bytedance/v1-lite-image-to-video-5s-1080p' => 50,
                'bytedance/v1-lite-image-to-video-10s-480p' => 20,
                'bytedance/v1-lite-image-to-video-10s-720p' => 45,
                'bytedance/v1-lite-image-to-video-10s-1080p'=> 100,
                'bytedance/v1-lite-text-to-video-5s-480p'   => 10,
                'bytedance/v1-lite-text-to-video-5s-720p'   => 23,
                'bytedance/v1-lite-text-to-video-5s-1080p'  => 50,
                'bytedance/v1-lite-text-to-video-10s-480p'  => 20,
                'bytedance/v1-lite-text-to-video-10s-720p'  => 45,
                'bytedance/v1-lite-text-to-video-10s-1080p' => 100,
                'features/mj-api'                     => 60,
                'runway-text-to-video-5s-720p'       => 12,
                'runway-text-to-video-5s-1080p'      => 30,
                'runway-text-to-video-10s-720p'      => 30,
                'runway-image-to-video-5s-720p'      => 12,
                'runway-image-to-video-5s-1080p'     => 30,
                'runway-image-to-video-10s-720p'     => 30,
                'fal-ai/sora-2/image-to-video-720-4'           => 80,
                'fal-ai/sora-2/image-to-video-720-8'           => 160,
                'fal-ai/sora-2/image-to-video-720-12'          => 240,
                'fal-ai/sora-2/text-to-video-720-4'            => 80,
                'fal-ai/sora-2/text-to-video-720-8'            => 160,
                'fal-ai/sora-2/text-to-video-720-12'           => 240,
                'fal-ai/sora-2/image-to-video/pro-720-4'       => 240,
                'fal-ai/sora-2/image-to-video/pro-720-8'       => 480,
                'fal-ai/sora-2/image-to-video/pro-720-12'      => 720,
                'fal-ai/sora-2/image-to-video/pro-1080-4'      => 400,
                'fal-ai/sora-2/image-to-video/pro-1080-8'      => 800,
                'fal-ai/sora-2/image-to-video/pro-1080-12'     => 1200,
                'fal-ai/sora-2/text-to-video/pro-720-4'        => 240,
                'fal-ai/sora-2/text-to-video/pro-720-8'        => 480,
                'fal-ai/sora-2/text-to-video/pro-720-12'       => 720,
                'fal-ai/sora-2/text-to-video/pro-1080-4'       => 400,
                'fal-ai/sora-2/text-to-video/pro-1080-8'       => 800,
                'fal-ai/sora-2/text-to-video/pro-1080-12'      => 1200,
                ...self::happyhorseWan27AndGeminiOmniVideoCredits()['fal_ai'],
            ],
        ];
    }

    /**
     * HappyHorse, Wan 2.7 video, and Gemini Omni Video credits (fal_ai engine).
     * Used by user/plan maintenance commands to merge into existing records.
     *
     * @return array<string, array<string, float|int>>
     */
    public static function happyhorseWan27AndGeminiOmniVideoCredits(): array
    {
        return [
            'fal_ai' => [
                'happyhorse/text-to-video-720p'       => 28,
                'happyhorse/text-to-video-1080p'      => 48,
                'happyhorse/image-to-video-720p'      => 28,
                'happyhorse/image-to-video-1080p'     => 48,
                'happyhorse/reference-to-video-720p'  => 28,
                'happyhorse/reference-to-video-1080p' => 48,
                'happyhorse/video-edit-720p'          => 28,
                'happyhorse/video-edit-1080p'         => 48,
                'wan/2-7-text-to-video-720p'          => 16,
                'wan/2-7-text-to-video-1080p'         => 24,
                'wan/2-7-image-to-video-720p'         => 16,
                'wan/2-7-image-to-video-1080p'        => 24,
                'wan/2-7-r2v-720p'                    => 16,
                'wan/2-7-r2v-1080p'                   => 24,
                'wan/2-7-videoedit-720p'              => 16,
                'wan/2-7-videoedit-1080p'             => 24,
                'gemini-omni-video-4s-720p'           => 120,
                'gemini-omni-video-4s-1080p'          => 120,
                'gemini-omni-video-6s-720p'           => 120,
                'gemini-omni-video-6s-1080p'          => 120,
                'gemini-omni-video-8s-720p'           => 120,
                'gemini-omni-video-8s-1080p'          => 120,
                'gemini-omni-video-10s-720p'          => 120,
                'gemini-omni-video-10s-1080p'         => 120,
                'gemini-omni-video-4s-4k'             => 180,
                'gemini-omni-video-6s-4k'             => 180,
                'gemini-omni-video-8s-4k'             => 180,
                'gemini-omni-video-10s-4k'            => 180,
            ],
        ];
    }

    /**
     * @return array<string, array<string, array{credit: float, isUnlimited: bool}>>
     */
    public static function buildAiModels(array $baseAiModels): array
    {
        $aiModels = $baseAiModels;

        foreach (self::wordAndUtilityCredits() as $slug => $credit) {
            try {
                $enum = EntityEnum::fromSlug($slug);
            } catch (RuntimeException) {
                continue;
            }

            $engine = $enum->engine()->slug();
            $modelSlug = $enum->slug();
            $aiModels[$engine] ??= [];
            $aiModels[$engine][$modelSlug] = [
                'credit'      => (float) $credit,
                'isUnlimited' => false,
            ];
        }

        foreach ([self::imageModelCredits(), self::videoModelCredits()] as $group) {
            foreach ($group as $engine => $models) {
                $aiModels[$engine] ??= [];
                foreach ($models as $model => $credit) {
                    $aiModels[$engine][$model] = [
                        'credit'      => (float) $credit,
                        'isUnlimited' => false,
                    ];
                }
            }
        }

        return $aiModels;
    }
}
