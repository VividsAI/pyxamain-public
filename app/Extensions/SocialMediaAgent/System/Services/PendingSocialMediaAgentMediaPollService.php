<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentCreditService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory;
use Illuminate\Support\Carbon;
use Throwable;

class PendingSocialMediaAgentMediaPollService
{
    /** ~30 min at 45s release backoff; stay below jobs.attempts tinyint max (255). */
    public const MAX_QUEUE_POLL_ATTEMPTS = 40;

    public const HTTP_PROVIDER_POLL_SECONDS = 30;

    /** Browser polls image/video status this often (ms) — keep in sync with views. */
    public const HTTP_STATUS_POLL_INTERVAL_MS = 8000;

    /** ~30 min at HTTP_STATUS_POLL_INTERVAL_MS (matches queue poll window). */
    public const HTTP_STATUS_POLL_MAX_ATTEMPTS = 225;

    public function __construct(
        protected ImageGenerationService $imageService,
        protected VideoGenerationService $videoService
    ) {}

    /**
     * @return bool True when the post image is still pending after this poll.
     */
    public function pollImagePost(SocialMediaAgentPost $post, bool $forceProviderCheck = true): bool
    {
        if (data_get($post->ai_metadata, 'shared_content') && ! data_get($post->ai_metadata, 'shared_content_primary')) {
            SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

            return false;
        }

        if (! $this->shouldPollImage($post)) {
            SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

            return false;
        }

        if (! $forceProviderCheck && ! $this->shouldSyncProvider($post, 'image')) {
            return true;
        }

        if ($post->image_model) {
            $this->imageService->setModel($post->image_model);
        }

        $post->loadMissing('agent');

        $result = $this->imageService->checkStatus(
            (string) $post->image_request_id,
            (int) ($post->agent?->user_id ?? 0) ?: null
        );

        $this->touchProviderPoll($post, 'image');

        $outcome = $this->applyImagePollResult($post, $result);

        $post->refresh();

        if ($outcome !== 'pending') {
            SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

            return false;
        }

        return true;
    }

    /**
     * @return bool True when the post video is still pending after this poll.
     */
    public function pollVideoPost(SocialMediaAgentPost $post, bool $forceProviderCheck = true): bool
    {
        if (data_get($post->ai_metadata, 'shared_content') && ! data_get($post->ai_metadata, 'shared_content_primary')) {
            SocialMediaAgentPollJobDispatcher::clearVideoPollInProgress($post);

            return false;
        }

        if (! $this->shouldPollVideo($post)) {
            SocialMediaAgentPollJobDispatcher::clearVideoPollInProgress($post);

            return false;
        }

        if (! $forceProviderCheck && ! $this->shouldSyncProvider($post, 'video')) {
            return true;
        }

        $result = $this->videoService->checkStatus((string) $post->video_request_id);

        $this->touchProviderPoll($post, 'video');

        $outcome = $this->applyVideoPollResult($post, $result);

        $post->refresh();

        if ($outcome !== 'pending') {
            SocialMediaAgentPollJobDispatcher::clearVideoPollInProgress($post);

            return false;
        }

        return true;
    }

    public function recoverStuckImagePost(SocialMediaAgentPost $post): void
    {
        if (! in_array((string) $post->image_status, ['pending', 'generating'], true)) {
            return;
        }

        if (! empty($post->image_request_id)) {
            SocialMediaAgentPollJobDispatcher::dispatchImagePollIfIdle($post);

            return;
        }

        if ($post->created_at && $post->created_at->lt(now()->subMinutes(20))) {
            $this->markImageFailed($post, __('Image generation timed out. Please try again.'));
        }
    }

    public function recoverStuckVideoPost(SocialMediaAgentPost $post): void
    {
        if (! in_array((string) $post->video_status, ['pending', 'generating'], true)) {
            return;
        }

        if (! empty($post->video_request_id)) {
            SocialMediaAgentPollJobDispatcher::dispatchVideoPollIfIdle($post);

            return;
        }

        if ($post->created_at && $post->created_at->lt(now()->subMinutes(20))) {
            $this->markVideoFailed($post, __('Video generation timed out. Please try again.'));
        }
    }

    public function failImagePollQueueAttemptLimit(SocialMediaAgentPost $post): void
    {
        SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

        if (! $this->shouldPollImage($post)) {
            return;
        }

        $this->markImageFailed($post, __('Image generation timed out. Please try again.'));
    }

