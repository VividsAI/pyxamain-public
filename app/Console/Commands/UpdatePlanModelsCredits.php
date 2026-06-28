<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Support\PlanPerModelCreditMaps;
use Illuminate\Console\Command;

class UpdatePlanModelsCredits extends Command
{
    protected $signature = 'credits:update-plan-models
                            {--dry-run : Preview only}
                            {--chunk=200 : Plans per batch}';

    protected $description = 'Update plan ai_models credits for image and video engines based on hard-coded per-model maps';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Updating plan ai_models credits for image and video models');

        if ($dryRun) {
            $this->warn('DRY RUN enabled');
        }

        $imageCredits = $this->getImageModelCredits();
        $videoCredits = $this->getVideoModelCredits();

        $perModelCredits = [];

        foreach ([$imageCredits, $videoCredits] as $group) {
            foreach ($group as $engine => $models) {
                $perModelCredits[$engine] = array_merge($perModelCredits[$engine] ?? [], $models);
            }
        }

        $totalModels = collect($perModelCredits)->map(fn ($models) => count($models))->sum();
        $this->info("Found {$totalModels} models with explicit credits across " . count($perModelCredits) . ' engines');

        Plan::chunkById($chunk, function ($plans) use ($perModelCredits, $dryRun) {
            foreach ($plans as $plan) {
                $aiModels = $plan->ai_models ?? [];

                if (! is_array($aiModels) || empty($aiModels)) {
                    continue;
                }

                $changed = false;

                foreach ($perModelCredits as $engine => $engineModels) {
                    $aiModels[$engine] ??= [];

                    foreach ($engineModels as $model => $modelCredit) {
                            $aiModels[$engine][$model] = [
                                'credit'      => (float) $modelCredit,
                                'isUnlimited' => false,
                            ];
                            $changed = true;
                        
                    }
                }

                if ($changed) {
                    if ($dryRun) {
                        $this->line("Would update plan ID {$plan->id}");
                    } else {
                        $plan->ai_models = $aiModels;
                        $plan->saveQuietly();
                        $this->line("Updated plan ID {$plan->id}");
                    }
                }
            }
        });

        $this->info('Plan ai_models credits update completed.');

