<?php

namespace App\Helpers\Classes;

use App\Extensions\AIImagePro\System\Jobs\PollImageGenerationJob;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Extensions\AiChatProImageChat\System\Jobs\PollChatImageGenerationJob;
use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Enums\AiImageStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class ImageGenerationPollJobDispatcher
{
    /** After this many minutes a stuck flag is ignored so polling can recover. */
    private const STALE_LOCK_MINUTES = 5;

    public static function dispatchChatPollIfIdle(AiChatProImageModel $record, string $requestId): bool
    {
        if (! self::shouldDispatch($record)) {
            return false;
        }

        self::markInProgress($record);

        dispatch(new PollChatImageGenerationJob($record->id, $requestId))
            ->onQueue('ai-chat-image')
            ->delay(now()->addSeconds(5));

        return true;
    }

    public static function dispatchProPollIfIdle(AiImageProModel $record, string $requestId): bool
    {
        if (! self::shouldDispatch($record)) {
            return false;
        }

        self::markInProgress($record);

        dispatch(new PollImageGenerationJob($record->id, $requestId))
            ->onQueue('ai-chat-image')
            ->delay(now()->addSeconds(5));

        return true;
    }

    public static function isPollInProgress(Model $record): bool
    {
        if (empty($record->metadata['poll_job_in_progress'])) {
            return false;
        }

        $dispatchedAt = $record->metadata['poll_job_dispatched_at'] ?? null;
        if ($dispatchedAt === null) {
            return true;
        }

        try {
            return Carbon::parse($dispatchedAt)->gt(now()->subMinutes(self::STALE_LOCK_MINUTES));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function clearInProgress(Model $record): void
    {
        $metadata = $record->metadata ?? [];
        unset($metadata['poll_job_in_progress'], $metadata['poll_job_dispatched_at']);
        $record->update(['metadata' => $metadata]);
    }

    private static function shouldDispatch(Model $record): bool
    {
        if (! in_array($record->status, [AiImageStatusEnum::PENDING, AiImageStatusEnum::PROCESSING], true)) {
            return false;
        }

        return ! self::isPollInProgress($record);
    }

    private static function markInProgress(Model $record): void
    {
        $record->update([
            'metadata' => array_merge($record->metadata ?? [], [
                'poll_job_in_progress'   => true,
                'poll_job_dispatched_at' => now()->toIso8601String(),
            ]),
        ]);
    }
}