    public function failVideoPollQueueAttemptLimit(SocialMediaAgentPost $post): void
    {
        SocialMediaAgentPollJobDispatcher::clearVideoPollInProgress($post);

        if (! $this->shouldPollVideo($post)) {
            return;
        }

        $this->markVideoFailed($post, __('Video generation timed out. Please try again.'));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return 'completed'|'failed'|'pending'
     */
    public function applyImagePollResult(SocialMediaAgentPost $post, array $result): string
    {
        if (! ($result['success'] ?? false)) {
            if ($this->isTransientPollResult($result)) {
                return 'pending';
            }

            if ($this->imageService->attemptFallbackForPost($post)) {
                SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post->fresh());

                return 'pending';
            }

            $this->markImageFailed(
                $post,
                (string) ($result['error'] ?? __('Image generation failed.'))
            );

            return 'failed';
        }

        $status = $result['status'] ?? 'pending';

        if ($status === 'completed' && isset($result['image_url'])) {
            $mediaUrls = $post->media_urls ?? [];
            $mediaUrls[] = $result['image_url'];

            $updates = SocialMediaAgentSharedPostFactory::buildImagePollUpdates($post, 'completed', $mediaUrls);
            $updates['error_message'] = null;
            SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

            return 'completed';
        }

        if ($status === 'failed') {
            if ($this->imageService->attemptFallbackForPost($post)) {
                SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post->fresh());

                return 'pending';
            }

            $this->markImageFailed(
                $post,
                (string) ($result['error'] ?? __('Image generation failed.'))
            );

            return 'failed';
        }

        $updates = SocialMediaAgentSharedPostFactory::buildImagePollUpdates($post, 'generating');
        SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

        return 'pending';
    }

    /**
     * @param  array<string, mixed>  $result
     * @return 'completed'|'failed'|'pending'
     */
    public function applyVideoPollResult(SocialMediaAgentPost $post, array $result): string
    {
        if (! ($result['success'] ?? false)) {
            if ($this->isTransientPollResult($result)) {
                return 'pending';
            }

            $this->markVideoFailed(
                $post,
                (string) ($result['error'] ?? __('Video generation failed.'))
            );

            return 'failed';
        }

        $status = $result['status'] ?? 'pending';

        if ($status === 'completed' && isset($result['video_url'])) {
            $videoUrls = $post->video_urls ?? [];
            $videoUrls[] = $result['video_url'];

            $updates = SocialMediaAgentSharedPostFactory::buildVideoPollUpdates($post, 'completed', $videoUrls);
            $updates['error_message'] = null;
            SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

            $this->syncSocialMediaVideo($post, $result['video_url']);

            return 'completed';
        }

        if ($status === 'failed') {
            $this->markVideoFailed(
                $post,
                (string) ($result['error'] ?? __('Video generation failed.'))
            );

            return 'failed';
        }

        $updates = SocialMediaAgentSharedPostFactory::buildVideoPollUpdates($post, 'generating');
        SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

        return 'pending';
    }

    protected function markImageFailed(SocialMediaAgentPost $post, string $message): void
    {
        $billingPost = SocialMediaAgentSharedPostFactory::resolveBillingPost($post);

        $updates = SocialMediaAgentSharedPostFactory::buildImagePollUpdates($post, 'failed');
        $updates['error_message'] = $message;
        SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);
        SocialMediaAgentCreditService::refundPostImageCredits($billingPost->fresh(['agent.user']));
    }

    protected function markVideoFailed(SocialMediaAgentPost $post, string $message): void
    {
        $billingPost = SocialMediaAgentSharedPostFactory::resolveBillingPost($post);

        $updates = SocialMediaAgentSharedPostFactory::buildVideoPollUpdates($post, 'failed');
        $updates['error_message'] = $message;
        SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);
        SocialMediaAgentCreditService::refundPostVideoCredits($billingPost->fresh(['agent.user']));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function isTransientPollResult(array $result): bool
    {
        if (($result['transient'] ?? false) === true) {
            return true;
        }

        return in_array((string) ($result['status'] ?? ''), ['pending', 'error'], true);
    }

    protected function shouldSyncProvider(SocialMediaAgentPost $post, string $type): bool
    {
        $last = data_get($post->ai_metadata, "poll.{$type}_last_provider_poll_at");

        if (! $last) {
            return true;
        }

        try {
            return now()->diffInSeconds(Carbon::parse($last)) >= self::HTTP_PROVIDER_POLL_SECONDS;
        } catch (Throwable) {
            return true;
        }
    }

    protected function touchProviderPoll(SocialMediaAgentPost $post, string $type): void
    {
        $metadata = $post->ai_metadata ?? [];
        $poll = $metadata['poll'] ?? [];

        $poll["{$type}_last_provider_poll_at"] = now()->toIso8601String();
        $metadata['poll'] = $poll;

        $post->update(['ai_metadata' => $metadata]);
    }

    protected function shouldPollImage(SocialMediaAgentPost $post): bool
    {
        return ! empty($post->image_request_id)
            && in_array($post->image_status, ['pending', 'generating'], true);
    }

    protected function shouldPollVideo(SocialMediaAgentPost $post): bool
    {
        return ! empty($post->video_request_id)
            && in_array($post->video_status, ['pending', 'generating'], true);
    }

    protected function syncSocialMediaVideo(SocialMediaAgentPost $post, string $videoPath): void
    {
        if (empty($post->platform_post_id)) {
            return;
        }

        $socialMediaPost = SocialMediaPost::find($post->platform_post_id);

        if (! $socialMediaPost) {
            return;
        }

        $socialMediaPost->update([
            'video' => $videoPath,
        ]);
    }
}
