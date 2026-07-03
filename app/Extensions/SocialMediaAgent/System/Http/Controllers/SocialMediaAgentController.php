<?php

namespace App\Extensions\SocialMediaAgent\System\Http\Controllers;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\SocialMedia\System\Enums\StatusEnum;
use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;
use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use App\Extensions\SocialMedia\System\Support\SocialMediaAccountSummary;
use App\Extensions\SocialMedia\System\Services\Publisher\Contracts\BasePublisherService;
use App\Extensions\SocialMedia\System\Services\Publisher\PublisherDriver;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use App\Extensions\SocialMediaAgent\System\Services\ImageGenerationService;
use App\Extensions\SocialMediaAgent\System\Services\PendingSocialMediaAgentMediaPollService;
use App\Extensions\SocialMediaAgent\System\Services\PostGenerationService;
use App\Extensions\SocialMediaAgent\System\Services\LateAnalyticsDashboardService;
use App\Extensions\SocialMediaAgent\System\Services\SocialMediaAgentPostAnalyticsService;
use App\Extensions\SocialMediaAgent\System\Services\TargetAudienceService;
use App\Extensions\SocialMediaAgent\System\Services\VideoGenerationService;
use App\Extensions\SocialMediaAgent\System\Services\WebScrapingService;
use App\Extensions\SocialMediaAgent\System\Support\PlatformMediaSpec;
use App\Extensions\SocialMediaAgent\System\Support\PostAnalyticsChartBuilder;
use App\Extensions\SocialMedia\System\Support\PlatformPublishingCapability;
use App\Extensions\SocialMedia\System\Support\PlatformContentValidator;
use App\Extensions\SocialMedia\System\Support\SocialMediaPrePublishValidator;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentCreditService;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentGenerationCache;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentPollJobDispatcher;
use App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory;
use App\Helpers\Classes\Helper;
use App\Http\Controllers\Controller;
use App\Services\LateManager;
use DateTime;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SocialMediaAgentController extends Controller
{
    private string $scrapedContentCachePrefix = 'social_media_agent:scrape:';

    private int $scrapedContentCacheTtlMinutes = 120;

    public function __invoke(): View
    {
        return $this->index();
    }

    /**
     * Dashboard page
     */
    public function index(): View
    {
        $userId = Auth::id();

        // Get all posts with status counts in one query
        $postsQuery = SocialMediaAgentPost::query()
            ->forUser($userId);

        // Get counts efficiently
        $pending_posts_count = (clone $postsQuery)
            ->reviewableDrafts()
            ->count();

        $media_pending_posts_count = (clone $postsQuery)
            ->pendingMediaDrafts()
            ->count();

        $scheduled_posts_count = (clone $postsQuery)
            ->where('status', SocialMediaAgentPost::STATUS_SCHEDULED)
            ->count();

        $total_posts_count = $postsQuery->count();

        // Get paginated posts
        $posts = SocialMediaAgentPost::query()
            ->forUser($userId)
			->whereIn('status', ['scheduled', 'published'])
            ->with(['agent', 'agent.user', 'platform', 'socialPost'])
            ->orderBy('updated_at', 'desc')
            ->paginate(10);

        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        $agentsQuery = SocialMediaAgent::query()
            ->where('user_id', $userId);

        $defaultAgent = (clone $agentsQuery)->orderByDesc('created_at')->first();

        $new_posts = (clone $postsQuery)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $new_published = (clone $postsQuery)
            ->where('status', SocialMediaAgentPost::STATUS_PUBLISHED)
            ->where('published_at', '>=', now()->subDay())
            ->count();

        $generationStatus = $defaultAgent ? SocialMediaAgentGenerationCache::currentStatus($defaultAgent) : ['status' => 'idle'];

        return view('social-media-agent::dashboard.index', [
            'pending_posts_count'        => $pending_posts_count,
            'media_pending_posts_count'  => $media_pending_posts_count,
            'scheduled_posts_count'      => $scheduled_posts_count,
            'total_posts_count'     => $total_posts_count,
            'posts'                 => $posts,
            'platforms'             => $platforms,
            'new_posts'             => $new_posts,
            'new_published'         => $new_published,
            'generation_status'     => $generationStatus,
            'defaultAgent'          => $defaultAgent,
        ]);
    }

    public function postItems(Request $request): View
    {
        $userId = Auth::id();

        // Parse filters - convert comma-separated strings to arrays
        $filters = collect($request->except(['page', 'post_style', 'per_page', 'id', 'start_date', 'end_date', 'date_column', 'platform']))
            ->map(fn ($value) => is_string($value) && str_contains($value, ',')
                ? explode(',', $value)
                : $value
            )
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->toArray();

        // Platform filter (string from PlatformEnum, filtered via relationship)
        $platformFilter = $request->input('platform');
        if ($platformFilter && is_string($platformFilter) && str_contains($platformFilter, ',')) {
            $platformFilter = explode(',', $platformFilter);
        }

        $postStyle = $request->get('post_style', 'carousel');
        $perPage = $request->integer('per_page', 10);

        // Date range filtering
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $dateColumn = $request->input('date_column', 'created_at');

        $baseQuery = fn () => SocialMediaAgentPost::query()
            ->forUser($userId)
            ->visibleForReview()
            ->whereIn('status', ['scheduled', 'published', 'failed', 'draft'])
            ->when($filters, function ($q) use ($filters) {
                foreach ($filters as $key => $value) {
                    if (is_array($value)) {
                        $q->whereIn($key, $value);
                    } else {
                        $q->where($key, $value);
                    }
                }
            })
            ->when($platformFilter, function ($q) use ($platformFilter) {
                $q->whereHas('platform', function ($query) use ($platformFilter) {
                    if (is_array($platformFilter)) {
                        $query->whereIn('platform', $platformFilter);
                    } else {
                        $query->where('platform', $platformFilter);
                    }
                });
            })
            ->when($startDate, fn ($q) => $q->where($dateColumn, '>=', $startDate))
            ->when($endDate, fn ($q) => $q->where($dateColumn, '<=', $endDate));

        $query = $baseQuery()
            ->with(['agent', 'agent.user', 'platform'])
            ->orderBy('created_at', 'desc');

        $posts = $query->paginate($perPage)->appends($request->except('page'));

        $view = 'social-media-agent::components.posts.carousel.post-items';

        if (! empty($postStyle)) {
            $view = 'social-media-agent::components.posts.' . $postStyle . '.post-items';
        }

        return view($view, [
            'posts' => $posts,
        ]);
    }

    /**
     * Calendar page
     */
    public function calendar(): View
    {
        $userId = Auth::id();

        $agents = SocialMediaAgent::query()
            ->where('user_id', Auth::id())
            ->with('posts')
            ->latest()
            ->get();

        return view('social-media-agent::calendar.index', [
            'agents' => $agents,
        ]);
    }

    /**
     * Posts page
     */
    public function posts(): View
    {
        $userId = Auth::id();

        $posts = SocialMediaAgentPost::query()
            ->forUser($userId)
            ->visibleForReview()
            ->whereIn('status', ['scheduled', 'published', 'failed', 'draft'])
            ->with(['agent', 'agent.user'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        $agents = SocialMediaAgent::query()
            ->where('user_id', $userId)
            ->get();

        return view('social-media-agent::posts.index', [
            'posts'         => $posts,
            'platformEnums' => PlatformEnum::all(),
            'platforms'     => $platforms,
            'agents'        => $agents,
        ]);
    }

    /**
     * Get pending posts count (API)
     */
    public function getPendingCount(): \Illuminate\Http\JsonResponse
    {
        $userId = Auth::id();

        $count = SocialMediaAgentPost::query()
            ->forUser($userId)
            ->reviewableDrafts()
            ->count();

        $mediaPendingCount = SocialMediaAgentPost::query()
            ->forUser($userId)
            ->pendingMediaDrafts()
            ->count();

        return response()->json([
            'success'                     => true,
            'count'                       => $count,
            'media_pending_posts_count'   => $mediaPendingCount,
        ]);
    }

    /**
     * Analytics dashboard — fetched on demand from Late / Zernio APIs.
     */
    public function analytics(Request $request, LateAnalyticsDashboardService $dashboardService): View
    {
        $filters = $dashboardService->resolveFilters($request->user(), [
            'days'       => (int) $request->input('days', 30),
            'platform'   => $request->input('platform', 'all'),
            'profile_id' => $request->input('profile_id'),
            'source'     => $request->input('source', 'all'),
        ]);

        $dashboard = $request->boolean('refresh')
            ? $dashboardService->refreshForUser($request->user(), $filters)
            : $dashboardService->fetchForUser($request->user(), $filters);

        return view('social-media-agent::analytics.index', [
            'dashboard' => $dashboard,
            'filters'   => $filters,
        ]);
    }

    public function analyticsData(Request $request, LateAnalyticsDashboardService $dashboardService): JsonResponse
    {
        $filters = $dashboardService->resolveFilters($request->user(), [
            'days'       => (int) $request->input('days', 30),
            'platform'   => $request->input('platform', 'all'),
            'profile_id' => $request->input('profile_id'),
            'source'     => $request->input('source', 'all'),
        ]);

        $dashboard = $dashboardService->refreshForUser($request->user(), $filters);

        if (! ($dashboard['success'] ?? false)) {
            $status = ! empty($dashboard['rate_limited']) ? 429 : 422;

            return response()->json($dashboard, $status);
        }

        return response()->json($dashboard);
    }

    public function postAnalyticsShow(
        SocialMediaAgentPost $post,
        SocialMediaAgentPostAnalyticsService $analyticsService,
        PostAnalyticsChartBuilder $chartBuilder
    ): View {
        $post->loadMissing('agent', 'socialPost', 'platform');

        if (! $post->belongsToUser((int) Auth::id())) {
            abort(403);
        }

        $result = $analyticsService->fetchForAgentPost($post);
        $publishedAt = $post->published_at ?? $post->socialPost?->posted_at;

        return $this->renderPostAnalyticsPage(
            $this->buildPostSummaryFromAgentPost($post),
            $result,
            $chartBuilder,
            $publishedAt
        );
    }

    /**
     * @param  array<string, mixed>  $postSummary
     * @param  array<string, mixed>  $result
     */
    private function renderPostAnalyticsPage(
        array $postSummary,
        array $result,
        PostAnalyticsChartBuilder $chartBuilder,
        ?Carbon $publishedAt = null
    ): View {
        $error = null;
        $syncNotice = null;
        $metrics = [];
        $fetchedAt = null;

        if (! ($result['success'] ?? false)) {
            $error = $result['message'] ?? __('Failed to load analytics.');
        } else {
            $metrics = is_array($result['metrics'] ?? null) ? $result['metrics'] : [];
            $fetchedAt = isset($result['fetched_at'])
                ? Carbon::parse($result['fetched_at'])->timezone(config('app.timezone'))->format('M j, Y g:i A')
                : null;

            if (
                ! empty($result['syncStatus']) && $result['syncStatus'] === 'pending'
                || str_contains(strtolower((string) ($result['message'] ?? '')), 'sync')
            ) {
                $syncNotice = $result['message'] ?? __('Still gathering analytics from the platform.');
            }
        }

        $charts = $chartBuilder->build($metrics, $publishedAt);

        return view('social-media-agent::analytics.post.show', [
            'postSummary' => $postSummary,
            'charts'      => $charts,
            'error'       => $error,
            'syncNotice'  => $syncNotice,
            'fetchedAt'   => $fetchedAt,
        ]);
    }

    private function buildPostSummaryFromAgentPost(SocialMediaAgentPost $post): array
    {
        $platform = $post->platform;
        $platformSlug = (string) ($platform?->platform ?? '');

        return [
            'id'              => $post->id,
            'content'         => (string) $post->content,
            'platform'        => $platformSlug,
            'platform_label'  => $platform?->platformLabel()
                ?? PlatformEnum::tryFrom($platformSlug)?->label()
                ?? Str::headline($platformSlug),
            'published_at'    => optional($post->published_at ?? $post->socialPost?->posted_at)
                ->timezone(config('app.timezone'))
                ->format('M j, Y g:i A'),
        ];
    }

    public function postAnalyticsData(SocialMediaAgentPost $post, SocialMediaAgentPostAnalyticsService $analyticsService): JsonResponse
    {
        $post->loadMissing('agent', 'socialPost', 'platform');

        if (! $post->belongsToUser((int) Auth::id())) {
            return response()->json([
                'success' => false,
                'message' => __('You are not authorized to view analytics for this post.'),
            ], 403);
        }

        $result = $analyticsService->fetchForAgentPost($post);

        if (! ($result['success'] ?? false)) {
            $status = ! empty($result['rate_limited']) ? 429 : 422;

            return response()->json([
                'success' => false,
                'status'  => ! empty($result['rate_limited']) ? 'rate_limit' : 'error',
                'message' => $result['message'] ?? __('Failed to load analytics.'),
            ], $status);
        }

        return response()->json([
            'success'           => true,
            'analytics'         => $result['analytics'] ?? [],
            'metrics'           => $result['metrics'] ?? [],
            'message'           => $result['message'] ?? null,
            'platformAnalytics' => $result['platformAnalytics'] ?? null,
            'syncStatus'        => $result['syncStatus'] ?? null,
            'fetched_at'        => $result['fetched_at'] ?? null,
        ]);
    }

    private function decodeJsonField($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return (array) $decoded;
            }
        }

        return [];
    }

    private function sanitizeScheduleTimes(array $times): array
    {
        return collect($times)
            ->map(function ($slot) {
                if (! is_array($slot)) {
                    return null;
                }

                $start = $slot['start'] ?? null;
                $end = $slot['end'] ?? null;

                if (! $start || ! $end) {
                    return null;
                }

                return array_filter([
                    'key'   => $slot['key'] ?? null,
                    'label' => $slot['label'] ?? null,
                    'start' => $start,
                    'end'   => $end,
                ], fn ($value) => $value !== null);
            })
            ->filter()
            ->values()
            ->all();
    }

    private function normalizeScheduleDays(array $days): array
    {
        $map = $this->getWeekDayMap();

        return collect($days)
            ->map(function ($day) use ($map) {
                if (is_numeric($day)) {
                    $intDay = (int) $day;

                    if ($intDay >= 1 && $intDay <= 7) {
                        return $map[$intDay] ?? null;
                    }

                    if ($intDay >= 0 && $intDay <= 6) {
                        $converted = (($intDay + 6) % 7) + 1; // Accept JS-style 0=Sunday

                        return $map[$converted] ?? null;
                    }

                    return null;
                }

                $normalized = strtolower(trim((string) $day));
                foreach ($map as $name) {
                    if ($normalized === strtolower($name)) {
                        return $name;
                    }
                }

                try {
                    return Carbon::parse($day)->format('l');
                } catch (Exception) {
                    return null;
                }
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function sanitizeScrapedContent(array $scrapedContent): array
    {
        if (empty($scrapedContent)) {
            return [];
        }

        $pages = collect($scrapedContent['pages'] ?? [])
            ->map(function ($page) {
                if (! is_array($page)) {
                    return null;
                }

                $headings = collect($page['headings'] ?? [])
                    ->map(fn ($heading) => $this->sanitizeString($heading ?? null, 160))
                    ->filter()
                    ->take(5)
                    ->values()
                    ->all();

                $sanitizedPage = array_filter([
                    'title'            => $this->sanitizeString($page['title'] ?? null, 200),
                    'meta_description' => $this->sanitizeString($page['meta_description'] ?? null, 400),
                    'content'          => $this->sanitizeString($page['content'] ?? null, 500),
                    'headings'         => ! empty($headings) ? $headings : null,
                ], fn ($value) => $value !== null && (! is_array($value) || ! empty($value)));

                return empty($sanitizedPage) ? null : $sanitizedPage;
            })
            ->filter()
            ->values()
            ->all();

        $pagesCount = count($pages);

        return array_filter([
            'summary'     => $this->sanitizeString($scrapedContent['summary'] ?? null, 1000),
            'base_url'    => $this->sanitizeString($scrapedContent['base_url'] ?? null, 255),
            'pages_count' => $pagesCount,
            'pages'       => $pages,
        ], fn ($value) => $value !== null && (! is_array($value) || ! empty($value)));
    }

    private function storeScrapedContentInCache(array $scrapedContent): ?string
    {
        if (empty($scrapedContent)) {
            return null;
        }

        $key = (string) Str::uuid();

        Cache::put(
            $this->scrapedContentCachePrefix . $key,
            $scrapedContent,
            now()->addMinutes($this->scrapedContentCacheTtlMinutes)
        );

        return $key;
    }

    private function getCachedScrapedContent(?string $cacheKey): array
    {
        if (! $cacheKey) {
            return [];
        }

        return Cache::get($this->scrapedContentCachePrefix . $cacheKey, []);
    }

    private function forgetScrapedContentCache(?string $cacheKey): void
    {
        if (! $cacheKey) {
            return;
        }

        Cache::forget($this->scrapedContentCachePrefix . $cacheKey);
    }

    private function sanitizeString($value, int $maxLength = 500): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        return Str::substr($trimmed, 0, $maxLength);
    }

    private function generateAISchedule(string $planType, int $dailyPostCount): array
    {
        $planType = strtolower($planType);

        $planDays = [
            'daily'   => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'weekly'  => ['Monday', 'Wednesday', 'Friday'],
            'monthly' => ['Tuesday', 'Thursday'],
        ];

        $days = $planDays[$planType] ?? $planDays['weekly'];

        $timeSlots = [
            ['key' => 'morning', 'label' => 'Morning Boost', 'start' => '09:00', 'end' => '11:00'],
            ['key' => 'midday', 'label' => 'Midday Momentum', 'start' => '12:00', 'end' => '14:00'],
            ['key' => 'evening', 'label' => 'Evening Spotlight', 'start' => '18:00', 'end' => '20:00'],
        ];

        $times = [];
        $totalSlots = max(1, min($dailyPostCount, 10));

        for ($i = 0; $i < $totalSlots; $i++) {
            $times[] = $timeSlots[$i % count($timeSlots)];
        }

        return [
            'days'  => $days,
            'times' => $times,
        ];
    }

    private function getWeekDayMap(): array
    {
        return [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];
    }

    /**
     * Accounts page
     */
    public function accounts(): View
    {
        $user = Auth::user();

        $planAiTools = is_array($user->plan_ai_tools)
            ? $user->plan_ai_tools
            : json_decode($user->plan_ai_tools, true);
        $lateUnlimited = isset($planAiTools['late_unlimited']) && $planAiTools['late_unlimited'];

        $userPlatforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        $agents = SocialMediaAgent::query()
            ->where('user_id', Auth::id())
            ->get();

        $summary = SocialMediaAccountSummary::fromPlatforms($user, $userPlatforms, $lateUnlimited);

        return view('social-media-agent::accounts.index', [
            'platforms'     => PlatformEnum::all(),
            'userPlatforms' => $userPlatforms,
            'agents'        => $agents,
            'summary'       => $summary,
            'lateUnlimited' => $lateUnlimited,
        ]);
    }

    /**
     * Chat page
     */
    public function chat(): View
    {
        return view('social-media-agent::chat.index', [
        ]);
    }

    /**
     * Show create wizard - Step 1: Platform Selection
     */
    public function create(): View
    {
        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        return view('social-media-agent::create.index', [
            'platforms' => $platforms,
        ]);
    }

    /**
     * Store the agent (Final wizard step)
     */
    public function store(Request $request): JsonResponse
    {
        if (Helper::appIsDemo()) {
            return response()->json([
                'type'    => 'error',
                'success' => false,
                'message' => __('This action is not allowed in the demo mode.'),
            ], 403);
        }

        if ($response = $this->ensureAgentCreationAllowed()) {
            return $response;
        }

        $validated = $request->validate([
            'name'                      => 'required|string|max:255',
            'platform_ids'              => 'required|array|min:1',
            'platform_ids.*'            => 'exists:ext_social_media_platforms,id',
            'site_url'                  => 'nullable|string|max:255|regex:/^(https?:\/\/)?([\w\-]+\.)+[\w\-]+(\/[\w\-._~:\/?#[\]@!$&\'()*+,;=]*)?$/i',
            'site_description'          => 'nullable|string',
            'scraped_content'           => 'nullable', // JSON string
            'scraped_content_cache_key' => 'nullable|string',
            'target_audience'           => 'nullable', // JSON string
            'post_types'                => 'required|array|min:1',
            'post_types.*'              => 'string',
            'tone'                      => 'required|string',
            'language'                  => 'required|string',
            'plan_type'                 => 'required|in:weekly,daily',
            'include_hashtags'          => 'nullable|in:0,1',
            'include_emoji'             => 'nullable|in:0,1',
            'has_image'                 => 'nullable|in:0,1',
            'has_video'                 => 'nullable|in:0,1',
            'publishing_type'           => 'nullable|string|in:'.implode(',', PostTypeEnum::values()),
            'hashtag_count'             => 'required|integer|min:0|max:30',
            'schedule_days'             => 'nullable|array',
            'schedule_days.*'           => 'string',
            'schedule_times'            => 'nullable', // JSON string
            'daily_post_count'          => 'required|integer|min:1|max:10',
            'ai_target_audience'        => 'sometimes|boolean',
            'ai_schedule'               => 'sometimes|boolean',
        ]);

        // Decode JSON strings
        $scrapedContentCacheKey = $validated['scraped_content_cache_key'] ?? null;
        $scrapedContentInput = $this->decodeJsonField($validated['scraped_content'] ?? null);
        if (empty($scrapedContentInput) && ! empty($scrapedContentCacheKey)) {
            $scrapedContentInput = $this->getCachedScrapedContent($scrapedContentCacheKey);
        }
        $scrapedContent = $this->sanitizeScrapedContent($scrapedContentInput);
        $targetAudience = $this->decodeJsonField($validated['target_audience'] ?? []);
        $scheduleDaysInput = $validated['schedule_days'] ?? [];
        $scheduleTimes = $this->sanitizeScheduleTimes($this->decodeJsonField($validated['schedule_times'] ?? []));

        // Convert string booleans to actual booleans
        $includeHashtags = ($validated['include_hashtags'] ?? '0') == '1';
        $includeEmoji = ($validated['include_emoji'] ?? '0') == '1';
        $hasImage = ($validated['has_image'] ?? '0') == '1';
        $hasVideo = ($validated['has_video'] ?? '0') == '1';
        $aiTargetAudience = filter_var($validated['ai_target_audience'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $aiSchedule = filter_var($validated['ai_schedule'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $publishingType = $validated['publishing_type'] ?? 'post';

        if ($hasImage && $hasVideo) {
            return response()->json([
                'success' => false,
                'message' => __('Please enable either images or video, not both.'),
                'errors'  => [
                    'has_image' => [__('Please enable either images or video, not both.')],
                    'has_video' => [__('Please enable either images or video, not both.')],
                ],
            ], 422);
        }

        if (PlatformPublishingCapability::isVideoOnlyPublishingType($publishingType)) {
            if ($hasImage) {
                return response()->json([
                    'success' => false,
                    'message' => __('Reels and Spotlight require video only.'),
                    'errors'  => [
                        'has_image' => [__('Disable images for this publishing type.')],
                    ],
                ], 422);
            }

            if (! $hasVideo) {
                return response()->json([
                    'success' => false,
                    'message' => __('Reels and Spotlight require video generation to be enabled.'),
                    'errors'  => [
                        'has_video' => [__('Enable video for this publishing type.')],
                    ],
                ], 422);
            }
        }

        $selectedPlatforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->whereIn('id', $validated['platform_ids'])
            ->get();

        if ($selectedPlatforms->count() !== count($validated['platform_ids'])) {
            return response()->json([
                'success' => false,
                'message' => __('One or more selected platforms are invalid.'),
                'errors'  => [
                    'platform_ids' => [__('One or more selected platforms are invalid.')],
                ],
            ], 422);
        }

        if (! PlatformPublishingCapability::validatePlatformSelection(
            $validated['platform_ids'],
            $selectedPlatforms,
            $hasImage,
            $hasVideo,
            $publishingType
        )) {
            return response()->json([
                'success' => false,
                'message' => __('One or more selected platforms do not support your media and post type settings.'),
                'errors'  => [
                    'platform_ids' => [__('One or more selected platforms do not support your media and post type settings.')],
                ],
            ], 422);
        }

        $normalizedScheduleDays = $this->normalizeScheduleDays($scheduleDaysInput);

        if (! $aiTargetAudience && empty($targetAudience)) {
            throw ValidationException::withMessages([
                'target_audience' => __('Please select a target audience or enable the AI option.'),
            ]);
        }

        if ($aiTargetAudience && empty($targetAudience)) {
            $targetService = new TargetAudienceService;
            $targetAudience = $targetService->generateTargets(
                $scrapedContent,
                $validated['site_description'] ?? null,
                [],
                Auth::user()
            );
        }

        if ($aiSchedule) {
            if (empty($normalizedScheduleDays) || empty($scheduleTimes)) {
                $generatedSchedule = $this->generateAISchedule($validated['plan_type'], (int) $validated['daily_post_count']);

                if (empty($normalizedScheduleDays)) {
                    $normalizedScheduleDays = $generatedSchedule['days'];
                }

                if (empty($scheduleTimes)) {
                    $scheduleTimes = $generatedSchedule['times'];
                }
            }
        } else {
            if (empty($normalizedScheduleDays)) {
                throw ValidationException::withMessages([
                    'schedule_days' => __('Please select at least one day or enable AI scheduling.'),
                ]);
            }

            if (empty($scheduleTimes)) {
                throw ValidationException::withMessages([
                    'schedule_times' => __('Please choose at least one time slot.'),
                ]);
            }
        }

        $agent = SocialMediaAgent::create([
            'user_id'            => Auth::id(),
            'name'               => $validated['name'],
            'platform_ids'       => $validated['platform_ids'],
            'site_url'           => $validated['site_url'] ?? null,
            'site_description'   => $validated['site_description'] ?? null,
            'scraped_content'    => $scrapedContent ?: null,
            'target_audience'    => $targetAudience,
            'post_types'         => $validated['post_types'],
            'tone'               => $validated['tone'],
            'language'           => $validated['language'],
            'hashtag_count'      => $includeHashtags ? $validated['hashtag_count'] : 0,
            'schedule_days'      => $normalizedScheduleDays,
            'schedule_times'     => $scheduleTimes,
            'daily_post_count'   => $validated['daily_post_count'],
            'has_image'          => $hasImage,
            'publishing_type'    => $validated['publishing_type'] ?? 'post',
            'is_active'          => true,
            'settings'           => [
                'plan_type'          => $validated['plan_type'],
                'include_hashtags'   => $includeHashtags,
                'include_emoji'      => $includeEmoji,
                'has_video'          => $hasVideo,
                'ai_target_audience' => $aiTargetAudience,
                'ai_schedule'        => $aiSchedule,
            ],
            'post_generation_status' => [
                'status' => 'idle',
            ],
        ]);

        if ($scrapedContentCacheKey) {
            $this->forgetScrapedContentCache($scrapedContentCacheKey);
        }

        $this->queuePostGeneration($agent);

        return response()->json([
            'success'  => true,
            'agent_id' => $agent->id,
            'message'  => __('Agent created successfully! Posts are being generated in the background.'),
        ]);
    }

    public function agents(): View
    {
        $agents = SocialMediaAgent::query()
            ->where('user_id', Auth::id())
            ->get();

        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        $determineAgentOfMonth = $this->determineAgentOfMonth($agents);

        return view('social-media-agent::agents.index', [
            'agents'                => $agents,
            'platforms'             => $platforms,
            'determineAgentOfMonth' => $determineAgentOfMonth,
        ]);
    }

    /**
     * Show edit form
     */
    public function edit(SocialMediaAgent $agent): View
    {
        $this->authorize('update', $agent);

        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->get();

        return view('social-media-agent::agent.edit', [
            'agent'     => $agent,
            'platforms' => $platforms,
        ]);
    }

    protected function determineAgentOfMonth(Collection $agents): ?SocialMediaAgent
    {
        if ($agents->isEmpty()) {
            return null;
        }

        $activeAgents = $agents->filter->is_active;
        $pool = $activeAgents->isNotEmpty() ? $activeAgents : $agents;

        return $pool
            ->sortByDesc(function (SocialMediaAgent $agent) {
                $engagement = $agent->average_engagement ?? 0;
                $impressions = $agent->average_impressions ?? 0;
                $created = optional($agent->created_at)->timestamp ?? 0;

                return ($engagement * 1000) + $impressions + ($created / 100000);
            })
            ->first();
    }

    /**
     * Update agent
     */
    public function update(Request $request, SocialMediaAgent $agent): RedirectResponse
    {
        $this->authorize('update', $agent);

        $validated = $request->validate([
            'name'             => 'required|string|max:255',
            'platform_ids'     => 'required|array|min:1',
            'is_active'        => 'boolean',
            'daily_post_count' => 'required|integer|min:1|max:10',
        ]);

        $validated['is_active'] = (bool) $request->has('is_active');

        $agent->update($validated);

        return redirect()
            ->route('dashboard.user.social-media.agent.edit', $agent->id)
            ->with([
                'status'  => 'success',
                'message' => __('Agent updated successfully!'),
                'type'    => 'success',
                'success' => __('Agent updated successfully!'),
            ]);
    }

    /**
     * Delete agent
     */
    public function destroy(SocialMediaAgent $agent): RedirectResponse
    {
        $this->authorize('delete', $agent);

        $this->preserveAgentPosts($agent);

        $agent->delete();

        return redirect()
            ->route('dashboard.user.social-media.agent.agents');
    }

    protected function preserveAgentPosts(SocialMediaAgent $agent): void
    {
        $snapshot = [
            'id'   => $agent->id,
            'name' => $agent->name,
        ];

        SocialMediaAgentPost::query()
            ->where('agent_id', $agent->id)
            ->orderBy('id')
            ->each(function (SocialMediaAgentPost $post) use ($agent, $snapshot): void {
                $metadata = $post->ai_metadata ?? [];
                $metadata['owner_user_id'] = $agent->user_id;
                $metadata['deleted_agent'] = array_merge($snapshot, [
                    'deleted_at' => now()->toIso8601String(),
                ]);

                $post->update(['ai_metadata' => $metadata]);
            });
    }

    // ==================== WIZARD AJAX ENDPOINTS ====================

    /**
     * AJAX: Scrape website (Step 2)
     */
    public function scrapeWebsite(Request $request): JsonResponse
    {
        $url = trim((string) $request->input('url'));
        if ($url !== '' && ! Str::startsWith($url, ['http://', 'https://'])) {
            $url = 'https://' . $url;
            $request->merge(['url' => $url]);
        }

        $request->validate([
            'url' => 'required|url',
        ]);

        $scraper = new WebScrapingService;
        $result = $scraper->setMaxPages(6)->scrapeWebsite($request->input('url'));

        if (! data_get($result, 'success')) {
            return response()->json($result);
        }

        $sanitizedContent = $this->sanitizeScrapedContent($result);
        $cacheKey = $this->storeScrapedContentInCache($sanitizedContent);

        return response()->json([
            'success'          => true,
            'cache_key'        => $cacheKey,
            'scraped_content'  => $sanitizedContent,
            'pages_count'      => data_get($sanitizedContent, 'pages_count', 0),
            'base_url'         => $sanitizedContent['base_url'] ?? null,
            'summary'          => $sanitizedContent['summary'] ?? null,
        ]);
    }

    /**
     * AJAX: Generate target audiences (Step 3)
     */
    public function generateTargets(Request $request): JsonResponse
    {
        $user = Auth::user();

        if ($user && ! SocialMediaAgentCreditService::hasTextCredits($user, EntityEnum::GPT_5_4_MINI)) {
            return response()->json([
                'success' => false,
                'message' => __('You have no credits left. Please consider upgrading your plan.'),
            ], 402);
        }

        $request->validate([
            'scraped_content'           => 'nullable|array',
            'scraped_content_cache_key' => 'nullable|string',
            'site_description'          => 'nullable|string',
            'existing_targets'          => 'nullable|array',
            'existing_targets.*'        => 'nullable|string',
        ]);

        $scrapedContent = $request->input('scraped_content');

        if (! is_array($scrapedContent)) {
            $scrapedContent = $this->decodeJsonField($scrapedContent);
        }

        if (empty($scrapedContent) && $request->filled('scraped_content_cache_key')) {
            $scrapedContent = $this->getCachedScrapedContent($request->input('scraped_content_cache_key'));
        }

        $scrapedContent = $this->sanitizeScrapedContent($scrapedContent);

        $targetService = new TargetAudienceService;
        $targets = $targetService->generateTargets(
            $scrapedContent,
            $request->input('site_description'),
            $request->input('existing_targets', []),
            Auth::user()
        );

        return response()->json([
            'success' => true,
            'targets' => $targets,
        ]);
    }

    /**
     * AJAX: Preview post generation
     */
    public function previewPost(Request $request): JsonResponse
    {
        // Create temporary agent object for preview
        $tempAgent = new SocialMediaAgent($request->all());

        $postService = new PostGenerationService;
        $post = $postService->generatePost($tempAgent);

        return response()->json($post);
    }

    // ==================== POST MANAGEMENT ====================

    /**
     * Get posts (API)
     */
    public function getPosts(Request $request): JsonResponse
    {
        $userId = Auth::id();
        $perPage = (int) $request->integer('per_page', 10);

        $allowedDateColumns = ['created_at', 'scheduled_at', 'published_at'];
        $dateColumn = $request->input('date_column', 'created_at');
        if (! in_array($dateColumn, $allowedDateColumns, true)) {
            $dateColumn = 'created_at';
        }

        $startDate = $this->parseDateOrNull($request->input('start_date'));
        $endDate = $this->parseDateOrNull($request->input('end_date'));

        $rawFilters = $request->only([
            'status',
            'platform_id',
            'agent_id',
            'post_type',
        ]);

        $filters = array_filter($rawFilters, fn ($value) => $value !== null && $value !== '');
        $search = trim((string) $request->input('search', ''));
        $includePendingMedia = $request->filled('id') || $request->boolean('include_pending_media');

        $filterHandlers = [
            'status'      => fn ($query, $value) => $query->where('status', $value),
            'platform_id' => fn ($query, $value) => $query->where('platform_id', $value),
            'agent_id'    => fn ($query, $value) => $query->where('agent_id', $value),
            'post_type'   => fn ($query, $value) => $query->where('post_type', $value),
        ];

        $baseQuery = fn () => tap(SocialMediaAgentPost::query(), function ($query) use ($userId, $filters, $filterHandlers, $startDate, $endDate, $dateColumn, $search, $includePendingMedia) {
            $query->forUser($userId);

            if (! $includePendingMedia) {
                $query->visibleForReview();
            }

            foreach ($filters as $key => $value) {
                if (isset($filterHandlers[$key])) {
                    $filterHandlers[$key]($query, $value);
                }
            }

            if ($startDate) {
                $query->whereDate($dateColumn, '>=', $startDate);
            }

            if ($endDate) {
                $query->whereDate($dateColumn, '<=', $endDate);
            }

            if ($search !== '') {
                $query->where(function ($builder) use ($search) {
                    $builder
                        ->where('content', 'like', "%{$search}%")
                        ->orWhere('hashtags', 'like', "%{$search}%");
                });
            }
        });

        // Cursor-based pagination when 'id' is provided
        if ($request->has('id')) {
            $postId = $request->input('id');
            $post = $baseQuery()->with(['agent', 'platform'])->find($postId);

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => 'Post not found',
                ], 404);
            }

            // Get total count
            $total = $baseQuery()->count();

            // Get position of current post (how many posts come before it)
            $position = $baseQuery()
                ->where('created_at', '>', $post->created_at)
                ->count();

            // Get previous post (newer than current, ordered by created_at desc)
            $prevPost = $baseQuery()
                ->where('created_at', '>', $post->created_at)
                ->orderBy('created_at', 'asc')
                ->first(['id']);

            // Get next post (older than current, ordered by created_at desc)
            $nextPost = $baseQuery()
                ->where('created_at', '<', $post->created_at)
                ->orderBy('created_at', 'desc')
                ->first(['id']);

            // Build URL helper
            $buildUrl = function (?int $id) use ($request, $filters, $perPage) {
                if ($id === null) {
                    return null;
                }
                $params = array_merge($filters, [
                    'id'       => $id,
                    'per_page' => $perPage,
                ]);

                return $request->url() . '?' . http_build_query($params);
            };

            $path = $request->url();
            $prevPageUrl = $buildUrl($prevPost?->id);
            $nextPageUrl = $buildUrl($nextPost?->id);

            // Build Laravel paginator-like response
            return response()->json([
                'success' => true,
                'posts'   => [
                    'current_page'   => $position + 1,
                    'data'           => [$post],
                    'first_page_url' => null,
                    'from'           => $position + 1,
                    'last_page'      => $total,
                    'last_page_url'  => null,
                    'links'          => [
                        [
                            'url'    => $prevPageUrl,
                            'label'  => 'pagination.previous',
                            'active' => false,
                        ],
                        [
                            'url'    => $buildUrl($post->id),
                            'label'  => (string) ($position + 1),
                            'active' => true,
                        ],
                        [
                            'url'    => $nextPageUrl,
                            'label'  => 'pagination.next',
                            'active' => false,
                        ],
                    ],
                    'next_page_url' => $nextPageUrl,
                    'path'          => $path,
                    'per_page'      => $perPage,
                    'prev_page_url' => $prevPageUrl,
                    'to'            => $position + 1,
                    'total'         => $total,
                    // Extra fields for cursor navigation
                    'prev_post_id'    => $prevPost?->id,
                    'next_post_id'    => $nextPost?->id,
                    'current_post_id' => $post->id,
                ],
            ]);
        }

        // Standard page-based pagination
        $query = $baseQuery()
            ->with(['agent', 'platform'])
            ->latest();

        $posts = $query->paginate($perPage)->appends($request->except('page'));

        return response()->json([
            'success' => true,
            'posts'   => $posts,
        ]);
    }

    /**
     * Store a manually created post
     */
    public function storePost(Request $request): JsonResponse
    {
        if ($response = $this->ensureMonthlyPostCreationAllowed()) {
            return $response;
        }

        $this->validate($request, [
            'platform_id'          => 'required|exists:ext_social_media_platforms,id',
            'agent_id'             => 'required|exists:ext_social_media_agents,id',
            'post_type'            => 'required|string|max:100',
            'publishing_type'      => 'nullable|string|in:'.implode(',', PostTypeEnum::values()),
            'content'              => 'required|string',
            'media_urls'           => 'nullable|array',
            'media_urls.*'         => 'string|max:2048',
            'video_urls'           => 'nullable|array',
            'video_urls.*'         => 'string|max:2048',
            'scheduled_at'         => 'nullable|string',
            'personalized_content' => 'nullable|boolean',
        ]);

        $platform = SocialMediaPlatform::query()
            ->where('id', $request->integer('platform_id'))
            ->where('user_id', Auth::id())
            ->first();

        if (! $platform) {
            return response()->json([
                'success' => false,
                'message' => __('The selected platform could not be found.'),
            ], 422);
        }

        $agent = SocialMediaAgent::query()
            ->where('id', $request->integer('agent_id'))
            ->where('user_id', Auth::id())
            ->first();

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => __('The selected agent could not be found.'),
            ], 422);
        }

        $publishingType = strtolower((string) $request->input('publishing_type', PostTypeEnum::Post->value));

        $contentError = PlatformContentValidator::validateContentLength(
            (string) $request->input('content', ''),
            (string) $platform->platform,
            $publishingType
        );

        if ($contentError !== null) {
            return response()->json([
                'success' => false,
                'message' => $contentError,
            ], 422);
        }

        $isPostNow = ! $request->filled('scheduled_at');

        if (! $request->input('scheduled_at')) {
            $request->merge(['scheduled_at' => now()->format('Y-m-d H:i:s')]);
        }

        $scheduledAt = $this->parseDateOrNull($request->input('scheduled_at'));

        //        if ($scheduledAt && $scheduledAt->isPast()) {
        //            return response()->json([
        //                'success' => false,
        //                'message' => __('The scheduled date cannot be in the past.'),
        //            ], 422);
        //        }

        $status = SocialMediaAgentPost::STATUS_SCHEDULED;

        $mediaUrls = collect($request->input('media_urls', []))
            ->filter(fn ($url) => is_string($url) && $url !== '')
            ->values()
            ->all();
        $videoUrls = collect($request->input('video_urls', []))
            ->filter(fn ($url) => is_string($url) && $url !== '')
            ->values()
            ->all();

        $platformSlug = strtolower((string) $platform->platform);
        $publishingType = strtolower((string) $request->input('publishing_type', 'post'));
        $hasImage = ! empty($mediaUrls);
        $hasVideo = ! empty($videoUrls);
        $mediaType = $hasVideo ? 'video' : ($hasImage ? 'image' : null);

        $mediaError = PlatformPublishingCapability::mediaValidationError(
            $platformSlug,
            $mediaType,
            $hasImage || $hasVideo,
            $publishingType
        );

        if ($mediaError !== null) {
            return response()->json([
                'success' => false,
                'message' => $mediaError,
            ], 422);
        }

        $mixedMediaError = PlatformPublishingCapability::mixedMediaValidationError($platformSlug, $hasImage, $hasVideo);

        if ($mixedMediaError !== null) {
            return response()->json([
                'success' => false,
                'message' => $mixedMediaError,
            ], 422);
        }

        foreach (array_merge($mediaUrls, $videoUrls) as $mediaUrl) {
            $normalizedUrl = PlatformContentValidator::normalizeMediaReference((string) $mediaUrl);
            $mediaUrlError = PlatformContentValidator::validateMediaUrl(
                $normalizedUrl,
                rtrim((string) config('app.url'), '/')
            );

            if ($mediaUrlError !== null) {
                return response()->json([
                    'success' => false,
                    'message' => $mediaUrlError,
                ], 422);
            }
        }

        if (! $hasImage && ! $hasVideo && ! PlatformPublishingCapability::supports($platformSlug, 'text', $publishingType)) {
            return response()->json([
                'success' => false,
                'message' => __('Please upload an image or video before posting.'),
            ], 422);
        }

        $aiMetadata = array_filter([
            'personalized_content' => (bool) $request->boolean('personalized_content'),
            'source'               => 'manual_composer',
        ]);

        $post = SocialMediaAgentPost::create([
            'agent_id'        => $agent->id,
            'platform_id'     => $platform->id,
            'content'         => $request->input('content'),
            'post_type'       => $request->input('post_type'),
            'publishing_type' => $request->input('publishing_type', 'post'),
            'media_urls'      => $mediaUrls,
            'video_urls'      => $videoUrls,
            'video_status'    => count($videoUrls) ? 'completed' : 'none',
            'status'          => $status,
            'scheduled_at'    => $scheduledAt,
            'ai_metadata'     => $aiMetadata,
        ]);

        if ($status === SocialMediaAgentPost::STATUS_SCHEDULED) {
            $socialPost = $this->syncSocialMediaPost($post);

            if ($socialPost) {
                $lateResult = $this->publishViaLate($request, $socialPost, $platform, $isPostNow);
                if ($lateResult instanceof JsonResponse) {
                    return $lateResult;
                }

                if (! ($lateResult['success'] ?? false)) {
                    $post->markAsFailed((string) ($lateResult['message'] ?? __('Post could not be published.')));

                    return app(LateManager::class)->publishErrorJsonResponse($lateResult);
                }

                $this->syncAgentPostFromLateOutcome($post, $socialPost, $lateResult);
            }
        }

        return response()->json([
            'success' => true,
            'message' => __('Post created successfully.'),
            'post'    => $post->fresh(['agent', 'platform', 'socialPost']),
        ]);
    }

    /**
     * Generate AI content for manual composer
     */
    public function generatePostContent(Request $request): JsonResponse
    {
        $this->validate($request, [
            'platform_id' => 'required|exists:ext_social_media_platforms,id',
            'agent_id'    => 'required|exists:ext_social_media_agents,id',
            'post_type'   => 'nullable|string',
        ]);

        $agent = SocialMediaAgent::query()
            ->where('id', $request->integer('agent_id'))
            ->where('user_id', Auth::id())
            ->first();

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => __('The selected agent could not be found.'),
            ], 422);
        }

        $postService = new PostGenerationService;
        $options = [];
        if ($request->filled('post_type')) {
            $options['post_type'] = $request->input('post_type');
        }

        $result = $postService->generatePost($agent, $options);

        if (! data_get($result, 'success')) {
            $status = ($result['insufficient_credits'] ?? false) ? 402 : 422;

            return response()->json([
                'success' => false,
                'message' => data_get($result, 'error', __('Content could not be generated.')),
            ], $status);
        }

        return response()->json([
            'success'   => true,
            'content'   => $result['content'] ?? '',
            'hashtags'  => $result['hashtags'] ?? [],
            'full_text' => $result['full_text'] ?? '',
            'post_type' => $result['post_type'] ?? 'text',
        ]);
    }

    /**
     * Generate AI image for manual composer
     */
    public function generatePostImage(Request $request): JsonResponse
    {
        $this->validate($request, [
            'content'     => 'required|string|min:10',
            'platform_id' => 'nullable|exists:ext_social_media_platforms,id',
            'agent_id'    => 'required|exists:ext_social_media_agents,id',
            'post_id'     => 'nullable|exists:ext_social_media_agent_posts,id',
        ]);

        $agent = SocialMediaAgent::query()
            ->where('id', $request->integer('agent_id'))
            ->where('user_id', Auth::id())
            ->first();

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => __('The selected agent could not be found.'),
            ], 422);
        }

        // If post_id is provided, verify ownership
        $post = null;
        if ($request->has('post_id')) {
            $post = SocialMediaAgentPost::query()
                ->where('id', $request->integer('post_id'))
                ->where('agent_id', $agent->id)
                ->first();

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => __('The selected post could not be found.'),
                ], 422);
            }
        }

        $imageService = new ImageGenerationService;
        $platformSlug = null;
        $publishingType = $agent->publishing_type ?? 'post';
        $platformSlugs = PlatformMediaSpec::platformSlugsForAgent($agent);
        $usesSharedContent = count($agent->platform_ids ?? []) > 1;

        if ($post) {
            $post->loadMissing('platform');
            $platformSlug = $post->platform?->platform;
            $publishingType = $post->publishing_type?->value ?? $post->publishing_type ?? $publishingType;
        } elseif ($request->filled('platform_id')) {
            $platform = SocialMediaPlatform::query()
                ->where('id', $request->integer('platform_id'))
                ->where('user_id', Auth::id())
                ->first();
            $platformSlug = $platform?->platform;
        }

        $result = $imageService->generateImageForPost($request->input('content'), [
            'tone'            => $agent->tone,
            'language'        => $agent->language,
            'user'            => Auth::user(),
            'resolution'      => $request->input('resolution', '1K'),
            'platform'        => $usesSharedContent ? null : $platformSlug,
            'publishing_type' => $publishingType,
            'platform_slugs'  => $platformSlugs,
            'aspect_ratio'    => $usesSharedContent
                ? PlatformMediaSpec::compatibleImageAspectRatio($platformSlugs, $publishingType)
                : PlatformMediaSpec::imageAspectRatio((string) $platformSlug, $publishingType),
        ]);

        if (! data_get($result, 'success')) {
            $status = ($result['insufficient_credits'] ?? false) ? 402 : 422;

            return response()->json([
                'success' => false,
                'message' => data_get($result, 'error', __('Image could not be generated.')),
            ], $status);
        }

        // Update post if provided
        if ($post) {
            $imageStatus = ! empty($result['image_url'])
                ? 'completed'
                : ($result['status'] ?? 'pending');
            $mediaUrls = ! empty($result['image_url']) ? [$result['image_url']] : [];

            $metadata = $post->ai_metadata ?? [];

            if ($usesSharedContent) {
                $metadata['shared_content'] = true;
                $metadata['shared_content_group'] = $metadata['shared_content_group']
                    ?? (string) \Illuminate\Support\Str::uuid();
                $metadata['shared_content_primary'] = (bool) data_get($metadata, 'shared_content_primary', true);
            }

            $isBillingPost = ! $usesSharedContent || (bool) data_get($metadata, 'shared_content_primary', true);
            $metadata = SocialMediaAgentCreditService::mergeBillingMetadata([
                'image_deducted' => $isBillingPost ? (int) ($result['credits_deducted'] ?? 0) : 0,
                'image_model'    => (string) ($result['image_model'] ?? $imageService->getModel()),
                'image_refunded' => false,
                'shared_media'   => $usesSharedContent && ! $isBillingPost,
            ], $metadata);
            $metadata['image_prompt'] = $result['prompt'] ?? null;
            $metadata['image_resolution'] = $request->input('resolution', '1K');

            if ($result['used_fallback'] ?? false) {
                $metadata['image_fallback_attempted'] = true;
                $metadata['image_fallback_from'] = $result['primary_model'] ?? null;
            }

            $updates = [
                'image_status'     => $imageStatus,
                'image_request_id' => $result['request_id'] ?? null,
                'image_model'      => (string) ($result['image_model'] ?? $imageService->getModel()),
                'ai_metadata'      => $metadata,
            ];

            if ($mediaUrls !== []) {
                $updates['media_urls'] = $mediaUrls;
            }

            if ($usesSharedContent) {
                SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);
                $post = $post->fresh();
            } else {
                $post->update($updates);
            }

            SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post->fresh());
        }

        return response()->json([
            'success'    => true,
            'image_url'  => $result['image_url'] ?? null,
            'request_id' => $result['request_id'] ?? null,
            'status'     => $result['status'] ?? null,
            'post'       => $post ? $post->load('platform') : null,
            'message'    => __('Image regeneration started successfully.'),
        ]);
    }

    /**
     * Generate AI video for an existing post (regenerate after failure).
     */
    public function generatePostVideo(Request $request): JsonResponse
    {
        $this->validate($request, [
            'content'     => 'required|string|min:10',
            'platform_id' => 'nullable|exists:ext_social_media_platforms,id',
            'agent_id'    => 'required|exists:ext_social_media_agents,id',
            'post_id'     => 'nullable|exists:ext_social_media_agent_posts,id',
        ]);

        $agent = SocialMediaAgent::query()
            ->where('id', $request->integer('agent_id'))
            ->where('user_id', Auth::id())
            ->first();

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => __('The selected agent could not be found.'),
            ], 422);
        }

        $post = null;

        if ($request->has('post_id')) {
            $post = SocialMediaAgentPost::query()
                ->where('id', $request->integer('post_id'))
                ->where('agent_id', $agent->id)
                ->first();

            if (! $post) {
                return response()->json([
                    'success' => false,
                    'message' => __('The selected post could not be found.'),
                ], 422);
            }
        }

        $videoService = new VideoGenerationService;
        $platformSlug = null;
        $publishingType = $agent->publishing_type ?? 'post';
        $platformSlugs = PlatformMediaSpec::platformSlugsForAgent($agent);
        $usesSharedContent = count($agent->platform_ids ?? []) > 1;

        if ($post) {
            $post->loadMissing('platform');
            $platformSlug = $post->platform?->platform;
            $publishingType = $post->publishing_type?->value ?? $post->publishing_type ?? $publishingType;
        } elseif ($request->filled('platform_id')) {
            $platform = SocialMediaPlatform::query()
                ->where('id', $request->integer('platform_id'))
                ->where('user_id', Auth::id())
                ->first();
            $platformSlug = $platform?->platform;
        }

        $result = $videoService->generateVideoForPost($request->input('content'), [
            'platform'        => $usesSharedContent ? ($platformSlugs[0] ?? '') : $platformSlug,
            'publishing_type' => $publishingType,
            'platform_slugs'  => $platformSlugs,
            'user'            => Auth::user(),
            'aspect_ratio'    => $usesSharedContent
                ? PlatformMediaSpec::compatibleVideoAspectRatio($platformSlugs, $publishingType)
                : PlatformMediaSpec::videoAspectRatio((string) $platformSlug, $publishingType),
        ]);

        if (! data_get($result, 'success')) {
            $status = ($result['insufficient_credits'] ?? false) ? 402 : 422;

            return response()->json([
                'success' => false,
                'message' => data_get($result, 'error', __('Video could not be generated.')),
            ], $status);
        }

        if ($post) {
            $videoStatus = ! empty($result['video_url'])
                ? 'completed'
                : ($result['status'] ?? 'pending');
            $videoUrls = ! empty($result['video_url']) ? [$result['video_url']] : [];

            $metadata = $post->ai_metadata ?? [];

            if ($usesSharedContent) {
                $metadata['shared_content'] = true;
                $metadata['shared_content_group'] = $metadata['shared_content_group']
                    ?? (string) \Illuminate\Support\Str::uuid();
                $metadata['shared_content_primary'] = (bool) data_get($metadata, 'shared_content_primary', true);
            }

            $isBillingPost = ! $usesSharedContent || (bool) data_get($metadata, 'shared_content_primary', true);
            $metadata = SocialMediaAgentCreditService::mergeBillingMetadata([
                'video_deducted' => $isBillingPost ? (int) ($result['credits_deducted'] ?? 0) : 0,
                'video_model'    => (string) ($result['video_model'] ?? VideoGenerationService::KIE_VEO_MODEL),
                'video_refunded' => false,
                'shared_media'   => $usesSharedContent && ! $isBillingPost,
            ], $metadata);

            $updates = SocialMediaAgentSharedPostFactory::buildVideoPollUpdates($post, $videoStatus, $videoUrls !== [] ? $videoUrls : null);
            $updates['video_request_id'] = $result['request_id'] ?? null;
            $updates['error_message'] = null;
            $updates['ai_metadata'] = array_merge($metadata, $updates['ai_metadata'] ?? []);

            if ($usesSharedContent) {
                SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);
                $post = $post->fresh();
            } else {
                $post->update($updates);
            }

            SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($post->fresh());
        }

        return response()->json([
            'success'    => true,
            'video_url'  => $result['video_url'] ?? null,
            'request_id' => $result['request_id'] ?? null,
            'status'     => $result['status'] ?? null,
            'post'       => $post ? $post->load('platform') : null,
            'message'    => __('Video regeneration started successfully.'),
        ]);
    }

    /**
     * Generate posts for agent
     */
    public function generatePosts(SocialMediaAgent $agent): RedirectResponse
    {
        $this->authorize('update', $agent);

        $count = $this->generateInitialPosts($agent, 10);

        return back()->with('success', "{$count} posts generated successfully!");
    }

    /**
     * Approve a post (move to ext_social_media_posts and schedule via Late)
     */
    public function approvePost(Request $request, SocialMediaAgentPost $post): JsonResponse
    {
        $this->authorize('update', $post->agent);

        $post->loadMissing(['agent', 'platform']);

        DB::beginTransaction();

        try {
            $scheduledAt = $post->scheduled_at
                ? Carbon::parse($post->scheduled_at)
                : now();

            $post->markAsScheduled($scheduledAt);

            $socialPost = $this->syncSocialMediaPost($post);

            if (! $socialPost || ! $post->platform) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => __('Failed to prepare post for publishing.'),
                ], 422);
            }

            $isPostNow = $scheduledAt->lte(now());
            $lateResult = $this->publishViaLate($request, $socialPost, $post->platform, $isPostNow);

            if ($lateResult instanceof JsonResponse) {
                DB::rollBack();

                return $lateResult;
            }

            if (! ($lateResult['success'] ?? false)) {
                DB::rollBack();

                return app(LateManager::class)->publishErrorJsonResponse($lateResult);
            }

            $this->syncAgentPostFromLateOutcome($post, $socialPost, $lateResult);

            DB::commit();
            $this->queuePostGeneration($post->agent);

            $message = match ($lateResult['status'] ?? '') {
                StatusEnum::published->value => __('Post approved and published!'),
                StatusEnum::partial->value => (string) ($lateResult['message'] ?? __('Post was partially published.')),
                default => __('Post approved and scheduled!'),
            };

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        } catch (Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve post: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve multiple posts
     */
    public function approveBulk(Request $request, SocialMediaAgent $agent): JsonResponse
    {
        $this->authorize('update', $agent);

        $request->validate([
            'post_ids'   => 'required|array',
            'post_ids.*' => 'exists:ext_social_media_agent_posts,id',
        ]);

        $approved = 0;
        $failed = 0;

        foreach ($request->input('post_ids') as $postId) {
            $post = SocialMediaAgentPost::with(['agent', 'platform'])->find($postId);

            if ($post && $post->agent_id === $agent->id) {
                try {
                    DB::beginTransaction();

                    $scheduledAt = $post->scheduled_at
                        ? Carbon::parse($post->scheduled_at)
                        : now();

                    $post->markAsScheduled($scheduledAt);

                    $socialPost = $this->syncSocialMediaPost($post);

                    if (! $socialPost || ! $post->platform) {
                        DB::rollBack();
                        $failed++;

                        continue;
                    }

                    $isPostNow = $scheduledAt->lte(now());
                    $lateResult = $this->publishViaLate($request, $socialPost, $post->platform, $isPostNow);

                    if ($lateResult instanceof JsonResponse) {
                        DB::rollBack();
                        $failed++;

                        continue;
                    }

                    if (! ($lateResult['success'] ?? false)) {
                        DB::rollBack();
                        $failed++;

                        continue;
                    }

                    $this->syncAgentPostFromLateOutcome($post, $socialPost, $lateResult);

                    DB::commit();
                    $approved++;
                } catch (Exception $e) {
                    DB::rollBack();
                    $failed++;
                }
            }
        }

        if ($approved > 0) {
            $this->queuePostGeneration($agent);
        }

        return response()->json([
            'success' => true,
            'message' => "{$approved} posts approved, {$failed} failed.",
        ]);
    }

    /**
     * Reject/delete a post
     */
    public function rejectPost(SocialMediaAgentPost $post): JsonResponse
    {
        if (Helper::appIsDemo()) {
            return response()->json([
                'type'    => 'error',
                'success' => false,
                'message' => __('This action is not allowed in the demo mode.'),
            ], 403);
        }

        $this->authorize('update', $post->agent);

        $post->delete();

        return response()->json([
            'success' => true,
            'message' => 'Post rejected and deleted.',
        ]);
    }

    /**
     * Duplicate a post
     */
    public function duplicatePost(SocialMediaAgentPost $post): JsonResponse
    {
        $this->authorize('update', $post->agent);

        $duplicate = $post->replicate([
            'status',
            'scheduled_at',
            'published_at',
            'approved_at',
            'platform_post_id',
            'platform_response',
            'image_request_id',
            'image_status',
        ]);

        $duplicate->status = SocialMediaAgentPost::STATUS_DRAFT;
        $duplicate->scheduled_at = null;
        $duplicate->published_at = null;
        $duplicate->approved_at = null;
        $duplicate->platform_post_id = null;
        $duplicate->platform_response = null;
        $duplicate->image_request_id = null;
        $duplicate->image_status = 'none';
        $duplicate->video_request_id = null;
        $duplicate->video_status = 'none';

        $metadata = $duplicate->ai_metadata ?? [];
        $metadata['manually_duplicated'] = true;
        $metadata['duplicated_from_post_id'] = $post->id;
        unset(
            $metadata['shared_content_primary'],
            $metadata['shared_content_group'],
            $metadata['shared_content'],
            $metadata['shared_slot_backfilled'],
            $metadata['adopted_from_duplicate']
        );
        $duplicate->ai_metadata = $metadata;

        $duplicate->save();

        return response()->json([
            'success' => true,
            'message' => __('Post duplicated successfully.'),
            'post'    => $duplicate->fresh(['agent', 'platform']),
        ]);
    }

    /**
     * Upload images (API)
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $files = $request->file('image');

        if (empty($files)) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a file',
            ]);
        }

        $files = is_array($files) ? $files : [$files];
        $stored = [];

        foreach ($files as $uploadedFile) {
            if (! $uploadedFile instanceof UploadedFile) {
                continue;
            }

            if (! isFileSecure($uploadedFile)) {
                continue;
            }

            $userId = auth()?->id();

            $fileDirectory = match ($uploadedFile->getClientMimeType()) {
                'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp' => 'images',
                'audio/mpeg', 'audio/wav', 'audio/ogg'                            => 'voices',
                default                                                           => 'others',
            };

            // Always relative, never full URL
            $baseDirectory = $userId
                ? "/uploads/media/{$fileDirectory}/u-{$userId}/"
                : '/uploads/guest/';

            $absoluteBase = public_path($baseDirectory);

            if (! File::exists($absoluteBase)) {
                File::makeDirectory($absoluteBase, 0755, true);
            }

            $originalName = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
            $extension = strtolower($uploadedFile->guessExtension() ?: 'bin');

            if ($extension === 'bin') {
                continue;
            }

            $safeBaseName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $originalName);
            $fileName = "{$safeBaseName}.{$extension}";
            $absolutePath = $absoluteBase . $fileName;

            // If file exists, compare hashes
            if (File::exists($absolutePath)) {
                $existingHash = sha1_file($absolutePath);
                $currentHash = sha1_file($uploadedFile->getRealPath());

                if ($existingHash === $currentHash) {
                    // Return existing file (relative)
                    $stored[] = $baseDirectory . $fileName;

                    continue;
                }

                // Different file, same name → append timestamp
                $timestamp = now()->format('YmdHis');
                $fileName = "{$safeBaseName}_{$timestamp}.{$extension}";
                $absolutePath = $absoluteBase . $fileName;
            }

            // Move file into place
            $uploadedFile->move($absoluteBase, $fileName);

            $stored[] = $baseDirectory . $fileName;
        }

        return response()->json([
            'success' => true,
            'items'   => $stored,
        ]);
    }

    /**
     * Upload videos (API)
     */
    public function uploadVideo(Request $request): JsonResponse
    {
        $files = $request->file('video');

        if (empty($files)) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a file',
            ]);
        }

        $files = is_array($files) ? $files : [$files];
        $stored = [];

        foreach ($files as $uploadedFile) {
            if (! $uploadedFile instanceof UploadedFile) {
                continue;
            }

            if (! isFileSecure($uploadedFile)) {
                continue;
            }

            $userId = auth()?->id();
            $baseDirectory = $userId
                ? "/uploads/media/videos/u-{$userId}/"
                : '/uploads/guest/';

            $absoluteBase = public_path($baseDirectory);

            if (! File::exists($absoluteBase)) {
                File::makeDirectory($absoluteBase, 0755, true);
            }

            $originalName = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
            $extension = strtolower($uploadedFile->guessExtension() ?: 'bin');

            if ($extension === 'bin') {
                continue;
            }

            $safeBaseName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $originalName);
            $fileName = "{$safeBaseName}.{$extension}";
            $absolutePath = $absoluteBase . $fileName;

            if (File::exists($absolutePath)) {
                $existingHash = sha1_file($absolutePath);
                $currentHash = sha1_file($uploadedFile->getRealPath());

                if ($existingHash === $currentHash) {
                    $stored[] = $baseDirectory . $fileName;
                    continue;
                }

                $timestamp = now()->format('YmdHis');
                $fileName = "{$safeBaseName}_{$timestamp}.{$extension}";
            }

            $uploadedFile->move($absoluteBase, $fileName);
            $stored[] = $baseDirectory . $fileName;
        }

        return response()->json([
            'success' => true,
            'items'   => $stored,
        ]);
    }

    /**
     * Update a post
     */
    public function updatePost(Request $request, SocialMediaAgentPost $post): JsonResponse
    {
        $this->authorize('update', $post->agent);

        if ($post->status === SocialMediaAgentPost::STATUS_PUBLISHED) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot update a published post.',
            ], 422);
        }

        $validated = $request->validate([
            'media_urls'   => 'nullable|array',
            'media_urls.*' => 'string|max:255',
            'video_urls'   => 'nullable|array',
            'video_urls.*' => 'string|max:255',
            'hashtags'     => 'nullable|array',
            'hashtags.*'   => 'string|max:100',
            'ai_metadata'  => 'nullable|array',
            'platform_id'  => 'required|exists:ext_social_media_platforms,id',
            'post_type'    => 'nullable|string',
            'scheduled_at' => 'nullable',
            'post_now'     => 'nullable|boolean',
            'content'      => 'required|string',
            'status'       => 'nullable|in:draft,scheduled',
        ]);

        $platform = SocialMediaPlatform::query()
            ->where('id', $validated['platform_id'])
            ->where('user_id', $post->agent->user_id)
            ->first();

        if (! $platform) {
            return response()->json([
                'success' => false,
                'message' => 'You are not allowed to use this platform.',
            ], 422);
        }

        $publishingType = strtolower((string) ($validated['publishing_type'] ?? $post->publishing_type ?? PostTypeEnum::Post->value));

        $contentError = PlatformContentValidator::validateContentLength(
            (string) $validated['content'],
            (string) $platform->platform,
            $publishingType
        );

        if ($contentError !== null) {
            return response()->json([
                'success' => false,
                'message' => $contentError,
            ], 422);
        }

        $mediaUrls = collect($validated['media_urls'] ?? [])->filter()->values()->all();
        $videoUrls = collect($validated['video_urls'] ?? [])->filter()->values()->all();

        $platformSlug = strtolower((string) $platform->platform);
        $publishingType = strtolower((string) ($validated['publishing_type'] ?? $post->publishing_type ?? PostTypeEnum::Post->value));
        $hasImage = ! empty($mediaUrls);
        $hasVideo = ! empty($videoUrls);
        $mediaType = $hasVideo ? 'video' : ($hasImage ? 'image' : null);

        $mediaError = PlatformPublishingCapability::mediaValidationError(
            $platformSlug,
            $mediaType,
            $hasImage || $hasVideo,
            $publishingType
        );

        if ($mediaError !== null) {
            return response()->json([
                'success' => false,
                'message' => $mediaError,
            ], 422);
        }

        $mixedMediaError = PlatformPublishingCapability::mixedMediaValidationError($platformSlug, $hasImage, $hasVideo);

        if ($mixedMediaError !== null) {
            return response()->json([
                'success' => false,
                'message' => $mixedMediaError,
            ], 422);
        }

        foreach (array_merge($mediaUrls, $videoUrls) as $mediaUrl) {
            $normalizedUrl = PlatformContentValidator::normalizeMediaReference((string) $mediaUrl);
            $mediaUrlError = PlatformContentValidator::validateMediaUrl(
                $normalizedUrl,
                rtrim((string) config('app.url'), '/')
            );

            if ($mediaUrlError !== null) {
                return response()->json([
                    'success' => false,
                    'message' => $mediaUrlError,
                ], 422);
            }
        }

        if (! $hasImage && ! $hasVideo && ! PlatformPublishingCapability::supports($platformSlug, 'text', $publishingType)) {
            return response()->json([
                'success' => false,
                'message' => __('Please upload an image or video before posting.'),
            ], 422);
        }

        $validated['media_urls'] = $mediaUrls;
        $validated['video_urls'] = $videoUrls;
        $validated['video_status'] = ! empty($videoUrls) ? 'completed' : 'none';

        $isPostNow = (bool) $request->boolean('post_now');
        if (! $isPostNow && empty($validated['scheduled_at'])) {
            $isPostNow = true;
        }

        if ($isPostNow) {
            $validated['scheduled_at'] = now();
            $validated['status'] = SocialMediaAgentPost::STATUS_SCHEDULED;
        }

        if (! empty($validated['scheduled_at'])) {
            try {
                $scheduledAt = Carbon::parse($validated['scheduled_at']);
            } catch (Exception) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid scheduled date.',
                ], 422);
            }

            if ($scheduledAt->isPast()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Scheduled time must be in the future.',
                ], 422);
            }

            $validated['scheduled_at'] = $scheduledAt;
            $validated['status'] = SocialMediaAgentPost::STATUS_SCHEDULED;
        }

        if (empty($validated['scheduled_at']) && isset($validated['status'])) {
            unset($validated['status']);
        }

        $post->update(array_filter($validated, fn ($value) => $value !== null));

        if ($post->status === SocialMediaAgentPost::STATUS_SCHEDULED) {
            $socialPost = $this->syncSocialMediaPost($post);
            if ($socialPost) {
                $lateResult = $this->publishViaLate($request, $socialPost, $platform, $isPostNow);
                if ($lateResult instanceof JsonResponse) {
                    return $lateResult;
                }

                if (! ($lateResult['success'] ?? false)) {
                    return app(LateManager::class)->publishErrorJsonResponse($lateResult);
                }

                $this->syncAgentPostFromLateOutcome($post, $socialPost, $lateResult);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Post updated successfully.',
            'post'    => $post->fresh(['agent', 'platform']),
        ]);
    }

    // ==================== HELPER METHODS ====================

    protected function resolveAgentForPlatform(int $platformId): ?SocialMediaAgent
    {
        return SocialMediaAgent::query()
            ->where('user_id', Auth::id())
            ->whereJsonContains('platform_ids', $platformId)
            ->first();
    }

    protected function queuePostGeneration(SocialMediaAgent $agent): void
    {
        SocialMediaAgentGenerationCache::forgetForUser($agent->user_id);

        $stats = SocialMediaAgentGenerationCache::computePostStats($agent);
        $plannedGenerationCount = $this->estimatePlannedGenerationCount($agent);

        $agent->update([
            'post_generation_status' => array_merge($agent->post_generation_status ?? [], [
                'status'    => 'queued',
                'queued_at' => now()->toDateTimeString(),
            ]),
        ]);

        SocialMediaAgentGenerationCache::mark($agent, 'queued', [
            'queued_at'           => now()->toIso8601String(),
            'generated_count'     => 0,
            'failed_count'        => 0,
            'total_requested'     => $plannedGenerationCount,
            'planned_posts_count' => $plannedGenerationCount,
        ] + $stats);
    }

    public function getGenerationStatus(Request $request): JsonResponse
    {
        $userId = Auth::id();
        $status = SocialMediaAgentGenerationCache::getForUser($userId);

        $agent = null;
        $agentIdFromStatus = (int) data_get($status, 'agent_id');

        if ($agentIdFromStatus > 0) {
            $agent = SocialMediaAgent::query()
                ->where('user_id', $userId)
                ->where('id', $agentIdFromStatus)
                ->first();
        }

        if (! $agent) {
            $agent = SocialMediaAgent::query()
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->first();
        }

        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => __('Agent not found.'),
            ], 404);
        }

        if (! $status) {
            $status = [
                'agent_id'        => $agent->id,
                'status'          => data_get($agent->post_generation_status, 'status', 'idle'),
                'updated_at'      => data_get($agent->post_generation_status, 'updated_at'),
                'generated_count' => (int) data_get($agent->post_generation_status, 'generated_count', 0),
            ];
        }

        if (! array_key_exists('generated_count', $status)) {
            $status['generated_count'] = (int) data_get($agent->post_generation_status, 'generated_count', 0);
        }

        $stats = SocialMediaAgentGenerationCache::computePostStats($agent);
        $pendingCount = $stats['pending_posts_count'];
        $mediaPendingCount = $stats['media_pending_posts_count'];
        $scheduledCount = $stats['scheduled_posts_count'];
        $totalCount = $stats['total_posts_count'];
        $status = array_merge($status, $stats);
        $plannedCount = (int) data_get($status, 'total_requested', data_get($status, 'planned_posts_count', 0));

        return response()->json([
            'success'                      => true,
            'status'                       => $status,
            'total_posts_count'            => $totalCount,
            'pending_posts_count'          => $pendingCount,
            'media_pending_posts_count'    => $mediaPendingCount,
            'scheduled_posts_count'        => $scheduledCount,
            'generated_posts_count' => (int) data_get($status, 'generated_count', 0),
            'planned_posts_count'   => $plannedCount,
            'ready_text_template'   => __(':generated of :total posts are ready for review.'),
        ]);
    }

    private function parseDateOrNull(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Exception) {
            return null;
        }
    }

    private function publishViaLate(
        Request $request,
        SocialMediaPost $socialPost,
        SocialMediaPlatform $platform,
        bool $isPostNow
    ): JsonResponse|array {
        $lateAccountId = data_get($platform->credentials, 'late_account_id');
        if (! $lateAccountId) {
            return response()->json([
                'success' => false,
                'message' => __('The selected account is not connected to the publishing service.'),
            ], 422);
        }

        $mediaUrl = $socialPost->video ?: $socialPost->image;
        $mediaType = $socialPost->video ? 'video' : ($socialPost->image ? 'image' : null);
        $platformSlug = strtolower((string) $platform->platform);
        $late = app(LateManager::class);

        if ($platformSlug === 'tiktok' && $mediaType !== 'video') {
            return response()->json([
                'success' => false,
                'message' => __('TikTok requires a video. Please upload a video instead of an image.'),
            ], 422);
        }

        if ($platformSlug === 'snapchat' && ! $mediaUrl) {
            return response()->json([
                'success' => false,
                'message' => __('Snapchat requires an image or video.'),
            ], 422);
        }

        $publishingType = $late->resolvePostTypeFromSocialPost($socialPost);

        $mediaError = PlatformPublishingCapability::mediaValidationError(
            $platformSlug,
            $mediaType,
            ! empty($mediaUrl),
            $publishingType
        );

        if ($mediaError !== null) {
            return response()->json([
                'success' => false,
                'message' => $mediaError,
            ], 422);
        }

        $payload = [
            'content'   => $socialPost->content,
            'platforms' => [
                $late->buildLatePlatformEntry(
                    (string) $lateAccountId,
                    $platformSlug,
                    $publishingType,
                    $platformSlug === 'tiktok'
                ),
            ],
        ];

        if ($socialPost->scheduled_at) {
            $timezone = $this->getUserTimezone($request);
            $payload['scheduledFor'] = Carbon::parse($socialPost->scheduled_at, 'UTC')
                ->setTimezone($timezone)
                ->format('Y-m-d\TH:i:s');
            $payload['timezone'] = $timezone;
        }

        if ($isPostNow) {
            $payload['publishNow'] = true;
        }

        $publishBaseUrl = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');
        $absoluteMediaUrl = $mediaUrl ? PlatformContentValidator::absolutizeMediaUrl($mediaUrl, $publishBaseUrl) : null;

        if ($mediaUrl) {
            $payload['mediaItems'] = [[
                'type' => $mediaType ?? 'image',
                'url'  => $absoluteMediaUrl,
            ]];
        }

        if ($platformSlug === 'tiktok') {
            $payload['duetEnabled'] = false;
            $payload['stitchEnabled'] = false;
            $payload['platformOptions'] = [
                'tiktok' => [
                    'duetEnabled' => false,
                    'stitchEnabled' => false,
                ],
            ];
        }

        $payload = PlatformContentValidator::absolutizePayloadMedia($payload, $publishBaseUrl);

        if ($prePublishError = $this->agentPrePublishValidationResponse($late, $payload, $absoluteMediaUrl, $publishBaseUrl)) {
            return $prePublishError;
        }

        try {
            $response = $late->createPost($payload);
        } catch (\Throwable $exception) {
            Log::error('SocialMediaAgent Late publish failed', [
                'social_post_id' => $socialPost->id,
                'platform_id' => $platform->id,
                'agent_post_id' => $socialPost->social_media_agent_post_id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('Publishing service is temporarily unavailable. Please try again.'),
            ], 422);
        }

        if (! is_array($response)) {
            return response()->json([
                'success' => false,
                'message' => __('Unable to reach the publishing service. Please try again.'),
            ], 503);
        }

        $statusCode = $response['status'] ?? 0;
        $rawBody = $response['body'] ?? [];

        return $late->finishPostNormalized($socialPost, [
            'status_code' => $statusCode,
            'raw'         => $rawBody,
        ], $isPostNow, $platformSlug);
    }

    /**
     * @param  array{
     *     success: bool,
     *     status: string,
     *     message: string,
     *     late_post_id: ?string,
     *     rate_limited: bool,
     *     addon_required: bool,
     *     type: ?string,
     *     code: ?string
     * }  $outcome
     */
    private function syncAgentPostFromLateOutcome(
        SocialMediaAgentPost $agentPost,
        SocialMediaPost $socialPost,
        array $outcome
    ): void {
        match ($outcome['status'] ?? '') {
            StatusEnum::published->value => $agentPost->markAsPublished((string) $socialPost->id),
            StatusEnum::partial->value => $agentPost->markAsPartial(
                (string) ($outcome['message'] ?? __('Post was partially published.')),
                (string) $socialPost->id
            ),
            StatusEnum::scheduled->value => $agentPost->update([
                'status'           => SocialMediaAgentPost::STATUS_SCHEDULED,
                'platform_post_id' => (string) $socialPost->id,
            ]),
            default => $agentPost->markAsFailed((string) ($outcome['message'] ?? __('Post could not be published.'))),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function agentPrePublishValidationResponse(LateManager $late, array $payload, ?string $mediaUrl, ?string $baseUrl = null): ?JsonResponse
    {
        $result = SocialMediaPrePublishValidator::validate($late, $payload, $mediaUrl, $baseUrl);

        if (($result['ok'] ?? false) === true) {
            return null;
        }

        return response()->json([
            'success'           => false,
            'status'            => $result['status'],
            'message'           => $result['message'],
            'validation_errors' => $result['validation_errors'] ?? null,
            'warnings'          => $result['warnings'] ?? null,
        ], $result['http_status']);
    }

    private function getUserTimezone(Request $request): string
    {
        $ip = $request->ip();

        if ($ip === '127.0.0.1' || $ip === '::1') {
            return 'UTC';
        }

        try {
            $response = @file_get_contents("http://ipinfo.io/{$ip}/json");
            if ($response) {
                $data = json_decode($response, true);
                if (! empty($data['timezone'])) {
                    return $data['timezone'];
                }
            }
        } catch (\Throwable) {
            return config('app.timezone', 'UTC');
        }

        return config('app.timezone', 'UTC');
    }

    private function toAbsoluteMediaUrl(Request $request, string $mediaUrl): string
    {
        if (Str::startsWith($mediaUrl, ['http://', 'https://'])) {
            return $mediaUrl;
        }

        $baseUrl = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        return $baseUrl . '/' . ltrim($mediaUrl, '/');
    }

    /**
     * Generate initial posts for a newly created agent
     */
    protected function generateInitialPosts(SocialMediaAgent $agent, int $count = 7): int
    {
        $postService = new PostGenerationService;
        $generated = 0;
        $usesSharedContent = count($agent->platform_ids ?? []) > 1;
        $agentPlatformSlugs = PlatformMediaSpec::platformSlugsForAgent($agent);

        for ($i = 0; $i < $count; $i++) {
            $generateOptions = [
                'publishing_type'         => $agent->publishing_type ?? 'post',
                'user'                    => $agent->user,
                'platform_slugs'          => $agentPlatformSlugs,
                'shared_across_platforms' => $usesSharedContent,
            ];

            if (! $usesSharedContent) {
                $platformId = $agent->platform_ids[0] ?? null;
                $platform = $platformId
                    ? SocialMediaPlatform::query()->find($platformId)
                    : null;
                $generateOptions['platform'] = $platform?->platform;
            }

            $post = $postService->generatePost($agent, $generateOptions);

            if (! $post['success']) {
                continue;
            }

            $scheduledAt = $this->calculateNextScheduleTime($agent, $i);

            if ($usesSharedContent) {
                $createdPosts = SocialMediaAgentSharedPostFactory::createPostsFromGeneration(
                    $agent,
                    $post,
                    array_map('intval', $agent->platform_ids ?? []),
                    Carbon::parse($scheduledAt)
                );
                $generated += count($createdPosts);
            } else {
                $platformId = (int) ($agent->platform_ids[0] ?? 0);
                [$mediaUrls, $imageRequestId, $imageStatus, $imageModel] = SocialMediaAgentSharedPostFactory::prepareImageData($post);
                [$videoUrls, $videoRequestId, $videoStatus, $videoMetadata] = SocialMediaAgentSharedPostFactory::prepareVideoData($post);

                $agentPost = SocialMediaAgentPost::create([
                    'agent_id'         => $agent->id,
                    'platform_id'      => $platformId,
                    'content'          => $post['full_text'],
                    'post_type'        => $post['post_type'] ?? 'text',
                    'media_urls'       => $mediaUrls,
                    'image_request_id' => $imageRequestId,
                    'image_status'     => $imageStatus,
                    'image_model'      => $imageModel,
                    'hashtags'         => $post['hashtags'] ?? [],
                    'ai_metadata'      => array_merge($post['metadata'] ?? [], $videoMetadata),
                    'video_urls'       => $videoUrls,
                    'video_request_id' => $videoRequestId,
                    'video_status'     => $videoStatus,
                    'error_message'    => $post['error_message'] ?? data_get($post, 'metadata.media_error'),
                    'status'           => SocialMediaAgentPost::STATUS_DRAFT,
                    'scheduled_at'     => $scheduledAt,
                ]);

                SocialMediaAgentPollJobDispatcher::dispatchPollsForPost($agentPost);
                $generated++;
            }

            usleep(500000);
        }

        return $generated;
    }

    protected function syncSocialMediaPost(SocialMediaAgentPost $post): ?SocialMediaPost
    {
        $post->loadMissing(['agent', 'platform']);

        if (! $post->scheduled_at || ! $post->platform_id) {
            return null;
        }

        if (! $post->agent || ! $post->platform) {
            return null;
        }

        $payload = [
            'agent_id'                   => $post->agent_id,
            'user_id'                    => $post->agent->user_id,
            'social_media_platform_id'   => $post->platform_id,
            'social_media_platform'      => $post->platform->platform ?? null,
            'content'                    => $post->content,
            'image'                      => $post->media_urls[0] ?? null,
            'video'                      => $post->video_urls[0] ?? null,
            'post_type'                  => $post->publishing_type ?? PostTypeEnum::Post,
            'status'                     => StatusEnum::scheduled,
            'scheduled_at'               => $post->scheduled_at,
            'hashtags'                   => $post->hashtags,
            'social_media_agent_post_id' => $post->id,
        ];

        $socialMediaPost = null;

        if ($post->platform_post_id) {
            $socialMediaPost = SocialMediaPost::find($post->platform_post_id);
        }

        if ($socialMediaPost) {
            $socialMediaPost->update($payload);
        } else {
            $socialMediaPost = SocialMediaPost::create($payload);
        }

        if ($socialMediaPost && (string) $socialMediaPost->id !== $post->platform_post_id) {
            $post->platform_post_id = (string) $socialMediaPost->id;
            if (method_exists($post, 'saveQuietly')) {
                $post->saveQuietly();
            } else {
                $post->save();
            }
        }

        return $socialMediaPost;
    }

    protected function publishSocialMediaPostNow(SocialMediaPost $socialPost, SocialMediaAgentPost $agentPost): void
    {
        $socialPost->loadMissing('platform');

        $driver = app(PublisherDriver::class)
            ->setPost($socialPost)
            ->getDriver();

        if (! ($driver instanceof BasePublisherService)) {
            return;
        }

        try {
            $driver->publish();
        } catch (Exception $exception) {
            Log::error('Failed to publish agent post immediately', [
                'agent_post_id' => $agentPost->id,
                'social_post_id' => $socialPost->id,
                'error' => $exception->getMessage(),
            ]);
        }

        $socialPost->refresh();

        if ($socialPost->status === StatusEnum::published) {
            $agentPost->markAsPublished($socialPost->post_id);
        } elseif ($socialPost->status === StatusEnum::failed) {
            $agentPost->markAsFailed(__('Failed to publish post.'));
        }
    }

    /**
     * Calculate next schedule time based on agent settings
     */
    protected function calculateNextScheduleTime(SocialMediaAgent $agent, int $offset = 0): DateTime
    {
        $now = now();
        $scheduleDays = $agent->schedule_days ?? ['Monday'];
        $scheduleTimes = $agent->schedule_times ?? [['start' => '10:00', 'end' => '12:00']];

        // Simple algorithm: spread posts across configured days and times
        $dayIndex = $offset % count($scheduleDays);
        $timeIndex = intdiv($offset, count($scheduleDays)) % count($scheduleTimes);

        $targetDay = $scheduleDays[$dayIndex];
        $targetTime = $scheduleTimes[$timeIndex]['start'];

        // Find next occurrence of target day
        $date = $now->copy();
        while ($date->format('l') !== $targetDay) {
            $date->addDay();
        }

        // Set time
        [$hour, $minute] = explode(':', $targetTime);
        $date->setTime((int) $hour, (int) $minute);

        // If in the past, move to next week
        if ($date->isPast()) {
            $date->addWeek();
        }

        return $date->toDateTime();
    }

    /**
     * Webhook endpoint for Fal.ai image generation results
     */
    public function falWebhook(Request $request): JsonResponse
    {
        try {
            Log::info('Fal.ai webhook received', $request->all());

            $requestId = $request->input('request_id');
            $status = $request->input('status');

            if (! $requestId) {
                return response()->json(['error' => 'Missing request_id'], 400);
            }

            // Find post with this request_id
            $post = SocialMediaAgentPost::where('image_request_id', $requestId)->first();

            if (! $post) {
                Log::warning("Post not found for request_id: {$requestId}");

                return response()->json(['error' => 'Post not found'], 404);
            }

            if ($status === 'COMPLETED') {
                $imageUrl = $request->input('images.0.url');

                if ($imageUrl) {
                    $imageService = app(ImageGenerationService::class);
                    $post->loadMissing('agent');
                    $storedPath = $imageService->storeImageFromUrl(
                        $imageUrl,
                        (int) ($post->agent?->user_id ?? 0) ?: null
                    );

                    if (! $storedPath) {
                        return response()->json(['error' => 'Failed to store image'], 500);
                    }

                    $updates = \App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory::buildImagePollUpdates(
                        $post,
                        'completed',
                        [$storedPath]
                    );
                    \App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);

                    SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

                    Log::info("Image generated successfully for post {$post->id}");
                }
            } elseif ($status === 'FAILED') {
                $updates = \App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory::buildImagePollUpdates($post, 'failed');
                $updates['error_message'] = $request->input('errorMsg') ?? __('Image generation failed.');
                \App\Extensions\SocialMediaAgent\System\Support\SocialMediaAgentSharedPostFactory::applyPostAndSiblingUpdates($post, $updates);
                SocialMediaAgentCreditService::refundPostImageCredits($post->fresh(['agent.user']));
                SocialMediaAgentPollJobDispatcher::clearImagePollInProgress($post);

                Log::error("Image generation failed for post {$post->id}");
            }

            return response()->json(['success' => true]);
        } catch (Exception $e) {
            Log::error('Fal.ai webhook error: ' . $e->getMessage());

            return response()->json(['error' => 'Internal error'], 500);
        }
    }

    public function getVideoStatus(Request $request, PendingSocialMediaAgentMediaPollService $pollService): JsonResponse
    {
        $validated = $request->validate([
            'request_id' => 'required|string',
        ]);

        $requestId = $validated['request_id'];

        $post = SocialMediaAgentPost::query()
            ->where('video_request_id', $requestId)
            ->forUser(Auth::id())
            ->first();

        if (! $post) {
            return response()->json([
                'success' => false,
                'status'  => 'not_found',
                'message' => __('Video request not found.'),
            ], 404);
        }

        $pollService->recoverStuckVideoPost($post);
        $pollService->pollVideoPost($post, forceProviderCheck: false);
        $post->refresh();

        $success = $post->video_status !== 'failed';

        return response()->json([
            'success' => $success,
            'status'  => $post->video_status,
            'message' => $post->error_message,
            'post'    => $post->fresh(['platform', 'agent']),
        ]);
    }

    public function getImageStatus(Request $request, PendingSocialMediaAgentMediaPollService $pollService): JsonResponse
    {
        $validated = $request->validate([
            'request_id' => 'required|string',
        ]);

        $requestId = $validated['request_id'];

        $post = SocialMediaAgentPost::query()
            ->where('image_request_id', $requestId)
            ->forUser(Auth::id())
            ->first();

        if (! $post) {
            return response()->json([
                'success' => false,
                'status'  => 'not_found',
                'message' => __('Image request not found.'),
            ], 404);
        }

        $pollService->recoverStuckImagePost($post);
        $pollService->pollImagePost($post, forceProviderCheck: false);
        $post->refresh();

        $success = $post->image_status !== 'failed';

        return response()->json([
            'success' => $success,
            'status'  => $post->image_status,
            'message' => $post->error_message,
            'post'    => $post->fresh(['platform', 'agent']),
        ]);
    }

    private function estimatePlannedGenerationCount(SocialMediaAgent $agent): int
    {
        $targetPerPlatform = $this->estimateTargetPostsPerPlatform($agent);
        $needs = $this->estimatePostsNeededByPlatform($agent, $targetPerPlatform);

        return array_sum($needs);
    }

    private function estimateTargetPostsPerPlatform(SocialMediaAgent $agent): int
    {
        $dailyPostCount = max(1, (int) $agent->daily_post_count);
        $scheduleDays = $agent->schedule_days ?? [];
        $daysSelected = max(1, count($scheduleDays));
        $planType = strtolower((string) data_get($agent->settings, 'plan_type', 'weekly'));

        $multiplier = $planType === 'monthly' ? 4 : 1;

        return $dailyPostCount * $daysSelected * $multiplier;
    }

    private function estimatePostsNeededByPlatform(SocialMediaAgent $agent, int $targetPerPlatform): array
    {
        $needs = [];

        foreach ((array) ($agent->platform_ids ?? []) as $platformId) {
            $existing = $this->countExistingFuturePosts($agent, (int) $platformId);
            $needed = max(0, $targetPerPlatform - $existing);

            if ($needed > 0) {
                $needs[$platformId] = $needed;
            }
        }

        return $needs;
    }

    private function countExistingFuturePosts(SocialMediaAgent $agent, int $platformId): int
    {
        return $agent->posts()
            ->where('platform_id', $platformId)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT)
            ->count();
    }

    private function ensureAgentCreationAllowed(): ?JsonResponse
    {
        $limit = $this->getSocialMediaAgentLimitValue('agents');

        if ($limit === 0) {
            return $this->socialMediaAgentLimitErrorResponse(__('Your current plan does not allow creating AI Social Media Agents.'));
        }

        if ($limit > 0) {
            $agentCount = SocialMediaAgent::query()
                ->where('user_id', Auth::id())
                ->count();

            if ($agentCount >= $limit) {
                return $this->socialMediaAgentLimitErrorResponse(__('You have reached the maximum number of agents included in your plan.'));
            }
        }

        return null;
    }

    private function ensureMonthlyPostCreationAllowed(): ?JsonResponse
    {
        $limit = $this->getSocialMediaAgentLimitValue('monthly_posts');

        if ($limit === 0) {
            return $this->socialMediaAgentLimitErrorResponse(__('Your current plan does not allow creating posts with the AI Social Media Agent.'));
        }

        if ($limit > 0) {
            $now = Carbon::now();
            $postsThisMonth = SocialMediaAgentPost::query()
                ->forUser(Auth::id())
                ->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
                ->count();

            if ($postsThisMonth >= $limit) {
                return $this->socialMediaAgentLimitErrorResponse(__('You have reached your monthly Social Media Agent post limit.'));
            }
        }

        return null;
    }

    private function getSocialMediaAgentLimitValue(string $key): int
    {
        $plan = Auth::user()?->relationPlan;
        $limits = (array) ($plan?->social_media_agent_limits ?? []);
        $value = $limits[$key] ?? -1;

        return is_numeric($value) ? (int) $value : -1;
    }

    private function socialMediaAgentLimitErrorResponse(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 422);
    }
}
