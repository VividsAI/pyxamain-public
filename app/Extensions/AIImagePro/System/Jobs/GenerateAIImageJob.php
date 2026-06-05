<?php

namespace App\Extensions\AIImagePro\System\Jobs;

use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Helpers\Classes\ImageGenerationPollJobDispatcher;
use App\Services\Ai\AIImageClient;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateAIImageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected array $payload;

    protected ?int $userId;

    protected $driver;

    /**
     * Create a new job instance.
     */
    public function __construct(array $payload, ?int $userId, $driver)
    {
        $this->payload = $payload;
        $this->userId = $userId;
        $this->driver = $driver;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $record = AiImageProModel::find($this->payload['record_id'] ?? null);

        if (! $record) {
            Log::warning('AI image generation record not found', [
                'record_id' => $this->payload['record_id'] ?? null,
                'user_id'   => $this->userId,
            ]);

            $this->driver?->increaseCredit($this->driver?->calculate());

            return;
        }

        try {
            $record->markAsStarted();

            $imageCount = $record->params['image_count'] ?? 1;
            $paths = [];
            $allAsync = true;

            for ($i = 0; $i < $imageCount; $i++) {
                $result = AIImageClient::generate($this->payload);

                // Check if we got an immediate result or need to poll
                if (isset($result['status']) && $result['status'] === 'IN_QUEUE') {
                    // Store the request_id for later polling
                    $requests = $record->metadata['requests'] ?? [];
                    $requests[$i] = $result['request_id'];

                    $record->update([
                        'request_id' => $result['request_id'],
                        'metadata' => array_merge($record->metadata ?? [], [
                            'requests' => $requests,
                        ]),
                    ]);

                    ImageGenerationPollJobDispatcher::dispatchProPollIfIdle(
                        $record->fresh(),
                        $result['request_id']
                    );
                } else {
                    $allAsync = false;
                    if (isset($result[0])) {
                        $paths[] = $this->storeImage($result, $record);
                    }
                }
            }

            if (! empty($paths) && ! $allAsync) {
                $record->markAsCompleted($paths, [
                    'model'         => $record->model,
                    'count'         => count($paths),
                    'params'        => $record->params,
                    'pending_async' => $imageCount - count($paths),
                ]);
            }
        } catch (Throwable $e) {
            $record->markAsFailed($e->getMessage());
            $this->restoreCreditsIfNeeded($record);
            Log::error(__('AI image generation failed'), [
                'error'     => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
                'user_id'   => $this->userId,
                'record_id' => $record->id,
            ]);
        }
    }

    private function restoreCreditsIfNeeded(AiImageProModel $record): void
    {
        // Only restore once, and only for authenticated users.
        if (! $record->user_id) {
            return;
        }
        if (! empty($record->image_credits_restored_at)) {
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
            if (! $user) {
                return;
            }
            $user->increment('image_credits', $amount);
            $record->forceFill(['image_credits_restored_at' => now()])->saveQuietly();
        } catch (Throwable) {
            // If refund fails, do not crash the queue worker.
        }
    }

    private function storeImage($imageData, AiImageProModel $record): string
    {
        $name = uniqid('img_', true) . '.png';
        $directory = $record->user_id
            ? "media/images/u-{$record->user_id}"
            : 'guest';

        $filename = "{$directory}/{$name}";
        Storage::disk('public')->put($filename, $imageData[0]);

        $record->saveDimensions($filename);

        return "/uploads/{$filename}";
    }
}
