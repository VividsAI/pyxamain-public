<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemoveVideoModelsCredits extends Command
{
    protected $signature = 'credits:remove-video-models
                            {--dry-run : Preview only}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Remove Sora, VEO, Luma, Kling, Wan 2.6, Infinitalk, and other video models from entity_credits';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Removing video models from entity_credits');

        if ($dryRun) {
            $this->warn('DRY RUN enabled');
        }

        $models = [
            'openai' => [
                'sora-2-10s-720x1280','sora-2-10s-1280x720','sora-2-10s-1024x1792','sora-2-10s-1792x1024',
                'sora-2-15s-720x1280','sora-2-15s-1280x720','sora-2-15s-1024x1792','sora-2-15s-1792x1024',
                'sora-2-pro-10s-720x1280','sora-2-pro-10s-1280x720','sora-2-pro-10s-1024x1792','sora-2-pro-10s-1792x1024',
                'sora-2-pro-15s-720x1280','sora-2-pro-15s-1280x720','sora-2-pro-15s-1024x1792','sora-2-pro-15s-1792x1024',
                'sora-2-pro-storyboard-10s-720x1280','sora-2-pro-storyboard-10s-1280x720',
                'sora-2-pro-storyboard-10s-1024x1792','sora-2-pro-storyboard-10s-1792x1024',
                'sora-2-pro-storyboard-15s-720x1280','sora-2-pro-storyboard-15s-1280x720',
                'sora-2-pro-storyboard-15s-1024x1792','sora-2-pro-storyboard-15s-1792x1024',
                'sora-2-pro-storyboard-25s-720x1280','sora-2-pro-storyboard-25s-1280x720',
                'sora-2-pro-storyboard-25s-1024x1792','sora-2-pro-storyboard-25s-1792x1024',
            ],

            'fal_ai' => [
                'veo3__1/fast/text-to-video/16-9',
                'veo3__1/fast/text-to-video/9-16',
                'veo3__1/fast/image-to-video/16-9',
                'veo3__1/fast/image-to-video/9-16',
                'veo3__1/fast/reference-to-video/16-9',
                'veo3__1/fast/reference-to-video/9-16',

                'luma-dream-machine-5s-9x16','luma-dream-machine-5s-3x4','luma-dream-machine-5s-1x1',
                'luma-dream-machine-5s-4x3','luma-dream-machine-5s-16x9','luma-dream-machine-5s-21x9',
                'luma-dream-machine-10s-9x16','luma-dream-machine-10s-3x4','luma-dream-machine-10s-1x1',
                'luma-dream-machine-10s-4x3','luma-dream-machine-10s-16x9','luma-dream-machine-10s-21x9',

                'kling-2__5-turbo/pro/text-to-video-5s-16x9-std','kling-2__5-turbo/pro/text-to-video-5s-16x9-pro',
                'kling-2__5-turbo/pro/text-to-video-5s-9x16-std','kling-2__5-turbo/pro/text-to-video-5s-9x16-pro',
                'kling-2__5-turbo/pro/text-to-video-5s-1x1-std','kling-2__5-turbo/pro/text-to-video-5s-1x1-pro',
                'kling-2__5-turbo/pro/text-to-video-10s-16x9-std','kling-2__5-turbo/pro/text-to-video-10s-16x9-pro',
                'kling-2__5-turbo/pro/text-to-video-10s-9x16-std','kling-2__5-turbo/pro/text-to-video-10s-9x16-pro',
                'kling-2__5-turbo/pro/text-to-video-10s-1x1-std','kling-2__5-turbo/pro/text-to-video-10s-1x1-pro',
                'kling-2__5-turbo/pro/image-to-video-5s-16x9-std','kling-2__5-turbo/pro/image-to-video-5s-16x9-pro',
                'kling-2__5-turbo/pro/image-to-video-5s-9x16-std','kling-2__5-turbo/pro/image-to-video-5s-9x16-pro',
                'kling-2__5-turbo/pro/image-to-video-5s-1x1-std','kling-2__5-turbo/pro/image-to-video-5s-1x1-pro',
                'kling-2__5-turbo/pro/image-to-video-10s-16x9-std','kling-2__5-turbo/pro/image-to-video-10s-16x9-pro',
                'kling-2__5-turbo/pro/image-to-video-10s-9x16-std','kling-2__5-turbo/pro/image-to-video-10s-9x16-pro',
                'kling-2__5-turbo/pro/image-to-video-10s-1x1-std','kling-2__5-turbo/pro/image-to-video-10s-1x1-pro',

                'wan-2-6-text-to-video',
                'wan-2-6-text-to-video-5s-720p','wan-2-6-text-to-video-5s-1080p',
                'wan-2-6-text-to-video-10s-720p','wan-2-6-text-to-video-10s-1080p',
                'wan-2-6-text-to-video-15s-720p','wan-2-6-text-to-video-15s-1080p',

                'wan-2-6-image-to-video',
                'wan-2-6-image-to-video-5s-720p','wan-2-6-image-to-video-5s-1080p',
                'wan-2-6-image-to-video-10s-720p','wan-2-6-image-to-video-10s-1080p',
                'wan-2-6-image-to-video-15s-720p','wan-2-6-image-to-video-15s-1080p',

                'wan-2-6-video-to-video',
                'wan-2-6-video-to-video-5s-720p','wan-2-6-video-to-video-5s-1080p',
                'wan-2-6-video-to-video-10s-720p','wan-2-6-video-to-video-10s-1080p',

                'infinitalk-from-audio',
                'infinitalk-from-audio-480p','infinitalk-from-audio-720p',

                'kling-ai-avatar-standard',
                'kling-ai-avatar-pro',

                'kling-2__6/motion-control',
                'kling-2__6/motion-control-image-720p','kling-2__6/motion-control-image-1080p',
                'kling-2__6/motion-control-video-720p','kling-2__6/motion-control-video-1080p',

                'bytedance/v1-pro-image-to-video',
                'bytedance/v1-pro-image-to-video-5s-480p','bytedance/v1-pro-image-to-video-5s-720p','bytedance/v1-pro-image-to-video-5s-1080p',
                'bytedance/v1-pro-image-to-video-10s-480p','bytedance/v1-pro-image-to-video-10s-720p','bytedance/v1-pro-image-to-video-10s-1080p',
                'bytedance/v1-pro-fast-image-to-video',
                'bytedance/v1-pro-fast-image-to-video-5s-480p','bytedance/v1-pro-fast-image-to-video-5s-720p','bytedance/v1-pro-fast-image-to-video-5s-1080p',
                'bytedance/v1-pro-fast-image-to-video-10s-480p','bytedance/v1-pro-fast-image-to-video-10s-720p','bytedance/v1-pro-fast-image-to-video-10s-1080p',
                'bytedance/v1-pro-text-to-video',
                'bytedance/v1-pro-text-to-video-5s-480p-21x9','bytedance/v1-pro-text-to-video-5s-480p-16x9','bytedance/v1-pro-text-to-video-5s-480p-4x3','bytedance/v1-pro-text-to-video-5s-480p-1x1','bytedance/v1-pro-text-to-video-5s-480p-3x4','bytedance/v1-pro-text-to-video-5s-480p-9x16',
                'bytedance/v1-pro-text-to-video-5s-720p-21x9','bytedance/v1-pro-text-to-video-5s-720p-16x9','bytedance/v1-pro-text-to-video-5s-720p-4x3','bytedance/v1-pro-text-to-video-5s-720p-1x1','bytedance/v1-pro-text-to-video-5s-720p-3x4','bytedance/v1-pro-text-to-video-5s-720p-9x16',
                'bytedance/v1-pro-text-to-video-5s-1080p-21x9','bytedance/v1-pro-text-to-video-5s-1080p-16x9','bytedance/v1-pro-text-to-video-5s-1080p-4x3','bytedance/v1-pro-text-to-video-5s-1080p-1x1','bytedance/v1-pro-text-to-video-5s-1080p-3x4','bytedance/v1-pro-text-to-video-5s-1080p-9x16',
                'bytedance/v1-pro-text-to-video-10s-480p-21x9','bytedance/v1-pro-text-to-video-10s-480p-16x9','bytedance/v1-pro-text-to-video-10s-480p-4x3','bytedance/v1-pro-text-to-video-10s-480p-1x1','bytedance/v1-pro-text-to-video-10s-480p-3x4','bytedance/v1-pro-text-to-video-10s-480p-9x16',
                'bytedance/v1-pro-text-to-video-10s-720p-21x9','bytedance/v1-pro-text-to-video-10s-720p-16x9','bytedance/v1-pro-text-to-video-10s-720p-4x3','bytedance/v1-pro-text-to-video-10s-720p-1x1','bytedance/v1-pro-text-to-video-10s-720p-3x4','bytedance/v1-pro-text-to-video-10s-720p-9x16',
                'bytedance/v1-pro-text-to-video-10s-1080p-21x9','bytedance/v1-pro-text-to-video-10s-1080p-16x9','bytedance/v1-pro-text-to-video-10s-1080p-4x3','bytedance/v1-pro-text-to-video-10s-1080p-1x1','bytedance/v1-pro-text-to-video-10s-1080p-3x4','bytedance/v1-pro-text-to-video-10s-1080p-9x16',

                'bytedance/v1-lite-image-to-video',
                'bytedance/v1-lite-image-to-video-5s-480p','bytedance/v1-lite-image-to-video-5s-720p','bytedance/v1-lite-image-to-video-5s-1080p',
                'bytedance/v1-lite-image-to-video-10s-480p','bytedance/v1-lite-image-to-video-10s-720p','bytedance/v1-lite-image-to-video-10s-1080p',

                'bytedance/v1-lite-text-to-video',
                'bytedance/v1-lite-text-to-video-5s-480p-16x9','bytedance/v1-lite-text-to-video-5s-480p-4x3','bytedance/v1-lite-text-to-video-5s-480p-1x1','bytedance/v1-lite-text-to-video-5s-480p-3x4','bytedance/v1-lite-text-to-video-5s-480p-9x16','bytedance/v1-lite-text-to-video-5s-480p-9x21',
                'bytedance/v1-lite-text-to-video-5s-720p-16x9','bytedance/v1-lite-text-to-video-5s-720p-4x3','bytedance/v1-lite-text-to-video-5s-720p-1x1','bytedance/v1-lite-text-to-video-5s-720p-3x4','bytedance/v1-lite-text-to-video-5s-720p-9x16','bytedance/v1-lite-text-to-video-5s-720p-9x21',
                'bytedance/v1-lite-text-to-video-5s-1080p-16x9','bytedance/v1-lite-text-to-video-5s-1080p-4x3','bytedance/v1-lite-text-to-video-5s-1080p-1x1','bytedance/v1-lite-text-to-video-5s-1080p-3x4','bytedance/v1-lite-text-to-video-5s-1080p-9x16','bytedance/v1-lite-text-to-video-5s-1080p-9x21',
                'bytedance/v1-lite-text-to-video-10s-480p-16x9','bytedance/v1-lite-text-to-video-10s-480p-4x3','bytedance/v1-lite-text-to-video-10s-480p-1x1','bytedance/v1-lite-text-to-video-10s-480p-3x4','bytedance/v1-lite-text-to-video-10s-480p-9x16','bytedance/v1-lite-text-to-video-10s-480p-9x21',
                'bytedance/v1-lite-text-to-video-10s-720p-16x9','bytedance/v1-lite-text-to-video-10s-720p-4x3','bytedance/v1-lite-text-to-video-10s-720p-1x1','bytedance/v1-lite-text-to-video-10s-720p-3x4','bytedance/v1-lite-text-to-video-10s-720p-9x16','bytedance/v1-lite-text-to-video-10s-720p-9x21',
                'bytedance/v1-lite-text-to-video-10s-1080p-16x9','bytedance/v1-lite-text-to-video-10s-1080p-4x3','bytedance/v1-lite-text-to-video-10s-1080p-1x1','bytedance/v1-lite-text-to-video-10s-1080p-3x4','bytedance/v1-lite-text-to-video-10s-1080p-9x16','bytedance/v1-lite-text-to-video-10s-1080p-9x21',

                'features/mj-api',

                'runway-text-to-video',
                'runway-text-to-video-5s-720p-16x9','runway-text-to-video-5s-720p-9x16','runway-text-to-video-5s-720p-1x1','runway-text-to-video-5s-720p-4x3','runway-text-to-video-5s-720p-3x4',
                'runway-text-to-video-5s-1080p-16x9','runway-text-to-video-5s-1080p-9x16','runway-text-to-video-5s-1080p-1x1','runway-text-to-video-5s-1080p-4x3','runway-text-to-video-5s-1080p-3x4',
                'runway-text-to-video-10s-720p-16x9','runway-text-to-video-10s-720p-9x16','runway-text-to-video-10s-720p-1x1','runway-text-to-video-10s-720p-4x3','runway-text-to-video-10s-720p-3x4',
                'runway-text-to-video-10s-1080p-16x9','runway-text-to-video-10s-1080p-9x16','runway-text-to-video-10s-1080p-1x1','runway-text-to-video-10s-1080p-4x3','runway-text-to-video-10s-1080p-3x4',

                'runway-image-to-video',
                'runway-image-to-video-5s-720p-16x9','runway-image-to-video-5s-720p-9x16','runway-image-to-video-5s-720p-1x1','runway-image-to-video-5s-720p-4x3','runway-image-to-video-5s-720p-3x4',
                'runway-image-to-video-5s-1080p-16x9','runway-image-to-video-5s-1080p-9x16','runway-image-to-video-5s-1080p-1x1','runway-image-to-video-5s-1080p-4x3','runway-image-to-video-5s-1080p-3x4',
                'runway-image-to-video-10s-720p-16x9','runway-image-to-video-10s-720p-9x16','runway-image-to-video-10s-720p-1x1','runway-image-to-video-10s-720p-4x3','runway-image-to-video-10s-720p-3x4',
                'runway-image-to-video-10s-1080p-16x9','runway-image-to-video-10s-1080p-9x16','runway-image-to-video-10s-1080p-1x1','runway-image-to-video-10s-1080p-4x3','runway-image-to-video-10s-1080p-3x4','runway-image-to-video-10s-1080p','runway-text-to-video-10s-1080p'
            ],
        ];

        User::chunkById($chunk, function ($users) use ($models, $dryRun) {
            DB::transaction(function () use ($users, $models, $dryRun) {
                foreach ($users as $user) {
                    $credits = $user->entity_credits ?? [];
                    $changed = false;

                    foreach ($models as $engine => $engineModels) {
                        if (! isset($credits[$engine])) {
                            continue;
                        }
                        foreach ($engineModels as $model) {
                            if (isset($credits[$engine][$model])) {
                                unset($credits[$engine][$model]);
                                $changed = true;
                            }
                        }
                        if (isset($credits[$engine]) && empty($credits[$engine])) {
                            unset($credits[$engine]);
                        }
                    }

                    if ($changed && ! $dryRun) {
                        $user->updateQuietly([
                            'entity_credits' => $credits,
                        ]);
                    }
                }
            });
        });

        $this->info('Video models removed successfully.');
        return self::SUCCESS;
    }
}
