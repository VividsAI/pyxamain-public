<?php

namespace App\Extensions\SocialMediaAgent\System\Models;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use DateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SocialMediaAgentPost extends Model
{
    use SoftDeletes;

    protected $table = 'ext_social_media_agent_posts';

    protected $fillable = [
        'agent_id',
        'platform_id',
        'content',
        'media_urls',
        'image_request_id',
        'image_status',
        'image_model',
        'video_urls',
        'video_request_id',
        'video_status',
        'post_type',
        'publishing_type',
        'status',
        'scheduled_at',
        'published_at',
        'approved_at',
        'ai_metadata',
        'hashtags',
        'error_message',
        'platform_post_id',
        'platform_response',
    ];

    protected $casts = [
        'media_urls'         => 'array',
        'video_urls'         => 'array',
        'ai_metadata'        => 'array',
        'hashtags'           => 'array',
        'platform_response'  => 'array',
        'publishing_type'    => PostTypeEnum::class,
        'scheduled_at'       => 'datetime',
        'published_at'       => 'datetime',
        'approved_at'        => 'datetime',
    ];

    // Status constants
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    /** @var list<string> */
    public const IMAGE_PENDING_STATUSES = ['pending', 'generating', 'in_queue', 'in_progress'];

    /** @var list<string> */
    public const VIDEO_PENDING_STATUSES = ['pending', 'generating', 'in_queue'];

    // Post type constants
    public const TYPE_CAROUSEL = 'carousel';

    public const TYPE_SINGLE_IMAGE = 'single_image';

    public const TYPE_TEXT = 'text';

    public const TYPE_VIDEO = 'video';

