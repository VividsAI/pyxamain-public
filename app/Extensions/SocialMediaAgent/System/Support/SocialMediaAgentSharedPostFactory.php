<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class SocialMediaAgentSharedPostFactory
{
    /**
     * @param  array<int, int|string>  $platformIds
     * @param  array<string, mixed>  $generationResult
     * @return array<int, SocialMediaAgentPost>
     */
    public static function createPostsFromGeneration(
        SocialMediaAgent $agent,
        array $generationResult,
        array $platformIds,
        ?Carbon $scheduledAt = null
    ): array {
        $platformIds = array_values(array_map('intval', $platformIds));

        if ($platformIds === []) {
            return [];
        }

        [$mediaUrls, $imageRequestId, $imageStatus, $imageModel] = self::prepareImageData($generationResult);
        [$videoUrls, $videoRequestId, $videoStatus, $videoMetadata] = self::prepareVideoData($generationResult);

        $sharedGroup = (string) Str::uuid();
        $posts = [];
        $dispatchPoll = false;

        foreach ($platformIds as $index => $platformId) {
            $isPrimary = $index === 0;
            $metadata = array_merge($generationResult['metadata'] ?? [], $videoMetadata, [
                'shared_content'      => true,
                'shared_content_group'=> $sharedGroup,
                'shared_content_primary' => $isPrimary,
            ]);

            if (! $isPrimary) {
                $billing = $metadata['billing'] ?? [];
                $metadata['billing'] = array_merge($billing, [
                    'image_deducted' => 0,
                    'video_deducted' => 0,
                    'shared_media'   => true,
                    'image_model'    => data_get($billing, 'image_model'),
                    'video_model'    => data_get($billing, 'video_model'),
                ]);
            }

            $agentPost = SocialMediaAgentPost::create([
                'agent_id'         => $agent->id,
                'platform_id'      => $platformId,
                'content'          => $generationResult['full_text'],
                'post_type'        => $generationResult['post_type'] ?? 'post',
                'publishing_type'  => $agent->publishing_type ?? 'post',
                'hashtags'         => $generationResult['hashtags'] ?? [],
                'ai_metadata'      => $metadata,
                'media_urls'       => $mediaUrls,
                'image_request_id' => $imageRequestId,
                'image_status'     => $imageStatus,
                'image_model'      => $imageModel,
                'video_urls'       => $videoUrls,
                'video_request_id' => $videoRequestId,
                'video_status'     => $videoStatus,
                'error_message'    => $generationResult['error_message'] ?? data_get($generationResult, 'metadata.media_error'),
                'status'           => SocialMediaAgentPost::STATUS_DRAFT,
                'scheduled_at'     => $scheduledAt,
            ]);

            $posts[] = $agentPost;

            if ($isPrimary) {
                $dispatchPoll = true;
            }
        }

        if ($dispatchPoll && isset($posts[0])) {
            SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($posts[0]);
        }

        return $posts;
    }

    /**
     * Clone primary shared posts onto platforms missing for the same schedule slot.
     */
    public static function fillIncompleteSharedSlots(SocialMediaAgent $agent): int
    {
        $platformIds = array_values(array_map('intval', $agent->platform_ids ?? []));

        if (count($platformIds) < 2) {
            return 0;
        }

        $created = 0;

        for ($pass = 0; $pass < 5; $pass++) {
            $passCreated = self::fillIncompleteSharedSlotsPass($agent, $platformIds);

            if ($passCreated === 0) {
                break;
            }

            $created += $passCreated;
        }

        return $created;
    }

    /**
     * @param  array<int, int>  $platformIds
     */
    protected static function fillIncompleteSharedSlotsPass(SocialMediaAgent $agent, array $platformIds): int
    {
        $posts = SocialMediaAgentPost::query()
            ->where('agent_id', $agent->id)
            ->whereIn('platform_id', $platformIds)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT)
            ->excludeManualDuplicates()
            ->orderBy('scheduled_at')
            ->get();

        if ($posts->isEmpty()) {
            return 0;
        }

        $created = 0;

        foreach ($posts->groupBy(static fn (SocialMediaAgentPost $post) => $post->scheduled_at?->toDateTimeString() ?? 'unscheduled') as $group) {
            if ($group->isEmpty()) {
                continue;
            }

            $scheduledBufferPosts = $group->filter(
                static fn (SocialMediaAgentPost $post) => $post->scheduled_at !== null
            );

            if ($scheduledBufferPosts->isEmpty()) {
                continue;
            }

            $presentPlatformIds = $scheduledBufferPosts
                ->pluck('platform_id')
                ->map(static fn ($id) => (int) $id)
                ->unique()
                ->all();
            $missingPlatformIds = array_values(array_diff($platformIds, $presentPlatformIds));

            if ($missingPlatformIds === []) {
                continue;
            }

            $primary = $scheduledBufferPosts->first(
                static fn (SocialMediaAgentPost $post) => (bool) data_get($post->ai_metadata, 'shared_content_primary', false)
            ) ?? $scheduledBufferPosts->first();

            if (! $primary instanceof SocialMediaAgentPost) {
                continue;
            }

            $sharedGroup = (string) data_get($primary->ai_metadata, 'shared_content_group', Str::uuid());

            foreach ($missingPlatformIds as $platformId) {
                if (
                    $primary->scheduled_at !== null
                    && self::hasBufferDraftForSlot($agent, (int) $platformId, $primary->scheduled_at)
                ) {
                    continue;
                }

                $metadata = array_merge($primary->ai_metadata ?? [], [
                    'shared_content'         => true,
                    'shared_content_group'   => $sharedGroup,
                    'shared_content_primary' => false,
                    'shared_slot_backfilled' => true,
                ]);

                $billing = $metadata['billing'] ?? [];
                $metadata['billing'] = array_merge($billing, [
                    'image_deducted' => 0,
                    'video_deducted' => 0,
                    'shared_media'   => true,
                    'image_model'    => data_get($billing, 'image_model'),
                    'video_model'    => data_get($billing, 'video_model'),
                ]);

                SocialMediaAgentPost::create([
                    'agent_id'         => $agent->id,
                    'platform_id'      => $platformId,
                    'content'          => $primary->content,
                    'post_type'        => $primary->post_type,
                    'publishing_type'  => $primary->publishing_type,
                    'hashtags'         => $primary->hashtags,
                    'ai_metadata'      => $metadata,
                    'media_urls'       => $primary->media_urls,
                    'image_request_id' => SocialMediaAgentPost::normalizeMediaRequestId($primary->image_request_id),
                    'image_status'     => $primary->image_status,
                    'image_model'      => $primary->image_model,
                    'video_urls'       => $primary->video_urls,
                    'video_request_id' => SocialMediaAgentPost::normalizeMediaRequestId($primary->video_request_id),
                    'video_status'     => $primary->video_status,
                    'status'           => SocialMediaAgentPost::STATUS_DRAFT,
                    'scheduled_at'     => $primary->scheduled_at,
                ]);

                $created++;
            }
        }

        return $created;
    }

    protected static function hasBufferDraftForSlot(
        SocialMediaAgent $agent,
        int $platformId,
        Carbon $scheduledAt
    ): bool {
        return SocialMediaAgentPost::query()
            ->where('agent_id', $agent->id)
            ->where('platform_id', $platformId)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT)
            ->where('scheduled_at', $scheduledAt)
            ->excludeManualDuplicates()
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{0: array<int, string>, 1: ?string, 2: string, 3: ?string}
     */
    public static function prepareImageData(array $post): array
    {
        $mediaUrls = [];
        $imageUrl = $post['image_url'] ?? null;

        if ($imageUrl) {
            $mediaUrls[] = $imageUrl;
        }

        $imageRequestId = $post['image_request_id'] ?? data_get($post, 'metadata.image_request_id');
        $imageRequestId = SocialMediaAgentPost::normalizeMediaRequestId($imageRequestId);
        $imageStatus = $post['image_status'] ?? data_get($post, 'metadata.image_status', 'none');
        $imageModel = $post['image_model'] ?? data_get($post, 'metadata.image_model');

        if ($imageUrl) {
            $imageStatus = 'completed';
        } elseif ($imageRequestId) {
            $imageStatus = $imageStatus && $imageStatus !== 'none' ? $imageStatus : 'pending';
        } elseif ($imageStatus === 'failed') {
            // Keep failed status for text-only reviewable drafts.
        } else {
            $imageStatus = 'none';
        }

        return [$mediaUrls, $imageRequestId, $imageStatus, $imageModel];
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{0: array<int, string>, 1: ?string, 2: string, 3: array<string, mixed>}
     */
    public static function prepareVideoData(array $post): array
    {
        $videoUrls = $post['video_urls'] ?? [];
        $videoRequestId = $post['video_request_id'] ?? data_get($post, 'metadata.video_request_id');
        $videoRequestId = SocialMediaAgentPost::normalizeMediaRequestId($videoRequestId);
        $videoStatus = $post['video_status'] ?? data_get($post, 'metadata.video_status', 'none');
        $metadata = array_filter([
            'video_status'     => $videoStatus !== 'none' ? $videoStatus : null,
            'video_request_id' => $videoRequestId,
            'video_prompt'     => data_get($post, 'metadata.video_prompt'),
            'video_model'      => data_get($post, 'metadata.video_model'),
            'billing'          => data_get($post, 'metadata.billing'),
        ]);

        if (! is_array($videoUrls)) {
            $videoUrls = [];
        }

        if ($videoRequestId && $videoStatus === 'none') {
            $videoStatus = 'pending';
        } elseif ($videoStatus === 'failed' && ! $videoRequestId) {
            // Keep failed status for text-only reviewable drafts.
        }

        return [$videoUrls, $videoRequestId, $videoStatus, $metadata];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function mergeImagePollMetadata(array $metadata, string $imageStatus, bool $imageGenerated): array
    {
        return array_merge($metadata, [
            'image_status'    => $imageStatus,
            'image_generated' => $imageGenerated,
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function mergeVideoPollMetadata(array $metadata, string $videoStatus): array
    {
        return array_merge($metadata, [
            'video_status' => $videoStatus,
        ]);
    }

    /**
     * @param  array<int, string>|null  $mediaUrls
     * @return array<string, mixed>
     */
    public static function buildImagePollUpdates(SocialMediaAgentPost $post, string $imageStatus, ?array $mediaUrls = null): array
    {
        $hasMedia = is_array($mediaUrls) && $mediaUrls !== [];

        $updates = [
            'image_status' => $imageStatus,
            'ai_metadata'  => self::mergeImagePollMetadata(
                $post->ai_metadata ?? [],
                $imageStatus,
                $imageStatus === 'completed' && $hasMedia
            ),
        ];

        if ($mediaUrls !== null) {
            $updates['media_urls'] = $mediaUrls;
        }

        return $updates;
    }

    /**
     * @param  array<int, string>|null  $videoUrls
     * @return array<string, mixed>
     */
    public static function buildVideoPollUpdates(SocialMediaAgentPost $post, string $videoStatus, ?array $videoUrls = null): array
    {
        $updates = [
            'video_status' => $videoStatus,
            'ai_metadata'  => self::mergeVideoPollMetadata($post->ai_metadata ?? [], $videoStatus),
        ];

        if ($videoUrls !== null) {
            $updates['video_urls'] = $videoUrls;
        }

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $updates
     */
    public static function applyPostAndSiblingUpdates(SocialMediaAgentPost $post, array $updates): void
    {
        if ($post->isManuallyDuplicated()) {
            return;
        }

        $post->update($updates);
        self::syncSharedMediaSiblings($post, $updates);
    }

    public static function syncSharedMediaSiblings(SocialMediaAgentPost $post, array $updates): void
    {
        $mediaOnlyUpdates = array_intersect_key($updates, array_flip([
            'image_status',
            'image_request_id',
            'image_model',
            'media_urls',
            'video_status',
            'video_request_id',
            'video_urls',
            'ai_metadata',
            'error_message',
        ]));

        if ($mediaOnlyUpdates === []) {
            return;
        }

        foreach (self::findSharedMediaSiblings($post) as $sibling) {
            if ($sibling->isManuallyDuplicated()) {
                continue;
            }

            $siblingUpdates = $mediaOnlyUpdates;
            $sourceBilling = data_get($post->ai_metadata, 'billing', []);

            if (isset($updates['image_status'])) {
                $hasMedia = ! empty($updates['media_urls']);
                $siblingMetadata = $sibling->ai_metadata ?? [];
                $billing = $siblingMetadata['billing'] ?? [];
                $siblingMetadata['billing'] = array_merge($billing, [
                    'image_deducted' => 0,
                    'video_deducted' => 0,
                    'shared_media'   => true,
                    'image_model'    => data_get($sourceBilling, 'image_model', data_get($billing, 'image_model')),
                    'video_model'    => data_get($sourceBilling, 'video_model', data_get($billing, 'video_model')),
                ]);
                $siblingUpdates['ai_metadata'] = self::mergeImagePollMetadata(
                    $siblingMetadata,
                    (string) $updates['image_status'],
                    $updates['image_status'] === 'completed' && $hasMedia
                );
            }

            if (isset($updates['video_status'])) {
                $siblingMetadata = $siblingUpdates['ai_metadata'] ?? ($sibling->ai_metadata ?? []);
                $billing = $siblingMetadata['billing'] ?? [];
                $siblingMetadata['billing'] = array_merge($billing, [
                    'image_deducted' => 0,
                    'video_deducted' => 0,
                    'shared_media'   => true,
                    'image_model'    => data_get($sourceBilling, 'image_model', data_get($billing, 'image_model')),
                    'video_model'    => data_get($sourceBilling, 'video_model', data_get($billing, 'video_model')),
                ]);
                $siblingUpdates['ai_metadata'] = self::mergeVideoPollMetadata(
                    $siblingMetadata,
                    (string) $updates['video_status']
                );
            }

            $sibling->update($siblingUpdates);
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, SocialMediaAgentPost>
     */
    public static function findSharedMediaSiblings(SocialMediaAgentPost $post): \Illuminate\Support\Collection
    {
        $group = data_get($post->ai_metadata, 'shared_content_group');

        if (is_string($group) && $group !== '') {
            return SocialMediaAgentPost::query()
                ->where('agent_id', $post->agent_id)
                ->where('id', '!=', $post->id)
                ->whereJsonContains('ai_metadata->shared_content_group', $group)
                ->excludeManualDuplicates()
                ->get();
        }

        if (empty($post->image_request_id) && empty($post->video_request_id)) {
            return collect();
        }

        $query = SocialMediaAgentPost::query()
            ->where('agent_id', $post->agent_id)
            ->where('id', '!=', $post->id)
            ->whereJsonContains('ai_metadata->shared_content', true)
            ->excludeManualDuplicates();

        if (! empty($post->image_request_id)) {
            $query->where('image_request_id', $post->image_request_id);
        } elseif (! empty($post->video_request_id)) {
            $query->where('video_request_id', $post->video_request_id);
        }

        return $query->get();
    }

    public static function resolveBillingPost(SocialMediaAgentPost $post): SocialMediaAgentPost
    {
        $deducted = (int) data_get($post->ai_metadata, 'billing.image_deducted', 0)
            + (int) data_get($post->ai_metadata, 'billing.video_deducted', 0);

        if ($deducted > 0) {
            return $post;
        }

        $group = data_get($post->ai_metadata, 'shared_content_group');

        if (! $group) {
            return $post;
        }

        $primary = SocialMediaAgentPost::query()
            ->where('agent_id', $post->agent_id)
            ->whereJsonContains('ai_metadata->shared_content_group', $group)
            ->whereJsonContains('ai_metadata->shared_content_primary', true)
            ->first();

        return $primary ?? $post;
    }
}
