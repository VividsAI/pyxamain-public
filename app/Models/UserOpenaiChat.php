<?php

namespace App\Models;

use App\Helpers\Classes\MarketplaceHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserOpenaiChat extends Model
{
    use SoftDeletes;
    protected $table = 'user_openai_chat';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(static function ($chat) {
            if (MarketplaceHelper::isRegistered('ai-chat-pro') && ! auth()->check()) {
                $chat->is_guest = true;
            }
        });

        static::deleting(static function (self $chat) {
            $chat->messages()->each(fn ($message) => $message->delete());
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(UserOpenaiChatMessage::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OpenaiGeneratorChatCategory::class, 'openai_chat_category_id', 'id');
    }

    public function messagesWithoutInitial(): HasMany
    {
        return $this->hasMany(UserOpenaiChatMessage::class)->where('response', '!==', 'First Initiation');
    }

    /**
     * Whether the chat is still on its first user prompt for auto-title generation.
     * Single-model streams use one assistant row (initiation + 1 = 2 messages).
     * Multi-model creates one row per model with the same shared_uuid, so total count exceeds 2.
     */
    public function shouldAutoGenerateTitleFromStreamMessage(?UserOpenaiChatMessage $message): bool
    {
        if (! $message) {
            return false;
        }

        $totalCount = $this->messages()->count();

        if ($totalCount <= 2) {
            return true;
        }

        if ($message->shared_uuid) {
            $uuid = $message->shared_uuid;

            // First multi-model exchange: every row is either "First Initiation" or part of this batch.
            // Avoid comparing to where('response','!=',...) alone — NULL responses were excluded and broke the count.
            $eligible = $this->messages()
                ->where(function ($q) use ($uuid) {
                    $q->where('response', 'First Initiation')
                        ->orWhere('shared_uuid', $uuid);
                })
                ->count();

            return $eligible === $totalCount;
        }

        return false;
    }
}
