<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddVideoModelsCredits extends Command
{
    protected $signature = 'credits:add-video-models
                            {--dry-run : Preview only}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Add Sora, VEO, Luma, Kling, Wan 2.6, InfiniTalk, ByteDance, Runway, and MJ API video models with per-model credits';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Adding video models with explicit per-model credits');

        if ($dryRun) {
            $this->warn('DRY RUN enabled');
        }

        $perModelCredits = [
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

                // Luma Labs – Ray-2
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
            ],
        ];

        User::chunkById($chunk, function ($users) use ($perModelCredits, $dryRun) {
            DB::transaction(function () use ($users, $perModelCredits, $dryRun) {
                foreach ($users as $user) {
                    $credits = $user->entity_credits ?? [];
                    $changed = false;

                    foreach ($perModelCredits as $engine => $engineModels) {
                        $credits[$engine] ??= [];

                        foreach ($engineModels as $model => $modelCredit) {
                            // model missing → create with explicit credit
                            $credits[$engine][$model] = [
                                'credit'      => $modelCredit,
                                'isUnlimited' => false,
                            ];
                            $changed = true;
                        }
                    }
                    if ($changed && ! $dryRun) {

                        $user->updateQuietly([
                            'entity_credits' => $credits,
                            'video_credits'  => $user->video_credits,
                        ]);
                    }
                }
            });
        });

        $this->info('All video models added successfully.');
        return self::SUCCESS;
    }
}