<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Services\LatePostAnalyticsService;

class SocialMediaAgentPostAnalyticsService
{
    public function __construct(
        protected LatePostAnalyticsService $lateAnalytics
    ) {}

    /**
     * Fetch analytics from GetLate for a single post (user-initiated, not scheduled).
     *
     * @return array{success: bool, rate_limited?: bool, message?: string, analytics?: array<string, mixed>, metrics?: array<string, mixed>, platformAnalytics?: mixed, syncStatus?: mixed, fetched_at?: string}
     */
    public function fetchForAgentPost(SocialMediaAgentPost $post): array
    {
        $post->loadMissing('socialPost');

        $latePostId = $this->lateAnalytics->resolveLatePostIdForAgentPost($post);

        if (! $latePostId) {
            return [
                'success' => false,
                'message' => __('This post has not been published yet.'),
            ];
        }

        $result = $this->lateAnalytics->fetchByLatePostId($latePostId);

        if (! ($result['success'] ?? false)) {
            return $result;
        }

        return array_merge($result, [
            'fetched_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $metrics
     */
    public static function extractImpressions(?array $metrics): int
    {
        if (! is_array($metrics) || $metrics === []) {
            return 0;
        }

        foreach (['impressions', 'view_count', 'impression_count', 'views', 'play_count'] as $key) {
            $value = data_get($metrics, $key);

            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return 0;
    }
}
