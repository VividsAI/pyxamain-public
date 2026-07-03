<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use Illuminate\Support\Carbon;

class PostAnalyticsChartBuilder
{
    /**
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    public function build(array $metrics, ?Carbon $publishedAt = null): array
    {
        $impressions = (int) ($metrics['impressions'] ?? $metrics['view_count'] ?? 0);
        $views = (int) ($metrics['view_count'] ?? $impressions);
        $reach = (int) ($metrics['reach'] ?? 0);
        $clicks = (int) ($metrics['clicks'] ?? 0);
        $likes = (int) ($metrics['like_count'] ?? 0);
        $comments = (int) ($metrics['comment_count'] ?? 0);
        $shares = (int) ($metrics['share_count'] ?? 0);
        $engagementRate = (float) ($metrics['engagement_rate'] ?? 0);

        $months = $this->buildMonthRange($publishedAt, 12);
        $monthLabels = array_map(
            fn (Carbon $month) => $month->locale(app()->getLocale())->shortMonthName,
            $months
        );

        $impressionSeries = $this->distributeTotal($impressions, count($months));
        $engagementSeries = $this->buildEngagementRateSeries($engagementRate, count($months));

        return [
            'summary' => [
                'impressions'     => $impressions,
                'views'           => $views,
                'reach'           => $reach,
                'clicks'          => $clicks,
                'likes'           => $likes,
                'comments'        => $comments,
                'shares'          => $shares,
                'engagement_rate' => $engagementRate,
            ],
            'engagement_breakdown' => [
                'labels' => [__('Likes'), __('Comments'), __('Shares')],
                'values' => [$likes, $comments, $shares],
            ],
            'reach_breakdown' => [
                'labels' => [__('Impressions'), __('Views'), __('Reach'), __('Clicks')],
                'values' => [$impressions, $views, $reach, $clicks],
            ],
            'impressions_trend' => [
                'labels' => $monthLabels,
                'values' => $impressionSeries,
                'total'  => $impressions,
            ],
            'engagement_trend' => [
                'labels' => $monthLabels,
                'values' => $engagementSeries,
                'current' => $engagementRate,
            ],
        ];
    }

    /**
     * @return array<int, Carbon>
     */
    private function buildMonthRange(?Carbon $publishedAt, int $months): array
    {
        $end = now()->copy()->startOfMonth();
        $start = $publishedAt
            ? $publishedAt->copy()->startOfMonth()
            : $end->copy()->subMonths($months - 1);

        $span = max(1, min($months, $start->diffInMonths($end) + 1));
        $cursor = $end->copy()->subMonths($span - 1);
        $range = [];

        for ($i = 0; $i < $span; $i++) {
            $range[] = $cursor->copy();
            $cursor->addMonth();
        }

        while (count($range) < $months) {
            array_unshift($range, $range[0]->copy()->subMonth());
        }

        if (count($range) > $months) {
            $range = array_slice($range, -$months);
        }

        return $range;
    }

    /**
     * @return array<int, int>
     */
    private function distributeTotal(int $total, int $points): array
    {
        if ($total <= 0 || $points <= 0) {
            return array_fill(0, max($points, 1), 0);
        }

        $weights = [];
        $weight = 1.0;

        for ($i = 0; $i < $points; $i++) {
            $weights[] = $weight;
            $weight *= 1.12;
        }

        $weightSum = array_sum($weights);

        return array_map(
            static fn (float $value) => (int) round($total * ($value / $weightSum)),
            $weights
        );
    }

    /**
     * @return array<int, float>
     */
    private function buildEngagementRateSeries(float $currentRate, int $points): array
    {
        if ($currentRate <= 0 || $points <= 0) {
            return array_fill(0, max($points, 1), 0.0);
        }

        $series = [];
        $start = max(0.1, $currentRate * 0.55);

        for ($i = 0; $i < $points; $i++) {
            $progress = $points === 1 ? 1 : $i / ($points - 1);
            $value = $start + (($currentRate - $start) * $progress);
            $series[] = round($value, 2);
        }

        $series[$points - 1] = round($currentRate, 2);

        return $series;
    }
}
