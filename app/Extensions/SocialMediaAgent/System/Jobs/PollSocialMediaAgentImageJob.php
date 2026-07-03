<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Jobs;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Services\PendingSocialMediaAgentMediaPollService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PollSocialMediaAgentImageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var int 0 = no Laravel retry cap; poll attempts capped in handle() */
    public int $tries = 0;

    public int $backoff = 45;

    public function __construct(
        private readonly int $postId,
        private readonly string $requestId
    ) {}

    public function handle(PendingSocialMediaAgentMediaPollService $poller): void
    {
        $post = SocialMediaAgentPost::query()->with('agent.user')->find($this->postId);

        if (! $post || (string) $post->image_request_id !== $this->requestId) {
            return;
        }

        try {
            $stillPending = $poller->pollImagePost($post);

            if (! $stillPending) {
                return;
            }

            if ($this->attempts() >= PendingSocialMediaAgentMediaPollService::MAX_QUEUE_POLL_ATTEMPTS) {
                $poller->failImagePollQueueAttemptLimit($post->fresh(['agent.user']));

                return;
            }

            $this->release($this->backoff);
        } catch (\Throwable $exception) {
            SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

            throw $exception;
        }
    }
}
