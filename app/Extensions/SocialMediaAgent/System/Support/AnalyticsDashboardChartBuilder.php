<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use Carbon\Carbon;
use Illuminate\Support\Str;

class AnalyticsDashboardChartBuilder
{
    /**
     * @param  array<string, mixed>  $dailyMetrics
     * @param  array<string, mixed>  $followerStats
     * @param  array<string, mixed>  $bestTime
     * @param  array<string, mixed>  $postingFrequency
     * @param  array<string, mixed>  $contentDecay
     * @param  array<int, array<string, mixed>>  $topPosts
     * @return array<string, mixed>
     */
    public function build(
        array $dailyMetrics,
        array $followerStats,
        array $bestTime,
        array $postingFrequency,
        array $contentDecay,
        array $topPosts = []
    ): array {
        $platformBreakdown = is_array($dailyMetrics['platformBreakdown'] ?? null)
            ? $dailyMetrics['platformBreakdown']
            : [];
        $dailyData = is_array($dailyMetrics['dailyData'] ?? null)
            ? $dailyMetrics['dailyData']
            : [];

        $totals = $this->sumPlatformBreakdown($platformBreakdown);
        $engagementTotal = $totals['likes'] + $totals['comments'] + $totals['shares'] + $totals['saves'];
        $engagementRate = $totals['impressions'] > 0
            ? round(($engagementTotal / $totals['impressions']) * 100, 2)
            : 0.0;

        return [
            'overview' => [
                'engagement_rate' => $engagementRate,
                'total_reach'     => $totals['reach'],
                'total_impressions'=> $totals['impressions'],
                'total_likes'     => $totals['likes'],
                'total_comments'  => $totals['comments'],
                'total_shares'    => $totals['shares'],
                'total_views'     => $totals['views'],
                'total_clicks'    => $totals['clicks'],
                'posts_count'     => $totals['post_count'],
                'total_followers' => $this->sumFollowers($followerStats),
            ],
            'posts_per_platform'    => $this->buildPostsPerPlatformChart($platformBreakdown),
            'likes_per_platform'    => $this->buildMetricPerPlatformChart($platformBreakdown, 'likes'),
            'platform_breakdown'    => $this->buildPlatformBreakdownRows($platformBreakdown),
            'posts_over_time'       => $this->buildPostsOverTimeChart($dailyData),
            'engagement_over_time'  => $this->buildEngagementOverTimeChart($dailyData),
            'follower_evolution'    => $this->buildFollowerEvolutionChart($followerStats),
            'best_time'             => $this->buildBestTimeHeatmap($bestTime),
            'posting_frequency'     => $this->buildPostingFrequencyChart($postingFrequency),
            'content_decay'         => $this->buildContentDecayChart($contentDecay),
            'best_post'             => $topPosts[0] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int|float>
     */
    private function sumPlatformBreakdown(array $rows): array
    {
        $totals = [
            'post_count'  => 0,
            'impressions' => 0,
            'reach'       => 0,
            'likes'       => 0,
            'comments'    => 0,
            'shares'      => 0,
            'saves'       => 0,
            'clicks'      => 0,
            'views'       => 0,
        ];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach ($totals as $key => $value) {
                $totals[$key] += (int) ($row[$key] ?? 0);
            }
        }

        return $totals;
    }

    /**
     * @param  array<string, mixed>  $followerStats
     */
    private function sumFollowers(array $followerStats): int
    {
        $accounts = is_array($followerStats['accounts'] ?? null) ? $followerStats['accounts'] : [];
        $total = 0;

        foreach ($accounts as $account) {
            if (! is_array($account)) {
                continue;
            }

            $total += (int) (
                $account['followerCount']
                ?? $account['followers']
                ?? data_get($account, 'accountStats.followerCount')
                ?? 0
            );
        }

        return $total;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function buildPostsPerPlatformChart(array $rows): array
    {
        $sorted = collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->sortByDesc(fn ($row) => (int) ($row['postCount'] ?? $row['post_count'] ?? 0))
            ->take(10)
            ->values();

        return [
            'labels' => $sorted->map(fn ($row) => $this->platformLabel((string) ($row['platform'] ?? '')))->all(),
            'values' => $sorted->map(fn ($row) => (int) ($row['postCount'] ?? $row['post_count'] ?? 0))->all(),
            'slugs'  => $sorted->map(fn ($row) => $this->normalizePlatform((string) ($row['platform'] ?? '')))->all(),
            'total'  => $sorted->sum(fn ($row) => (int) ($row['postCount'] ?? $row['post_count'] ?? 0)),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function buildMetricPerPlatformChart(array $rows, string $metric): array
    {
        $sorted = collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->sortByDesc(fn ($row) => (int) ($row[$metric] ?? 0))
            ->take(10)
            ->values();

        return [
            'labels' => $sorted->map(fn ($row) => $this->platformLabel((string) ($row['platform'] ?? '')))->all(),
            'values' => $sorted->map(fn ($row) => (int) ($row[$metric] ?? 0))->all(),
            'slugs'  => $sorted->map(fn ($row) => $this->normalizePlatform((string) ($row['platform'] ?? '')))->all(),
            'total'  => $sorted->sum(fn ($row) => (int) ($row[$metric] ?? 0)),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function buildPlatformBreakdownRows(array $rows): array
    {
        return collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row): array {
                $platform = $this->normalizePlatform((string) ($row['platform'] ?? ''));
                $likes = (int) ($row['likes'] ?? 0);
                $comments = (int) ($row['comments'] ?? 0);
                $shares = (int) ($row['shares'] ?? 0);
                $saves = (int) ($row['saves'] ?? 0);
                $impressions = (int) ($row['impressions'] ?? 0);
                $engagement = $likes + $comments + $shares + $saves;

                return [
                    'platform'      => $platform,
                    'platform_label'=> $this->platformLabel($platform),
                    'post_count'    => (int) ($row['postCount'] ?? $row['post_count'] ?? 0),
                    'followers'     => (int) ($row['followers'] ?? 0),
                    'likes'         => $likes,
                    'comments'      => $comments,
                    'shares'        => $shares,
                    'saves'         => $saves,
                    'clicks'        => (int) ($row['clicks'] ?? 0),
                    'views'         => (int) ($row['views'] ?? 0),
                    'impressions'   => $impressions,
                    'reach'         => (int) ($row['reach'] ?? 0),
                    'engagement_rate' => $impressions > 0 ? round(($engagement / $impressions) * 100, 2) : 0.0,
                ];
            })
            ->sortByDesc('impressions')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $dailyData
     * @return array<string, mixed>
     */
    private function buildPostsOverTimeChart(array $dailyData): array
    {
        $weeks = $this->groupDailyByWeek($dailyData, 'postCount');

        return [
            'labels' => array_keys($weeks),
            'values' => array_values($weeks),
            'total'  => array_sum($weeks),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $dailyData
     * @return array<string, mixed>
     */
    private function buildEngagementOverTimeChart(array $dailyData): array
    {
        $likes = $this->groupDailyByWeek($dailyData, 'likes', 'metrics');
        $comments = $this->groupDailyByWeek($dailyData, 'comments', 'metrics');
        $shares = $this->groupDailyByWeek($dailyData, 'shares', 'metrics');
        $views = $this->groupDailyByWeek($dailyData, 'views', 'metrics');
        $impressions = $this->groupDailyByWeek($dailyData, 'impressions', 'metrics');

        $labels = array_keys($likes ?: $comments ?: $shares ?: $views ?: $impressions ?: []);

        return [
            'labels' => $labels,
            'series' => [
                ['name' => __('Likes'), 'data' => $this->alignSeries($labels, $likes)],
                ['name' => __('Comments'), 'data' => $this->alignSeries($labels, $comments)],
                ['name' => __('Shares'), 'data' => $this->alignSeries($labels, $shares)],
                ['name' => __('Views'), 'data' => $this->alignSeries($labels, $views)],
                ['name' => __('Impressions'), 'data' => $this->alignSeries($labels, $impressions)],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $followerStats
     * @return array<string, mixed>
     */
    private function buildFollowerEvolutionChart(array $followerStats): array
    {
        $stats = is_array($followerStats['stats'] ?? null) ? $followerStats['stats'] : [];
        $accounts = is_array($followerStats['accounts'] ?? null) ? $followerStats['accounts'] : [];
        $accountMeta = $this->indexFollowerAccounts($accounts);
        $labelSet = [];
        $rawSeries = [];

        foreach ($stats as $accountId => $points) {
            if (! is_array($points)) {
                continue;
            }

            $accountKey = (string) $accountId;
            $data = [];

            foreach ($points as $point) {
                if (! is_array($point)) {
                    continue;
                }

                $date = (string) ($point['date'] ?? $point['snapshotDate'] ?? '');
                if ($date === '') {
                    continue;
                }

                $count = $point['followers'] ?? $point['followerCount'] ?? null;
                if ($count === null) {
                    continue;
                }

                $labelSet[$date] = true;
                $data[$date] = (int) $count;
            }

            if ($data !== []) {
                $rawSeries[$accountKey] = $data;
            }
        }

        if ($rawSeries === []) {
            return [
                'total'     => 0,
                'growth'    => null,
                'points'    => [],
                'platforms' => [],
                'y_min'     => 0,
                'interval'  => 'daily',
            ];
        }

        $labelList = array_keys($labelSet);
        sort($labelList);

        $spanDays = Carbon::parse($labelList[0])->diffInDays(Carbon::parse($labelList[array_key_last($labelList)]));
        $interval = (count($labelList) > 14 || $spanDays > 21) ? 'weekly' : 'daily';

        if ($interval === 'weekly') {
            [$labelList, $rawSeries] = $this->downsampleFollowerSeriesWeekly($labelList, $rawSeries);
        }

        $filledByAccount = [];
        foreach ($rawSeries as $accountKey => $data) {
            $values = array_map(
                fn (string $label) => array_key_exists($label, $data) ? (int) $data[$label] : null,
                $labelList
            );
            $filledByAccount[$accountKey] = $this->forwardFillSeries($values);
        }

        $totals = [];
        foreach ($labelList as $index => $date) {
            $sum = 0;
            foreach ($filledByAccount as $values) {
                $sum += (int) ($values[$index] ?? 0);
            }
            $totals[] = $sum;
        }

        $points = [];
        foreach ($labelList as $index => $date) {
            $points[] = [
                'x' => $date,
                'y' => (int) $totals[$index],
            ];
        }

        $startValue = collect($totals)->first(fn (int $value) => $value > 0) ?? 0;
        $endValue = (int) (collect($totals)->last() ?? 0);
        $change = $endValue - $startValue;
        $percent = $startValue > 0
            ? round(($change / $startValue) * 100, 1)
            : ($endValue > 0 ? 100.0 : 0.0);

        $positiveValues = array_values(array_filter($totals, fn (int $value) => $value > 0));
        $yMin = $positiveValues !== []
            ? (int) max(0, floor(min($positiveValues) * 0.9))
            : 0;

        $platforms = collect($accountMeta)
            ->groupBy('platform')
            ->map(function ($group, string $platform): array {
                return [
                    'platform'  => $platform,
                    'label'     => $this->platformLabel($platform),
                    'followers' => (int) $group->sum('followers'),
                ];
            })
            ->sortByDesc('followers')
            ->values()
            ->all();

        return [
            'total'     => $endValue > 0 ? $endValue : $this->sumFollowers($followerStats),
            'growth'    => [
                'change'    => $change,
                'percent'   => $percent,
                'positive'  => $change >= 0,
            ],
            'points'    => $points,
            'platforms' => $platforms,
            'y_min'     => $yMin,
            'interval'  => $interval,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $accounts
     * @return array<string, array{name: string, platform: string, followers: int}>
     */
    private function indexFollowerAccounts(array $accounts): array
    {
        $indexed = [];

        foreach ($accounts as $account) {
            if (! is_array($account)) {
                continue;
            }

            $id = (string) ($account['_id'] ?? $account['id'] ?? $account['accountId'] ?? '');
            if ($id === '') {
                continue;
            }

            $platform = $this->normalizePlatform((string) ($account['platform'] ?? ''));
            $username = trim((string) (
                $account['username']
                ?? $account['displayName']
                ?? $account['display_name']
                ?? $account['name']
                ?? ''
            ));

            $indexed[$id] = [
                'name'      => $username !== ''
                    ? $this->platformLabel($platform) . ' · @' . ltrim($username, '@')
                    : $this->platformLabel($platform),
                'platform'  => $platform,
                'followers' => (int) ($account['followerCount'] ?? $account['followers'] ?? 0),
            ];
        }

        return $indexed;
    }

    /**
     * @param  array<int, string>  $dates
     * @param  array<string, array<string, int>>  $seriesByAccount
     * @return array{0: array<int, string>, 1: array<string, array<string, int>>}
     */
    private function downsampleFollowerSeriesWeekly(array $dates, array $seriesByAccount): array
    {
        $weekLabels = [];

        foreach ($dates as $date) {
            $weekKey = Carbon::parse($date)->startOfWeek()->toDateString();
            $weekLabels[$weekKey] = $weekKey;
        }

        $weekLabels = array_values($weekLabels);
        sort($weekLabels);

        $downsampled = [];

        foreach ($seriesByAccount as $accountId => $data) {
            $weekly = [];

            foreach ($weekLabels as $weekStart) {
                $weekStartDate = Carbon::parse($weekStart)->startOfDay();
                $weekEndDate = Carbon::parse($weekStart)->endOfWeek()->endOfDay();
                $last = null;

                foreach ($data as $date => $count) {
                    $pointDate = Carbon::parse($date);

                    if ($pointDate->between($weekStartDate, $weekEndDate)) {
                        $last = (int) $count;
                    }
                }

                if ($last !== null) {
                    $weekly[$weekStart] = $last;
                }
            }

            if ($weekly !== []) {
                $downsampled[$accountId] = $weekly;
            }
        }

        return [$weekLabels, $downsampled];
    }

    /**
     * @param  array<int, int|null>  $values
     * @return array<int, int|null>
     */
    private function forwardFillSeries(array $values): array
    {
        $filled = [];
        $last = null;

        foreach ($values as $value) {
            if ($value === null) {
                $filled[] = $last;
                continue;
            }

            $last = $value;
            $filled[] = $value;
        }

        return $filled;
    }

    /**
     * @param  array<string, mixed>  $bestTime
     * @return array<string, mixed>
     */
    private function buildBestTimeHeatmap(array $bestTime): array
    {
        $slots = is_array($bestTime['slots'] ?? null) ? $bestTime['slots'] : [];
        $days = [__('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat'), __('Sun')];
        $hours = range(0, 23);
        $matrix = [];

        foreach ($days as $dayIndex => $dayLabel) {
            $matrix[$dayLabel] = array_fill(0, 24, 0);
        }

        $max = 0;
        $highlights = [];

        foreach ($slots as $slot) {
            if (! is_array($slot)) {
                continue;
            }

            $day = (int) ($slot['day_of_week'] ?? $slot['dayOfWeek'] ?? -1);
            $hour = (int) ($slot['hour'] ?? -1);
            $engagement = (float) ($slot['avg_engagement'] ?? $slot['avgEngagement'] ?? 0);

            if ($day < 0 || $day > 6 || $hour < 0 || $hour > 23) {
                continue;
            }

            $dayLabel = $days[$day];
            $matrix[$dayLabel][$hour] = $engagement;
            $max = max($max, $engagement);
            $highlights[] = [
                'day'        => $dayLabel,
                'hour'       => $hour,
                'engagement' => $engagement,
            ];
        }

        usort($highlights, fn (array $a, array $b) => $b['engagement'] <=> $a['engagement']);

        return [
            'days'       => $days,
            'hours'      => $hours,
            'matrix'     => $matrix,
            'max'        => $max,
            'highlights' => array_slice($highlights, 0, 3),
        ];
    }

    /**
     * @param  array<string, mixed>  $postingFrequency
     * @return array<string, mixed>
     */
    private function buildPostingFrequencyChart(array $postingFrequency): array
    {
        $rows = is_array($postingFrequency['frequency'] ?? null) ? $postingFrequency['frequency'] : [];
        $grouped = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $platform = $this->normalizePlatform((string) ($row['platform'] ?? 'unknown'));
            $grouped[$platform][] = [
                'x' => (int) ($row['posts_per_week'] ?? $row['postsPerWeek'] ?? 0),
                'y' => round((float) ($row['avg_engagement_rate'] ?? $row['avgEngagementRate'] ?? 0), 2),
            ];
        }

        $series = [];
        foreach ($grouped as $platform => $points) {
            $series[] = [
                'name' => $this->platformLabel($platform),
                'data' => collect($points)->sortBy('x')->values()->all(),
            ];
        }

        return ['series' => $series];
    }

    /**
     * @param  array<string, mixed>  $contentDecay
     * @return array<string, mixed>
     */
    private function buildContentDecayChart(array $contentDecay): array
    {
        $buckets = is_array($contentDecay['buckets'] ?? null)
            ? $contentDecay['buckets']
            : (is_array($contentDecay['decay'] ?? null) ? $contentDecay['decay'] : []);

        $labels = [];
        $values = [];

        foreach ($buckets as $bucket) {
            if (! is_array($bucket)) {
                continue;
            }

            $labels[] = (string) ($bucket['label'] ?? $bucket['window'] ?? '');
            $values[] = round((float) ($bucket['pct'] ?? $bucket['percentage'] ?? $bucket['cumulativePct'] ?? 0), 1);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $dailyData
     */
    private function groupDailyByWeek(array $dailyData, string $metric, ?string $nestedKey = null): array
    {
        $weeks = [];

        foreach ($dailyData as $day) {
            if (! is_array($day)) {
                continue;
            }

            $date = (string) ($day['date'] ?? '');
            if ($date === '') {
                continue;
            }

            $source = $nestedKey && is_array($day[$nestedKey] ?? null) ? $day[$nestedKey] : $day;
            $value = (int) ($source[$metric] ?? 0);
            $weekKey = Carbon::parse($date)->startOfWeek()->format('M j');

            $weeks[$weekKey] = ($weeks[$weekKey] ?? 0) + $value;
        }

        ksort($weeks);

        return $weeks;
    }

    /**
     * @param  array<int, string>  $labels
     * @param  array<string, int>  $series
     * @return array<int, int>
     */
    private function alignSeries(array $labels, array $series): array
    {
        return array_map(fn (string $label) => (int) ($series[$label] ?? 0), $labels);
    }

    private function normalizePlatform(string $platform): string
    {
        $platform = strtolower(trim($platform));

        return match ($platform) {
            'twitter' => 'x',
            default   => $platform,
        };
    }

    private function platformLabel(string $platform): string
    {
        $slug = $this->normalizePlatform($platform);

        return PlatformEnum::tryFrom($slug)?->label()
            ?? Str::headline(str_replace(['_', '-'], ' ', $slug));
    }
}
