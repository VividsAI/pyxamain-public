<?php

namespace App\Extensions\SocialMediaAgent\System\Console\Commands;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Services\PendingSocialMediaAgentMediaPollService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use App\Helpers\Classes\Helper;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class CheckPendingVideosCommand extends Command
{
    protected $signature = 'social-media-agent:check-pending-videos
                            {--post= : Check a specific post ID}
                            {--timeout=30 : Maximum age in minutes for pending videos}';

    protected $description = 'Check status of pending video generations and store completed videos';

    public function __construct(
        protected PendingSocialMediaAgentMediaPollService $pollService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (Helper::appIsDemo()) {
            return 1;
        }

        $this->info('🎬 Checking pending video generations...');

        $postId = $this->option('post');
        $timeoutMinutes = (int) $this->option('timeout');

        Log::info('social-media-agent:check-pending-videos started', [
            'post_option'     => $postId,
            'timeout_minutes' => $timeoutMinutes,
        ]);

        $posts = $this->getPendingVideoPosts($postId, $timeoutMinutes);

        if ($posts->isEmpty()) {
            $this->info('No pending videos to check.');
            Log::info('social-media-agent:check-pending-videos finished', [
                'status' => 'no_pending_posts',
            ]);

            return self::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) with pending videos.");

        $completed = 0;
        $failed = 0;
        $stillPending = 0;

        foreach ($posts as $post) {
            $this->line('');
            $this->info("Checking Post ID: {$post->id}");
            $this->line("  Request ID: {$post->video_request_id}");

            try {
                SocialMediaAgentPollJobDispatcher::dispatchVideoPollIfIdle($post);

                if (SocialMediaAgentPollJobDispatcher::isVideoPollInProgress($post->fresh())) {
                    $stillPending++;
                    $this->line('  • Poll job active, skipping inline check');

                    continue;
                }

                $this->pollService->pollVideoPost($post);
                $post->refresh();

                if ($post->video_status === 'completed') {
                    $completed++;
                    $videoUrls = $post->video_urls ?? [];
                    $videoUrl = end($videoUrls) ?: '';
                    $this->info('  ✓ Video stored');
                    if ($videoUrl) {
                        $this->line("    Video URL: {$videoUrl}");
                    }
                } elseif ($post->video_status === 'failed') {
                    $failed++;
                    $this->warn('  ✗ Video generation failed');
                } else {
                    $stillPending++;
                    $this->line('  • Still processing...');
                }
            } catch (Exception $e) {
                $failed++;
                $this->error("  ✗ Error: {$e->getMessage()}");
                Log::error("CheckPendingVideos error for post {$post->id}", [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }

        $this->line('');
        $this->info("✅ Completed: {$completed}");
        $this->warn("⏳ Still Pending: {$stillPending}");

        if ($failed > 0) {
            $this->error("❌ Failed: {$failed}");
        }

        Log::info('social-media-agent:check-pending-videos finished', [
            'completed'     => $completed,
            'still_pending' => $stillPending,
            'failed'        => $failed,
        ]);

        return self::SUCCESS;
    }

    protected function getPendingVideoPosts(?string $postId, int $timeoutMinutes): null|Collection|array|SocialMediaAgentPost
    {
        $query = SocialMediaAgentPost::query()
            ->whereNotNull('video_request_id')
            ->whereIn('video_status', ['pending', 'generating']);

        if ($postId) {
            $query->where('id', $postId);
        } else {
            $query->where('created_at', '<=', now()->subMinute())
                ->where('created_at', '>=', now()->subMinutes($timeoutMinutes));
        }

        return $query->with('agent.user')->get()->filter(
            static fn (SocialMediaAgentPost $post): bool => ! data_get($post->ai_metadata, 'shared_content')
                || (bool) data_get($post->ai_metadata, 'shared_content_primary')
        )->values();
    }
}
