<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Services;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Support\AnalyticsDashboardChartBuilder;
use App\Models\User;
use App\Services\LateManager;
use App\Services\LatePostAnalyticsNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LateAnalyticsDashboardService
{
    private const CACHE_TTL_MINUTES = 60;

    /** @var array<int, int> */
    private const DAY_FILTER_PRESETS = [7, 30, 90, 180, 365];

    public function __construct(
        protected LateManager $late,
        protected AnalyticsDashboardChartBuilder $chartBuilder
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function resolveFilters(User $user, array $filters = []): array
    {
        $validProfileIds = $user->lateProfiles()
            ->orderBy('id')
            ->pluck('late_profile_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $firstProfileId = $validProfileIds[0] ?? '';
        $requestedProfile = (string) ($filters['profile_id'] ?? '');

        if (
            $requestedProfile === ''
            || $requestedProfile === 'all'
            || ! in_array($requestedProfile, $validProfileIds, true)
        ) {
            $requestedProfile = $firstProfileId;
        }

        return [
            'days'       => $this->resolveDays($filters),
            'platform'   => (string) ($filters['platform'] ?? 'all'),
            'profile_id' => $requestedProfile,
            'source'     => (string) ($filters['source'] ?? 'all'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveDays(array $filters): int
    {
        $days = (int) ($filters['days'] ?? 30);

        if (in_array($days, self::DAY_FILTER_PRESETS, true)) {
            return $days;
        }

        return 30;
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public static function dayFilterOptions(): array
    {
        return [
            ['value' => 7, 'label' => __('Last 7 days')],
            ['value' => 30, 'label' => __('Last 30 days')],
            ['value' => 90, 'label' => __('Last 90 days')],
            ['value' => 180, 'label' => __('Last 6 months')],
            ['value' => 365, 'label' => __('Last year')],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchForUser(User $user, array $filters = []): array
    {
        $filters = $this->resolveFilters($user, $filters);

        return Cache::remember(
            $this->cacheKey($user, $filters),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn () => $this->fetchFresh($user, $filters)
        );
    }

    /**
     * Fetch live data and overwrite the cached payload.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function refreshForUser(User $user, array $filters = []): array
    {
        $filters = $this->resolveFilters($user, $filters);
        $dashboard = $this->fetchFresh($user, $filters);

        Cache::put(
            $this->cacheKey($user, $filters),
            $dashboard,
            now()->addMinutes(self::CACHE_TTL_MINUTES)
        );

        return $dashboard;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function cacheKey(User $user, array $filters): string
    {
        return sprintf(
            'sma:analytics:%d:%s',
            $user->id,
            md5(json_encode($filters) ?: '')
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function fetchFresh(User $user, array $filters = []): array
    {
        $filters = $this->resolveFilters($user, $filters);
        $query = $this->buildQuery($user, $filters);

        $listResult = $this->late->fetchAnalyticsList($query + [
            'sortBy' => 'engagement',
            'order'  => 'desc',
            'limit'  => 25,
            'page'   => 1,
        ]);

        if ($this->isBlockingFailure($listResult)) {
            return $this->failurePayload($listResult, $user, $filters);
        }

        $dailyResult = $this->late->fetchDailyMetrics($query + ['attribution' => 'received']);
        $followersResult = $this->late->fetchFollowerStats($query);
        $bestTimeResult = $this->late->fetchBestTimeToPost($query);
        $frequencyResult = $this->late->fetchPostingFrequency($query);
        $decayResult = $this->late->fetchContentDecay($query);

        $listData = is_array($listResult['data'] ?? null) ? $listResult['data'] : [];
        $dailyData = is_array($dailyResult['data'] ?? null) ? $dailyResult['data'] : [];
        $followersData = is_array($followersResult['data'] ?? null) ? $followersResult['data'] : [];
        $bestTimeData = is_array($bestTimeResult['data'] ?? null) ? $bestTimeResult['data'] : [];
        $frequencyData = is_array($frequencyResult['data'] ?? null) ? $frequencyResult['data'] : [];
        $decayData = is_array($decayResult['data'] ?? null) ? $decayResult['data'] : [];

        $topPosts = $this->transformTopPosts(
            is_array($listData['posts'] ?? null) ? $listData['posts'] : [],
            (int) $user->id
        );

        $charts = $this->chartBuilder->build(
            $dailyData,
            $followersData,
            $bestTimeData,
            $frequencyData,
            $decayData,
            $topPosts
        );

        if (isset($listData['overview']['total_posts'])) {
            $charts['overview']['posts_count'] = (int) $listData['overview']['total_posts'];
        }

        $accounts = is_array($listData['accounts'] ?? null) ? $listData['accounts'] : [];
        if ($accounts !== []) {
            $charts['overview']['total_followers'] = collect($accounts)
                ->sum(fn ($account) => (int) (is_array($account) ? ($account['followerCount'] ?? $account['followers'] ?? 0) : 0));
        }

        return [
            'success'              => true,
            'has_analytics_access' => (bool) ($listData['has_analytics_access'] ?? true),
            'overview'             => $charts['overview'],
            'best_post'            => $charts['best_post'],
            'top_posts'            => $topPosts,
            'platform_breakdown'   => $charts['platform_breakdown'],
            'charts'               => [
                'posts_per_platform'   => $charts['posts_per_platform'],
                'likes_per_platform'   => $charts['likes_per_platform'],
                'posts_over_time'      => $charts['posts_over_time'],
                'engagement_over_time' => $charts['engagement_over_time'],
                'follower_evolution'   => $charts['follower_evolution'],
                'best_time'            => $charts['best_time'],
                'posting_frequency'    => $charts['posting_frequency'],
                'content_decay'        => $charts['content_decay'],
            ],
            'filters'              => $this->availableFilters($user, $filters),
            'last_sync'            => data_get($listData, 'overview.last_sync'),
            'warnings'             => $this->collectWarnings($dailyResult, $followersResult, $bestTimeResult, $frequencyResult, $decayResult),
            'fetched_at'           => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function buildQuery(User $user, array $filters): array
    {
        $days = (int) ($filters['days'] ?? 30);

        return array_filter([
            'fromDate'  => Carbon::now()->subDays($days)->toDateString(),
            'toDate'    => Carbon::now()->toDateString(),
            'platform'  => $filters['platform'] ?? null,
            'profileId' => $filters['profile_id'] ?? null,
            'source'    => $filters['source'] ?? 'all',
        ], fn ($value) => $value !== null && $value !== '' && $value !== 'all');
    }

    /**
     * @param  array<int, array<string, mixed>>  $posts
     * @return array<int, array<string, mixed>>
     */
    private function transformTopPosts(array $posts, int $userId): array
    {
        $latePostIds = collect($posts)
            ->map(fn ($post) => (string) ($post['postId'] ?? $post['latePostId'] ?? $post['_id'] ?? ''))
            ->filter()
            ->values();

        $agentPostMap = SocialMediaAgentPost::query()
            ->forUser($userId)
            ->whereHas('socialPost', fn ($query) => $query->whereIn('post_id', $latePostIds))
            ->with('socialPost:id,post_id')
            ->get()
            ->mapWithKeys(fn (SocialMediaAgentPost $post) => [
                (string) $post->socialPost?->post_id => $post->id,
            ]);

        return collect($posts)
            ->filter(fn ($post) => is_array($post))
            ->map(function (array $post) use ($agentPostMap): array {
                $analytics = is_array($post['analytics'] ?? null) ? $post['analytics'] : [];
                $metrics = LatePostAnalyticsNormalizer::toMetricSnapshot($analytics, $post);
                $latePostId = (string) ($post['postId'] ?? $post['latePostId'] ?? $post['_id'] ?? '');
                $platform = strtolower((string) ($post['platform'] ?? ''));
                $platform = $platform === 'twitter' ? 'x' : $platform;

                return [
                    'late_post_id'     => $latePostId,
                    'agent_post_id'    => $agentPostMap->get($latePostId),
                    'content'          => Str::limit(trim(strip_tags((string) ($post['content'] ?? ''))), 120),
                    'platform'         => $platform,
                    'platform_label'   => PlatformEnum::tryFrom($platform)?->label() ?? Str::headline($platform),
                    'published_at'     => isset($post['publishedAt'])
                        ? Carbon::parse($post['publishedAt'])->timezone(config('app.timezone'))->format('M j, Y')
                        : null,
                    'thumbnail_url'    => $post['thumbnailUrl'] ?? data_get($post, 'mediaItems.0.thumbnail'),
                    'platform_post_url'=> $post['platformPostUrl'] ?? null,
                    'metrics'          => $metrics,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function availableFilters(User $user, array $filters): array
    {
        $filters = $this->resolveFilters($user, $filters);

        return [
            'days'        => $filters['days'],
            'platform'    => $filters['platform'],
            'profile_id'  => $filters['profile_id'],
            'source'      => $filters['source'],
            'platforms'   => collect(PlatformEnum::all())
                ->map(fn (PlatformEnum $platform) => [
                    'value' => $platform->value,
                    'label' => $platform->label(),
                ])
                ->values()
                ->all(),
            'profiles'    => $this->profileFilterOptions($user),
            'day_options' => self::dayFilterOptions(),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string, account_count: int}>
     */
    private function profileFilterOptions(User $user): array
    {
        $platforms = SocialMediaPlatform::query()
            ->where('user_id', $user->id)
            ->get(['credentials']);

        return $user->lateProfiles()
            ->orderBy('id')
            ->get(['late_profile_id'])
            ->values()
            ->map(function ($profile, int $index) use ($platforms): array {
                $profileId = (string) $profile->late_profile_id;
                $accountCount = $platforms->filter(
                    fn (SocialMediaPlatform $platform) => (string) data_get($platform->credentials, 'late_profile_id') === $profileId
                )->count();

                return [
                    'value'         => $profileId,
                    'label'         => __('Profile :number (:count accounts)', [
                        'number' => $index + 1,
                        'count'  => $accountCount,
                    ]),
                    'account_count' => $accountCount,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function isBlockingFailure(array $result): bool
    {
        if ($result['success'] ?? false) {
            return false;
        }

        return (bool) ($result['addon_required'] ?? false)
            || (bool) ($result['rate_limited'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function failurePayload(array $result, User $user, array $filters = []): array
    {
        return [
            'success'        => false,
            'message'        => $result['message'] ?? __('Failed to load analytics.'),
            'addon_required' => (bool) ($result['addon_required'] ?? false),
            'rate_limited'   => (bool) ($result['rate_limited'] ?? false),
            'filters'        => $this->availableFilters($user, $filters),
            'overview'       => [],
            'top_posts'      => [],
            'charts'         => [],
            'platform_breakdown' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  ...$results
     * @return array<int, string>
     */
    private function collectWarnings(array ...$results): array
    {
        $warnings = [];

        foreach ($results as $result) {
            if (($result['success'] ?? false) || ($result['addon_required'] ?? false)) {
                continue;
            }

            $message = trim((string) ($result['message'] ?? ''));
            if ($message !== '') {
                $warnings[] = $message;
            }
        }

        return array_values(array_unique($warnings));
    }
}