        return self::SUCCESS;
    }

    /**
     * Image model credits copied from AddImageModelsCredits.
     */
    private function getImageModelCredits(): array
    {
        return [
            'piapi' => [
              'midjourney'  => 28,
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
            ],
        ];
    }

    /**
     * Video model credits copied from AddVideoModelsCredits.
     */
    private function getVideoModelCredits(): array
    {
        return [
            'fal_ai' => [
                // VEO 3.1 Fast / Quality
                'veo3__1/fast/text-to-video'        => 20,
                'veo3__1/fast/image-to-video'       => 20,
                'veo3__1/fast/reference-to-video'   => 20,
                'veo3__1/quality/text-to-video'     => 150,
                'veo3__1/quality/image-to-video'    => 150,

                // Luma Dream Machine
                'luma-dream-machine-5s'             => 50,
                'luma-dream-machine-10s'            => 100,

                // Wan 2.6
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

                // InfiniTalk
                'infinitalk-from-audio-480p'        => 3,
                'infinitalk-from-audio-720p'        => 12,

                // Kling AI Avatar
                'kling-ai-avatar-standard'          => 8,
                'kling-ai-avatar-pro'               => 16,

                // Kling 2.6 Motion Control
                'kling-2__6/motion-control-image-720p'  => 6,
                'kling-2__6/motion-control-image-1080p' => 9,
                'kling-2__6/motion-control-video-720p'  => 6,
                'kling-2__6/motion-control-video-1080p' => 9,

                // Kling 3 Video
                'kling-3/video-std-no-audio'        => 20,
                'kling-3/video-std-audio'           => 30,
                'kling-3/video-pro-no-audio'        => 27,
                'kling-3/video-pro-audio'           => 40,

                // ByteDance V1 Pro Image-to-Video
                'bytedance/v1-pro-image-to-video-5s-480p'   => 14,
                'bytedance/v1-pro-image-to-video-5s-720p'   => 30,
                'bytedance/v1-pro-image-to-video-5s-1080p'  => 70,
                'bytedance/v1-pro-image-to-video-10s-480p'  => 28,
                'bytedance/v1-pro-image-to-video-10s-720p'  => 60,
                'bytedance/v1-pro-image-to-video-10s-1080p' => 140,

                // ByteDance V1 Pro Fast Image-to-Video
                'bytedance/v1-pro-fast-image-to-video-5s-720p'   => 16,
                'bytedance/v1-pro-fast-image-to-video-5s-1080p'  => 36,
                'bytedance/v1-pro-fast-image-to-video-10s-720p'  => 36,
                'bytedance/v1-pro-fast-image-to-video-10s-1080p' => 72,

                // ByteDance V1 Pro Text-to-Video
                'bytedance/v1-pro-text-to-video-5s-480p'    => 14,
                'bytedance/v1-pro-text-to-video-5s-720p'    => 30,
                'bytedance/v1-pro-text-to-video-5s-1080p'   => 70,
                'bytedance/v1-pro-text-to-video-10s-480p'   => 28,
                'bytedance/v1-pro-text-to-video-10s-720p'   => 60,
                'bytedance/v1-pro-text-to-video-10s-1080p'  => 140,

                // ByteDance V1 Lite Image-to-Video
                'bytedance/v1-lite-image-to-video-5s-480p'  => 10,
                'bytedance/v1-lite-image-to-video-5s-720p'  => 23,
                'bytedance/v1-lite-image-to-video-5s-1080p' => 50,
                'bytedance/v1-lite-image-to-video-10s-480p' => 20,
                'bytedance/v1-lite-image-to-video-10s-720p' => 45,
                'bytedance/v1-lite-image-to-video-10s-1080p'=> 100,

                // ByteDance V1 Lite Text-to-Video
                'bytedance/v1-lite-text-to-video-5s-480p'   => 10,
                'bytedance/v1-lite-text-to-video-5s-720p'   => 23,
                'bytedance/v1-lite-text-to-video-5s-1080p'  => 50,
                'bytedance/v1-lite-text-to-video-10s-480p'  => 20,
                'bytedance/v1-lite-text-to-video-10s-720p'  => 45,
                'bytedance/v1-lite-text-to-video-10s-1080p' => 100,

                // Midjourney API Image-to-Video
                'features/mj-api'                     => 60,

                // Runway
                'runway-text-to-video-5s-720p'       => 12,
                'runway-text-to-video-5s-1080p'      => 30,
                'runway-text-to-video-10s-720p'      => 30,
                'runway-image-to-video-5s-720p'      => 12,
                'runway-image-to-video-5s-1080p'     => 30,
                'runway-image-to-video-10s-720p'     => 30,

                // Fal Sora 2 (image/text to video, fast + pro)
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

                'luma-ray2-540p-5s'    => 80,
                'luma-ray2-540p-9s'    => 150,
                'luma-ray2-720p-5s'    => 150,
                'luma-ray2-720p-9s'    => 260,
                'luma-ray2-1080p-5s'   => 175,
                'luma-ray2-1080p-9s'   => 310,
                'luma-ray2-4k-5s'      => 200,
                'luma-ray2-4k-9s'      => 350,

                // Luma Labs – Ray-Flash-2 (faster / cheaper tier)
                'luma-ray-flash2-540p-5s'  => 30,
                'luma-ray-flash2-540p-9s'  => 50,
                'luma-ray-flash2-720p-5s'  => 50,
                'luma-ray-flash2-720p-9s'  => 90,
                'luma-ray-flash2-1080p-5s' => 80,
                'luma-ray-flash2-1080p-9s' => 150,
                'luma-ray-flash2-4k-5s'    => 100,
                'luma-ray-flash2-4k-9s'    => 180,
                ...PlanPerModelCreditMaps::happyhorseWan27AndGeminiOmniVideoCredits()['fal_ai'],
            ],
        ];
    }
}

