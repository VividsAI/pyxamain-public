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

        // Delete messages only after chat deletion succeeds.
        static::deleted(static function (self $chat) {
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
     * Whether the chat still uses the default placeholder title from chat creation.
     */
    public function hasPlaceholderTitle(): bool
    {
        $title = trim((string) ($this->title ?? ''));

        if ($title === '') {
            return true;
        }

        $defaults = ['ChatBot', 'AI Chat Bot Chat'];

        $category = $this->relationLoaded('category') ? $this->category : $this->category()->first();

        if ($category) {
            $name = trim((string) ($category->name ?? ''));
            if ($name !== '') {
                $defaults[] = $name . ' Chat';
            }

            $humanName = trim((string) ($category->human_name ?? ''));
            if ($humanName !== '' && $humanName !== $name) {
                $defaults[] = $humanName . ' Chat';
            }
        }

        return in_array($title, array_unique($defaults), true);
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

        // Image chat always has a "First Initiation" row, so total count is 3+ after the first reply.
        if ($this->chat_type === 'chatpro-image' && $this->hasPlaceholderTitle()) {
            return $this->messages()
                ->whereNotNull('input')
                ->where('input', '!=', '')
                ->count() <= 1;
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
