<?php

namespace App\Services\Ai;

use App\Enums\AiImageStatusEnum;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Extensions\AiChatProImageChat\System\Jobs\GenerateAIChatProImageJob;
use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Helpers\Classes\ImageGenerationPollJobDispatcher;
use App\Helpers\Classes\RemoteImageDownloader;
use App\Models\SettingTwo;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PendingImageGenerationPollService
{
    /** ~30 min at 45s release backoff; stay below jobs.attempts tinyint max (255). */
    public const MAX_QUEUE_POLL_ATTEMPTS = 40;

    public const HTTP_PROVIDER_POLL_SECONDS = 30;

    /** Browser polls check-image-status this often (ms) — keep in sync with views. */
    public const HTTP_STATUS_POLL_INTERVAL_MS = 8000;

    public function getStatusResponse(int $recordId): ?array
    {
        $chat = AiChatProImageModel::find($recordId);
        if ($chat) {
            $this->recoverStuckChatRecord($chat);
            // Always sync on HTTP status checks; poll lock only blocks duplicate job dispatch.
            $this->pollChatRecord($chat, forceProviderCheck: false);
            $chat->refresh();

            return $this->formatChatStatus($chat);
        }

        $pro = AiImageProModel::find($recordId);
        if ($pro) {
            $this->pollProRecord($pro, forceProviderCheck: false);
            $pro->refresh();

            return $this->formatProStatus($pro);
        }

        return null;
    }

    /**
     * @return bool True when the record is still pending/processing after this poll.
     */
    public function pollChatRecord(AiChatProImageModel $record, bool $forceProviderCheck = true): bool
    {
        if (! $this->shouldPoll($record)) {
            ImageGenerationPollJobDispatcher::clearInProgress($record);

            return false;
        }

        if (! $forceProviderCheck && ! $this->shouldSyncProvider($record)) {
            return true;
        }

        $requestId = $this->resolveRequestId($record);
        if ($requestId === null || $record->model === null) {
            return true;
        }

        $this->processProviderResult($record, $requestId, fn () => $this->restoreChatCredits($record), false);
        $record->refresh();

        if (! $this->shouldPoll($record)) {
            ImageGenerationPollJobDispatcher::clearInProgress($record);

            return false;
        }

        return true;
    }

    /**
     * @return bool True when the record is still pending/processing after this poll.
     */
    public function pollProRecord(AiImageProModel $record, bool $forceProviderCheck = true): bool
    {
        if (! $this->shouldPoll($record)) {
            ImageGenerationPollJobDispatcher::clearInProgress($record);

            return false;
        }

        if (! $forceProviderCheck && ! $this->shouldSyncProvider($record)) {
            return true;
        }

        $requestId = $this->resolveRequestId($record);
        if ($requestId === null || $record->model === null) {
            return true;
        }

        $this->processProviderResult($record, $requestId, fn () => $this->restoreProCredits($record), true);
        $record->refresh();

        if (! $this->shouldPoll($record)) {
            ImageGenerationPollJobDispatcher::clearInProgress($record);

            return false;
        }

        return true;
    }

    public function failPollQueueAttemptLimit(Model $record): void
    {
        ImageGenerationPollJobDispatcher::clearInProgress($record);

        if (! $this->shouldPoll($record)) {
            return;
        }

        $message = __('Image generation timed out. Please try again.');

        if ($record instanceof AiChatProImageModel) {
            $record->markAsFailed($message);
            $this->restoreChatCredits($record);

            return;
        }

        if ($record instanceof AiImageProModel) {
            $record->markAsFailed($message);
            $this->restoreProCredits($record);
        }
    }

    /**
     * @param  callable(): void  $restoreCredits
     */
    private function processProviderResult(
        Model $record,
        string $requestId,
        callable $restoreCredits,
        bool $saveDimensions
    ): void {
        $result = AIImageClient::checkStatus($requestId, (string) $record->model);
        $this->touchProviderPoll($record);

        if ($result === null) {
            return;
        }

        if (isset($result['status']) && $result['status'] === 'FAILED') {
            $error = is_array($result['error'])
                ? collect($result['error'])->pluck('msg')->join('; ')
                : ($result['error'] ?? null);

            $record->markAsFailed($error ?? __('Image generation failed.'));
            $restoreCredits();

            return;
        }

        $imageUrls = $this->collectImageUrls($result);
        if ($imageUrls === []) {
            return;
        }

        // A single Kie task can return every image (e.g. WAN with n=4) in one response.
        // Track which source URLs we've already stored so re-polls don't duplicate images.
        $alreadyStored = array_values(array_filter(
            (array) data_get($record->metadata, 'stored_result_urls', []),
            static fn ($url) => is_string($url) && $url !== ''
        ));
        $pendingUrls = array_values(array_diff($imageUrls, $alreadyStored));

        if ($pendingUrls === []) {
            return;
        }

        $contentType = (string) (data_get($result, 'image.content_type') ?: data_get($result, 'images.0.content_type', ''));

        $storedPaths = [];
        $storedUrls = [];

        foreach ($pendingUrls as $candidateUrl) {
            $imagePayload = RemoteImageDownloader::fetch($candidateUrl, $contentType);
            if (! $imagePayload) {
                continue;
            }

            $storedPath = $this->storeImageBinary($record, $imagePayload, $candidateUrl, $saveDimensions);
            if ($storedPath === null) {
                continue;
            }

            $storedPaths[] = $storedPath;
            $storedUrls[] = $candidateUrl;
        }

        if ($storedPaths === []) {
            // Only hard-fail when we have nothing stored yet; otherwise wait for the next poll.
            if ($alreadyStored === []) {
                $record->markAsFailed(__('Failed to download generated image.'));
                $restoreCredits();
            }

            return;
        }

        $record->markAsCompleted(
            $storedPaths,
            [
                'model'              => $record->model,
                'count'              => $record->params['image_count'] ?? 1,
                'params'             => $record->params ?? [],
                'stored_result_urls' => array_values(array_unique(array_merge($alreadyStored, $storedUrls))),
            ]
        );
    }

    private function shouldPoll(Model $record): bool
    {
        return in_array($record->status, [AiImageStatusEnum::PENDING, AiImageStatusEnum::PROCESSING], true);
    }

    private function shouldSyncProvider(Model $record): bool
    {
        $last = data_get($record->metadata, 'last_provider_poll_at');
        if (! $last) {
            return true;
        }

        try {
            return now()->diffInSeconds(\Illuminate\Support\Carbon::parse($last)) >= self::HTTP_PROVIDER_POLL_SECONDS;
        } catch (Throwable) {
            return true;
        }
    }

    private function touchProviderPoll(Model $record): void
    {
        $record->update([
            'metadata' => array_merge($record->metadata ?? [], [
                'last_provider_poll_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    private function resolveRequestId(Model $record): ?string
    {
        if (! empty($record->request_id)) {
            return (string) $record->request_id;
        }

        $requests = $record->metadata['requests'] ?? [];
        $first = is_array($requests) ? ($requests[0] ?? null) : null;

        return is_string($first) && $first !== '' ? $first : null;
    }

    private function recoverStuckChatRecord(AiChatProImageModel $record): void
    {
        if (! $this->shouldPoll($record)) {
            return;
        }

        if ($this->resolveRequestId($record) !== null) {
            return;
        }

        if ($record->status === AiImageStatusEnum::PENDING) {
            if ($record->created_at && $record->created_at->gt(now()->subMinutes(2))) {
                return;
            }

            $this->redispatchChatGenerationJob($record);

            return;
        }

        $startedAt = $record->started_at;
        if ($startedAt === null) {
            $this->redispatchChatGenerationJob($record);

            return;
        }

        if ($startedAt->lt(now()->subMinutes(20))) {
            $record->markAsFailed(__('Image generation timed out. Please try again.'));
            $this->restoreChatCredits($record);

            return;
        }

        if ($startedAt->lt(now()->subMinutes(2)) && ! data_get($record->metadata, 'generation_retry_dispatched')) {
            $this->redispatchChatGenerationJob($record, markRetry: true);
        }
    }

    private function redispatchChatGenerationJob(AiChatProImageModel $record, bool $markRetry = false): void
    {
        $params = $record->params ?? [];
        $payload = array_merge($params, [
            'record_id' => $record->id,
            'model'     => $record->model,
            'engine'    => $record->engine,
            'prompt'    => $record->prompt,
        ]);

        if ($markRetry) {
            $record->update([
                'metadata' => array_merge($record->metadata ?? [], [
                    'generation_retry_dispatched' => true,
                ]),
            ]);
        }

        dispatch(new GenerateAIChatProImageJob($payload, null))
            ->onQueue('ai-chat-image')
            ->delay(now()->addSeconds(2));
    }

    /**
     * @param  array{binary: string, mime: string}  $imagePayload
     */
    private function storeImageBinary(Model $record, array $imagePayload, string $imageUrl, bool $saveDimensions): ?string
    {
        $mimeType = $imagePayload['mime'] ?: 'image/png';
        $extension = mimeToExtension($mimeType);
        if (! $extension) {
            $extension = pathinfo((string) parse_url($imageUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';
        }

        $name = uniqid('img_', true) . '.' . $extension;
        $directory = $record->user_id
            ? "media/images/u-{$record->user_id}"
            : 'guest';

        $relativePath = "{$directory}/{$name}";
        $imageStorage = SettingTwo::getCache()?->getAttribute('ai_image_storage');
        $storedPath = '/uploads/' . $relativePath;

        try {
            if ($imageStorage === 'r2') {
                Storage::disk('r2')->put($relativePath, $imagePayload['binary']);
                $storedPath = Storage::disk('r2')->url($relativePath);
            } elseif ($imageStorage === 's3') {
                Storage::disk('s3')->put($relativePath, $imagePayload['binary']);
                $storedPath = Storage::disk('s3')->url($relativePath);
            } else {
                Storage::disk('public')->put($relativePath, $imagePayload['binary']);
                if ($saveDimensions && $record instanceof AiImageProModel) {
                    $record->saveDimensions($relativePath);
                }
            }
        } catch (Throwable) {
            return null;
        }

        return $storedPath;
    }

    /**
     * @return string[]
     */
    private function collectImageUrls(array $result): array
    {
        $urls = [];

        if ($single = data_get($result, 'image.url')) {
            $urls[] = (string) $single;
        }

        foreach (data_get($result, 'images', []) as $image) {
            if ($url = data_get($image, 'url')) {
                $urls[] = (string) $url;
            }
        }

        // Providers like Kie.ai (e.g. WAN multi-image) return every generated image under resultUrls.
        foreach (data_get($result, 'resultUrls', []) as $url) {
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            } elseif ($nested = data_get($url, 'resultUrl')) {
                $urls[] = (string) $nested;
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }

    private function restoreChatCredits(AiChatProImageModel $record): void
    {
        if (! $record->user_id || ! empty($record->image_credits_restored_at)) {
            return;
        }

        $isUnlimited = (bool) ($record->is_unlimited_model ?? false);
        $amount = max(0, (int) ($record->model_credit_cost ?? 0));

        if (! $isUnlimited && $amount > 0) {
            $record->user?->increment('image_credits', $amount);
        }

        $record->forceFill(['image_credits_restored_at' => now()])->saveQuietly();
    }

    private function restoreProCredits(AiImageProModel $record): void
    {
        if (! $record->user_id || ! empty($record->image_credits_restored_at)) {
            return;
        }

        if (! empty($record->is_unlimited_model)) {
            $record->forceFill(['image_credits_restored_at' => now()])->saveQuietly();

            return;
        }

        $amount = max(0, (int) ($record->model_credit_cost ?? 0));
        if ($amount <= 0) {
            return;
        }

        try {
            $user = User::find($record->user_id);
            if ($user) {
                $user->increment('image_credits', $amount);
                $record->forceFill(['image_credits_restored_at' => now()])->saveQuietly();
            }
        } catch (Throwable) {
            // swallow
        }
    }

    private function formatChatStatus(AiChatProImageModel $record): array
    {
        $metadata = $record->metadata ?? [];

        return [
            'status'               => $record->status->value,
            'original_prompt'      => $record->prompt,
            'paths'                => $record->generated_images ?? [],
            'metadata'             => $metadata,
            'error'                => $metadata['error'] ?? null,
            'suggestions_response' => $record->suggestions_response ?? [],
            'record_id'            => $record->id,
            'user_image_credits'   => $this->userImageCreditsForRecord($record),
        ];
    }

    private function formatProStatus(AiImageProModel $record): array
    {
        $metadata = $record->metadata ?? [];

        return [
            'status'               => $record->status->value,
            'original_prompt'      => $record->prompt,
            'paths'                => $record->generated_images ?? [],
            'metadata'             => $metadata,
            'error'                => $record->error_message ?? $metadata['error'] ?? null,
            'suggestions_response' => [],
            'record_id'            => $record->id,
            'user_image_credits'   => $this->userImageCreditsForRecord($record),
        ];
    }

    private function userImageCreditsForRecord(Model $record): ?int
    {
        if (! $record->user_id) {
            return null;
        }

        return (int) (User::query()->whereKey($record->user_id)->value('image_credits') ?? 0);
    }
}
