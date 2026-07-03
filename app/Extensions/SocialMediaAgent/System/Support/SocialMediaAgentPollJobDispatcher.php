<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMediaAgent\System\Jobs\PollSocialMediaAgentImageJob;
use App\Extensions\SocialMediaAgent\System\Jobs\PollSocialMediaAgentVideoJob;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use Illuminate\Support\Carbon;

class SocialMediaAgentPollJobDispatcher
{
    private const STALE_LOCK_MINUTES = 5;

    private const POLL_DELAY_SECONDS = 5;

    public static function dispatchPollsForPost(SocialMediaAgentPost $post): void
    {
        self::dispatchImagePollIfIdle($post);
        self::dispatchVideoPollIfIdle($post);
    }

    public static function dispatchImagePollIfIdle(SocialMediaAgentPost $post): bool
    {
        if (! self::shouldDispatchImagePoll($post)) {
            return false;
        }

        self::markImagePollInProgress($post);

        dispatch(new PollSocialMediaAgentImageJob($post->id, (string) $post->image_request_id))
            ->onQueue('social-media-agent')
            ->delay(now()->addSeconds(self::POLL_DELAY_SECONDS));

        return true;
    }

    public static function dispatchVideoPollIfIdle(SocialMediaAgentPost $post): bool
    {
        if (! self::shouldDispatchVideoPoll($post)) {
            return false;
        }

        self::markVideoPollInProgress($post);

        dispatch(new PollSocialMediaAgentVideoJob($post->id, (string) $post->video_request_id))
            ->onQueue('social-media-agent')
            ->delay(now()->addSeconds(self::POLL_DELAY_SECONDS));

        return true;
    }

    public static function isImagePollInProgress(SocialMediaAgentPost $post): bool
    {
        return self::isPollInProgress($post, 'image');
    }

    public static function isVideoPollInProgress(SocialMediaAgentPost $post): bool
    {
        return self::isPollInProgress($post, 'video');
    }

    public static function clearImagePollInProgress(SocialMediaAgentPost $post): void
    {
        self::clearPollInProgress($post, 'image');
    }

    public static function clearVideoPollInProgress(SocialMediaAgentPost $post): void
    {
        self::clearPollInProgress($post, 'video');
    }

    protected static function shouldDispatchImagePoll(SocialMediaAgentPost $post): bool
    {
        if (
            data_get($post->ai_metadata, 'shared_content')
            && ! data_get($post->ai_metadata, 'shared_content_primary')
        ) {
            return false;
        }

        if (empty($post->image_request_id)) {
            return false;
        }

        if (! in_array($post->image_status, ['pending', 'generating'], true)) {
            return false;
        }

        return ! self::isImagePollInProgress($post);
    }

    protected static function shouldDispatchVideoPoll(SocialMediaAgentPost $post): bool
    {
        if (
            data_get($post->ai_metadata, 'shared_content')
            && ! data_get($post->ai_metadata, 'shared_content_primary')
        ) {
            return false;
        }

        if (empty($post->video_request_id)) {
            return false;
        }

        if (! in_array($post->video_status, ['pending', 'generating'], true)) {
            return false;
        }

        return ! self::isVideoPollInProgress($post);
    }

    protected static function isPollInProgress(SocialMediaAgentPost $post, string $type): bool
    {
        $poll = data_get($post->ai_metadata, 'poll', []);

        if (empty($poll["{$type}_in_progress"])) {
            return false;
        }

        $dispatchedAt = $poll["{$type}_dispatched_at"] ?? null;

        if ($dispatchedAt === null) {
            return true;
        }

        try {
            return Carbon::parse($dispatchedAt)->gt(now()->subMinutes(self::STALE_LOCK_MINUTES));
        } catch (\Throwable) {
            return false;
        }
    }

    protected static function markImagePollInProgress(SocialMediaAgentPost $post): void
    {
        self::markPollInProgress($post, 'image');
    }

    protected static function markVideoPollInProgress(SocialMediaAgentPost $post): void
    {
        self::markPollInProgress($post, 'video');
    }

    protected static function markPollInProgress(SocialMediaAgentPost $post, string $type): void
    {
        $metadata = $post->ai_metadata ?? [];
        $poll = $metadata['poll'] ?? [];

        $poll["{$type}_in_progress"] = true;
        $poll["{$type}_dispatched_at"] = now()->toIso8601String();

        $metadata['poll'] = $poll;
        $post->update(['ai_metadata' => $metadata]);
    }

    protected static function clearPollInProgress(SocialMediaAgentPost $post, string $type): void
    {
        $metadata = $post->ai_metadata ?? [];
        $poll = $metadata['poll'] ?? [];

        unset($poll["{$type}_in_progress"], $poll["{$type}_dispatched_at"]);

        if ($poll === []) {
            unset($metadata['poll']);
        } else {
            $metadata['poll'] = $poll;
        }

        $post->update(['ai_metadata' => $metadata]);
    }
}
