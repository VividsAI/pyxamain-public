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

class CheckPendingImagesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'social-media-agent:check-pending-images
                            {--post= : Check a specific post ID}
                            {--timeout=30 : Maximum age in minutes for pending images}';

    /**
     * The console command description.
     */
    protected $description = 'Check status of pending image generations and download completed images';

    public function __construct(
        protected PendingSocialMediaAgentMediaPollService $pollService
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (Helper::appIsDemo()) {
            return 1;
        }

        $this->info('🖼️  Checking pending image generations...');

        $postId = $this->option('post');
        $timeoutMinutes = (int) $this->option('timeout');

        Log::info('social-media-agent:check-pending-images started', [
            'post_option'     => $postId,
            'timeout_minutes' => $timeoutMinutes,
        ]);

        $posts = $this->getPendingImagePosts($postId, $timeoutMinutes);

        if ($posts->isEmpty()) {
            $this->info('No pending images to check.');
            Log::info('social-media-agent:check-pending-images finished', [
                'status' => 'no_pending_posts',
            ]);

            return self::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) with pending images.");

        $completed = 0;
        $failed = 0;
        $stillPending = 0;

        foreach ($posts as $post) {
            $this->line('');
            $this->info("Checking Post ID: {$post->id}");
            $this->line("  Request ID: {$post->image_request_id}");
            $this->line('  Image Model: ' . ($post->image_model ?? 'default'));

            try {
                SocialMediaAgentPollJobDispatcher::dispatchImagePollIfIdle($post);

                if (SocialMediaAgentPollJobDispatcher::isImagePollInProgress($post->fresh())) {
                    $stillPending++;
                    $this->line('  • Poll job active, skipping inline check');

                    continue;
                }

                $this->pollService->pollImagePost($post);
                $post->refresh();

                if ($post->image_status === 'completed') {
                    $completed++;
                    $mediaUrls = $post->media_urls ?? [];
                    $imageUrl = end($mediaUrls) ?: '';
                    $this->info('  ✓ Image downloaded and stored');
                    if ($imageUrl) {
                        $this->line("    Image URL: {$imageUrl}");
                    }
                } elseif ($post->image_status === 'failed') {
                    $failed++;
                    $this->warn('  ✗ Image generation failed');
                } else {
                    $stillPending++;
                    $this->line('  • Still processing...');
                }
            } catch (Exception $e) {
                $failed++;
                $this->error("  ✗ Error: {$e->getMessage()}");
                Log::error("CheckPendingImages error for post {$post->id}", [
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

        Log::info('social-media-agent:check-pending-images finished', [
            'completed'     => $completed,
            'still_pending' => $stillPending,
            'failed'        => $failed,
        ]);

        return self::SUCCESS;
    }

    /**
     * Get posts with pending image generations
     */
    protected function getPendingImagePosts(?string $postId, int $timeoutMinutes): null|Collection|array|SocialMediaAgentPost
    {
        $query = SocialMediaAgentPost::query()
            ->whereNotNull('image_request_id')
            ->whereIn('image_status', ['pending', 'generating']);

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
