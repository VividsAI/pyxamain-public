<?php

namespace App\Extensions\AiChatProImageChat\System\Services;

use App\Enums\AiImageStatusEnum;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Helpers\Classes\MarketplaceHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ChatImageAiImageProSyncService
{
    public static function syncCompletedRecord(AiChatProImageModel $record): void
    {
        if (! MarketplaceHelper::isRegistered('ai-image-pro')) {
            return;
        }

        if (! class_exists(AiImageProModel::class) || ! Schema::hasTable('ai_image_pro')) {
            return;
        }

        if (! $record->user_id) {
            return;
        }

        $record->refresh();

        if ($record->status !== AiImageStatusEnum::COMPLETED) {
            return;
        }

        $images = array_values(array_filter($record->generated_images ?? []));

        if ($images === []) {
            return;
        }

        $metadata = $record->metadata ?? [];

        if (! empty($metadata['ai_image_pro_id'])) {
            self::updateExistingRecord((int) $metadata['ai_image_pro_id'], $record, $images);

            return;
        }

        try {
            $aiImagePro = AiImageProModel::query()->create([
                'user_id'             => $record->user_id,
                'guest_ip'            => $record->guest_ip,
                'model'               => $record->model,
                'engine'              => $record->engine,
                'model_credit_cost'   => 0,
                'is_unlimited_model'  => (bool) ($record->is_unlimited_model ?? false),
                'prompt'              => $record->prompt,
                'params'              => array_merge($record->params ?? [], [
                    'source'                 => 'ai_chat_image_chat',
                    'chat_image_record_id'   => $record->id,
                    'message_id'             => $record->message_id,
                ]),
                'status'              => AiImageStatusEnum::COMPLETED,
                'generated_images'    => $images,
                'metadata'            => [
                    'source'               => 'ai_chat_image_chat',
                    'chat_image_record_id' => $record->id,
                    'message_id'           => $record->message_id,
                ],
                'started_at'          => $record->started_at,
                'completed_at'        => $record->completed_at ?? now(),
            ]);

            self::saveDimensionsForRecord($aiImagePro, $images);

            $record->update([
                'metadata' => array_merge($metadata, [
                    'ai_image_pro_id' => $aiImagePro->id,
                ]),
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to sync AI chat image to ai_image_pro', [
                'chat_image_record_id' => $record->id,
                'user_id'              => $record->user_id,
                'error'                => $e->getMessage(),
            ]);
        }
    }

    private static function updateExistingRecord(int $aiImageProId, AiChatProImageModel $record, array $images): void
    {
        $aiImagePro = AiImageProModel::query()
            ->where('id', $aiImageProId)
            ->where('user_id', $record->user_id)
            ->first();

        if (! $aiImagePro) {
            $metadata = $record->metadata ?? [];
            unset($metadata['ai_image_pro_id']);
            $record->update(['metadata' => $metadata]);
            self::syncCompletedRecord($record->fresh());

            return;
        }

        try {
            $aiImagePro->update([
                'generated_images' => $images,
                'completed_at'     => $record->completed_at ?? now(),
            ]);

            self::saveDimensionsForRecord($aiImagePro, $images);
        } catch (Throwable $e) {
            Log::warning('Failed to update synced ai_image_pro record from chat image', [
                'ai_image_pro_id'      => $aiImageProId,
                'chat_image_record_id' => $record->id,
                'error'                => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<string>  $images
     */
    private static function saveDimensionsForRecord(AiImageProModel $aiImagePro, array $images): void
    {
        $firstPath = $images[0] ?? null;

        if (! is_string($firstPath) || $firstPath === '') {
            return;
        }

        if (! str_starts_with($firstPath, '/uploads/')) {
            return;
        }

        $relativePath = substr($firstPath, strlen('/uploads/'));

        if ($relativePath !== '') {
            $aiImagePro->saveDimensions($relativePath);
        }
    }
}