    // Relationships

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAgent::class, 'agent_id')->withTrashed();
    }

    public function agentDisplayName(): string
    {
        $deletedName = data_get($this->ai_metadata, 'deleted_agent.name');

        if (is_string($deletedName) && $deletedName !== '') {
            return $deletedName;
        }

        return (string) ($this->agent?->name ?? __('Deleted agent'));
    }

    public function belongsToUser(int $userId): bool
    {
        if ($this->agent && (int) $this->agent->user_id === $userId) {
            return true;
        }

        return (int) data_get($this->ai_metadata, 'owner_user_id') === $userId;
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(SocialMediaPlatform::class, 'platform_id');
    }

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(\App\Extensions\SocialMedia\System\Models\SocialMediaPost::class, 'platform_post_id');
    }

    public function getPlatformEnum()
    {
        if ($this->platform->platform) {
            return PlatformEnum::from($this->platform->platform);
        }

        return null;
    }

    // Helper Methods

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isPartial(): bool
    {
        return $this->status === self::STATUS_PARTIAL;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function canBeApproved(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT]);
    }

    public function canBeScheduled(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT]);
    }

    public function canBePublished(): bool
    {
        return $this->status === self::STATUS_SCHEDULED && $this->scheduled_at?->isPast();
    }

    public function markAsScheduled(DateTime $scheduledAt): self
    {
        $this->update([
            'status'       => self::STATUS_SCHEDULED,
            'scheduled_at' => $scheduledAt,
        ]);

        return $this;
    }

    public function markAsPublished(?string $platformPostId = null): self
    {
        $this->update([
            'status'           => self::STATUS_PUBLISHED,
            'published_at'     => now(),
            'platform_post_id' => $platformPostId,
        ]);

        return $this;
    }

    public function markAsPartial(?string $errorMessage = null, ?string $platformPostId = null): self
    {
        $this->update([
            'status'           => self::STATUS_PARTIAL,
            'published_at'     => now(),
            'platform_post_id' => $platformPostId ?? $this->platform_post_id,
            'error_message'    => $errorMessage,
        ]);

        return $this;
    }

    public function markAsFailed(string $errorMessage): self
    {
        $this->update([
            'status'        => self::STATUS_FAILED,
            'error_message' => $errorMessage,
        ]);

        return $this;
    }

    // Scopes

    public function scopeDraft($query)
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED);
    }

    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopePartial($query)
    {
        return $query->where('status', self::STATUS_PARTIAL);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeReadyToPublish($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED)
            ->where('scheduled_at', '<=', now());
    }

    public function scopeForAgent($query, int $agentId)
    {
        return $query->where('agent_id', $agentId);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where(function ($owned) use ($userId) {
            $owned->whereHas('agent', fn ($agent) => $agent->withTrashed()->where('user_id', $userId))
                ->orWhere(function ($orphan) use ($userId) {
                    $orphan->whereNull('agent_id')
                        ->where('ai_metadata->owner_user_id', $userId);
                });
        });
    }

    public function scopeForPlatform($query, int $platformId)
    {
        return $query->where('platform_id', $platformId);
    }

    /**
     * Agent logic must ignore posts created via the Duplicate action.
     */
    public function scopeExcludeManualDuplicates($query)
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('ai_metadata->manually_duplicated')
                    ->orWhere('ai_metadata->manually_duplicated', false);
            })
            ->whereNull('ai_metadata->duplicated_from_post_id');
    }

    /** @deprecated Use excludeManualDuplicates() */
    public function scopeCountsTowardBuffer($query)
    {
        return $query->excludeManualDuplicates();
    }

    public function isManuallyDuplicated(): bool
    {
        return (bool) data_get($this->ai_metadata, 'manually_duplicated', false)
            || filled(data_get($this->ai_metadata, 'duplicated_from_post_id'));
    }

    public static function normalizeMediaRequestId(mixed $requestId): ?string
    {
        if (! is_string($requestId)) {
            return null;
        }

        $requestId = trim($requestId);

        if ($requestId === '' || strcasecmp($requestId, 'none') === 0) {
            return null;
        }

        return $requestId;
    }

    public function hasPendingVideo(): bool
    {
        return in_array($this->video_status, self::VIDEO_PENDING_STATUSES, true);
    }

    public function hasPendingMediaGeneration(): bool
    {
        if (! $this->isDraft()) {
            return false;
        }

        $mediaUrls = is_array($this->media_urls) ? $this->media_urls : [];
        $videoUrls = is_array($this->video_urls) ? $this->video_urls : [];

        if (
            filled($this->image_request_id)
            && in_array((string) $this->image_status, self::IMAGE_PENDING_STATUSES, true)
            && $mediaUrls === []
        ) {
            return true;
        }

        return filled($this->video_request_id)
            && in_array((string) $this->video_status, self::VIDEO_PENDING_STATUSES, true)
            && $videoUrls === [];
    }

    public function scopeWithPendingMediaGeneration($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($image) {
                $image->whereNotNull('image_request_id')
                    ->whereIn('image_status', self::IMAGE_PENDING_STATUSES)
                    ->where(function ($media) {
                        $media->whereNull('media_urls')
                            ->orWhereJsonLength('media_urls', 0);
                    });
            })->orWhere(function ($video) {
                $video->whereNotNull('video_request_id')
                    ->whereIn('video_status', self::VIDEO_PENDING_STATUSES)
                    ->where(function ($media) {
                        $media->whereNull('video_urls')
                            ->orWhereJsonLength('video_urls', 0);
                    });
            });
        });
    }

    public function scopePendingMediaDrafts($query)
    {
        return $query->where('status', self::STATUS_DRAFT)
            ->withPendingMediaGeneration();
    }

    public function scopeReviewableDrafts($query)
    {
        return $query->where('status', self::STATUS_DRAFT)
            ->whereNot(function ($pending) {
                $pending->withPendingMediaGeneration();
            });
    }

    /**
     * Posts the user should see in review lists, calendar, and counters.
     */
    public function scopeVisibleForReview($query)
    {
        return $query->where(function ($q) {
            $q->where('status', '!=', self::STATUS_DRAFT)
                ->orWhere(function ($draft) {
                    $draft->where('status', self::STATUS_DRAFT)
                        ->whereNot(function ($pending) {
                            $pending->withPendingMediaGeneration();
                        });
                });
        });
    }
}
