<?php

namespace App\Extensions\AiChatProImageChat\System\Jobs;

use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Helpers\Classes\ImageGenerationPollJobDispatcher;
use App\Services\Ai\PendingImageGenerationPollService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PollChatImageGenerationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var int 0 = no Laravel retry cap; poll attempts capped in handle() */
    public int $tries = 0;

    public int $backoff = 45;

    public function __construct(
        private int $recordId,
        private readonly string $requestId
    ) {}

    public function handle(PendingImageGenerationPollService $poller): void
    {
        $record = AiChatProImageModel::find($this->recordId);
        if (! $record) {
            return;
        }

        try {
            $stillPending = $poller->pollChatRecord($record);

            if (! $stillPending) {
                ImageGenerationPollJobDispatcher::clearInProgress($record);

                return;
            }

            if ($this->attempts() >= PendingImageGenerationPollService::MAX_QUEUE_POLL_ATTEMPTS) {
                $poller->failPollQueueAttemptLimit($record);

                return;
            }

            $this->release($this->backoff);
        } catch (\Throwable $e) {
            ImageGenerationPollJobDispatcher::clearInProgress($record);
            throw $e;
        }
    }
}
