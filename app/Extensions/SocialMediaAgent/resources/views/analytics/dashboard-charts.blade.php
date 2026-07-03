@php
    $formatNumber = static function ($value): string {
        $value = (float) $value;

        if ($value >= 1_000_000) {
            return rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.') . 'M';
        }

        if ($value >= 1_000) {
            return rtrim(rtrim(number_format($value / 1_000, 1), '0'), '.') . 'K';
        }

        return number_format($value);
    };

    $postsPerPlatform = $charts['posts_per_platform'] ?? [];
    $likesPerPlatform = $charts['likes_per_platform'] ?? [];
    $postsOverTime = $charts['posts_over_time'] ?? [];
    $engagementOverTime = $charts['engagement_over_time'] ?? [];
    $followerEvolution = $charts['follower_evolution'] ?? [];
    $bestTime = $charts['best_time'] ?? [];
    $postingFrequency = $charts['posting_frequency'] ?? [];
    $contentDecay = $charts['content_decay'] ?? [];

    $platformChipColors = [
        'facebook'  => '#1877F2',
        'instagram' => '#E4405F',
        'x'         => '#111827',
        'linkedin'  => '#0A66C2',
        'tiktok'    => '#000000',
        'youtube'   => '#FF0000',
        'pinterest' => '#BD081C',
        'threads'   => '#000000',
        'reddit'    => '#FF4500',
        'bluesky'   => '#0085FF',
    ];

    $chartCardClass = 'sma-chart-card overflow-hidden opacity-0 translate-y-4 transition hover:border-heading-foreground/15 hover:shadow-md hover:shadow-black/5';
    $chartBodyClass = 'px-6 pb-6';
    $chartHeadClass = 'border-0 px-6 pb-0 pt-6';
@endphp

@push('css')
<style>
    @keyframes sma-chart-card-in {
        from { opacity: 0; transform: translateY(16px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .sma-chart-card.sma-chart-visible {
        animation: sma-chart-card-in 0.55s cubic-bezier(0.22, 1, 0.36, 1) forwards;
    }

    .sma-chart-card:nth-child(1) { animation-delay: 0ms; }
    .sma-chart-card:nth-child(2) { animation-delay: 70ms; }
    .sma-chart-card:nth-child(3) { animation-delay: 140ms; }
    .sma-chart-card:nth-child(4) { animation-delay: 210ms; }
    .sma-chart-card:nth-child(5) { animation-delay: 280ms; }
    .sma-chart-card:nth-child(6) { animation-delay: 350ms; }
    .sma-chart-card:nth-child(7) { animation-delay: 420ms; }
    .sma-chart-card:nth-child(8) { animation-delay: 490ms; }
</style>
@endpush

<div class="mb-3">
    <h2 class="m-0 text-base font-semibold text-heading-foreground">@lang('Performance charts')</h2>
    <p class="mb-0 mt-1 text-sm text-heading-foreground/55">@lang('Breakdowns and trends for your selected filters.')</p>
</div>

<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h4 class="m-0 text-sm font-semibold">@lang('Posts per platform')</h4>
                    <p class="mb-0 mt-1 text-xs text-heading-foreground/55">{{ $formatNumber($postsPerPlatform['total'] ?? 0) }} @lang('posts total')</p>
                </div>
                <span class="rounded-full bg-heading-foreground/[0.05] px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-heading-foreground/50">@lang('Top 10')</span>
            </div>
        </x-slot:head>
        <div class="min-h-[280px]" id="sma-posts-per-platform-chart" data-empty-text="{{ __('No post data for this period.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Posts over time')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">@lang('Posts per week')</p>
        </x-slot:head>
        <div class="min-h-[280px]" id="sma-posts-over-time-chart" data-empty-text="{{ __('No weekly post data yet.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Likes per platform')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">{{ $formatNumber($likesPerPlatform['total'] ?? 0) }} @lang('likes total')</p>
        </x-slot:head>
        <div class="min-h-[280px]" id="sma-likes-per-platform-chart" data-empty-text="{{ __('No like data for this period.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Engagement over time')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">@lang('Per week — last period')</p>
        </x-slot:head>
        <div class="min-h-[280px]" id="sma-engagement-over-time-chart" data-empty-text="{{ __('No engagement trend data yet.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }} lg:col-span-2" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h4 class="m-0 text-sm font-semibold">@lang('Follower evolution')</h4>
                    <p class="mb-0 mt-1 text-xs text-heading-foreground/55">
                        @if (($followerEvolution['interval'] ?? 'daily') === 'weekly')
                            @lang('Combined weekly trend across connected accounts')
                        @else
                            @lang('Combined daily trend across connected accounts')
                        @endif
                    </p>
                </div>
                <div class="text-end">
                    <p class="m-0 font-heading text-3xl font-semibold leading-none tracking-tight text-heading-foreground">
                        {{ $formatNumber($followerEvolution['total'] ?? 0) }}
                    </p>
                    @if (! empty($followerEvolution['growth']))
                        @php
                            $growth = $followerEvolution['growth'];
                            $growthPositive = (bool) ($growth['positive'] ?? true);
                        @endphp
                        <span @class([
                            'mt-2 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' => $growthPositive,
                            'bg-red-500/10 text-red-700 dark:text-red-300' => ! $growthPositive,
                        ])>
                            @if ($growthPositive)
                                <x-tabler-trending-up class="size-3.5" />
                            @else
                                <x-tabler-trending-down class="size-3.5" />
                            @endif
                            {{ ($growth['change'] ?? 0) >= 0 ? '+' : '' }}{{ $formatNumber($growth['change'] ?? 0) }}
                            ({{ number_format((float) ($growth['percent'] ?? 0), 1) }}%)
                        </span>
                    @endif
                </div>
            </div>
            @if (! empty($followerEvolution['platforms']))
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($followerEvolution['platforms'] as $platformRow)
                        @php
                            $chipColor = $platformChipColors[$platformRow['platform'] ?? ''] ?? 'hsl(var(--primary))';
                        @endphp
                        <span class="inline-flex items-center gap-2 rounded-full border border-heading-foreground/10 bg-heading-foreground/[0.03] px-3 py-1 text-xs font-medium text-heading-foreground/80">
                            <span class="size-2 shrink-0 rounded-full" style="background-color: {{ $chipColor }}"></span>
                            {{ $platformRow['label'] ?? '' }}
                            <span class="text-heading-foreground/45">·</span>
                            {{ $formatNumber($platformRow['followers'] ?? 0) }}
                        </span>
                    @endforeach
                </div>
            @endif
        </x-slot:head>
        <div class="min-h-[320px]" id="sma-follower-evolution-chart" data-empty-text="{{ __('No follower history available.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Best time to post')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">@lang('Average engagement by day and hour (UTC)')</p>
        </x-slot:head>
        <div class="min-h-[280px] overflow-x-auto" id="sma-best-time-heatmap" data-empty-text="{{ __('Not enough data to suggest best times.') }}"></div>
        @if (! empty($bestTime['highlights']))
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($bestTime['highlights'] as $slot)
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                        <x-tabler-clock class="size-3.5" />
                        {{ $slot['day'] }} {{ sprintf('%02d:00', $slot['hour']) }} · {{ number_format($slot['engagement'], 0) }}
                    </span>
                @endforeach
            </div>
        @endif
    </x-card>

    <x-card class="{{ $chartCardClass }}" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Posting frequency vs engagement')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">@lang('Optimal cadence by platform')</p>
        </x-slot:head>
        <div class="min-h-[280px]" id="sma-posting-frequency-chart" data-empty-text="{{ __('Not enough posting history yet.') }}"></div>
    </x-card>

    <x-card class="{{ $chartCardClass }} lg:col-span-2" class:body="{{ $chartBodyClass }}">
        <x-slot:head class="{{ $chartHeadClass }}">
            <h4 class="m-0 text-sm font-semibold">@lang('Engagement accumulation')</h4>
            <p class="mb-0 mt-1 text-xs text-heading-foreground/55">@lang('Share of lifetime engagement over time')</p>
        </x-slot:head>
        <div class="min-h-[320px]" id="sma-content-decay-chart" data-empty-height="320" data-empty-text="{{ __('No accumulation data available.') }}"></div>
    </x-card>
</div>

@push('script')
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof ApexCharts === 'undefined') return;

    const platformColors = {
        facebook: '#1877F2',
        instagram: '#E4405F',
        x: '#111827',
        linkedin: '#0A66C2',
        tiktok: '#000000',
        youtube: '#FF0000',
        pinterest: '#BD081C',
        threads: '#000000',
        reddit: '#FF4500',
        bluesky: '#0085FF',
    };

    const animationDefaults = {
        enabled: true,
        easing: 'easeinout',
        speed: 900,
        animateGradually: { enabled: true, delay: 120 },
        dynamicAnimation: { enabled: true, speed: 450 },
    };

    const chartDefaults = {
        chart: {
            toolbar: { show: false },
            fontFamily: 'inherit',
            animations: animationDefaults,
        },
        dataLabels: { enabled: false },
        states: {
            hover: { filter: { type: 'lighten', value: 0.12 } },
            active: { filter: { type: 'darken', value: 0.08 } },
        },
        grid: {
            borderColor: 'hsl(var(--border))',
            strokeDashArray: 4,
            padding: { left: 8, right: 8 },
        },
        xaxis: {
            labels: { style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px', fontWeight: 500 } },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            labels: { style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px' } },
        },
        tooltip: {
            theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
            intersect: false,
            shared: true,
        },
    };

    const revealCard = (el) => {
        el?.closest('.sma-chart-card')?.classList.add('sma-chart-visible');
    };

    const showEmpty = (el) => {
        if (!el) return;
        revealCard(el);
        const emptyHeight = el.dataset.emptyHeight || '280';
        el.innerHTML = `<div class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-heading-foreground/10 bg-heading-foreground/[0.02] px-6 text-center text-sm text-heading-foreground/50" style="min-height: ${emptyHeight}px"><svg class="mb-3 size-10 text-heading-foreground/20" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 3v18h18"/><path d="M7 14l4-4 4 4 5-6"/></svg>${el.dataset.emptyText || ''}</div>`;
    };

    const renderChart = (el, options, delay = 0) => {
        if (!el) return;

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                observer.disconnect();
                revealCard(el);
                setTimeout(() => new ApexCharts(el, options).render(), delay);
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -24px 0px' });

        observer.observe(el);
    };

    const colorForPlatforms = (slugs = []) => slugs.map((slug) => platformColors[slug] || 'hsl(var(--primary))');

    const horizontalBar = (selector, labels, values, slugs = [], delay = 0) => {
        const el = document.querySelector(selector);
        if (!el) return;
        if (!labels.length || values.every((v) => Number(v) === 0)) {
            showEmpty(el);
            return;
        }

        renderChart(el, {
            ...chartDefaults,
            series: [{ data: values }],
            chart: {
                ...chartDefaults.chart,
                type: 'bar',
                height: 280,
                animations: {
                    ...animationDefaults,
                    speed: 1100,
                    animateGradually: { enabled: true, delay: 90 },
                },
            },
            plotOptions: {
                bar: {
                    horizontal: true,
                    borderRadius: 8,
                    barHeight: '58%',
                    distributed: true,
                },
            },
            colors: colorForPlatforms(slugs),
            xaxis: { categories: labels },
            legend: { show: false },
        }, delay);
    };

    horizontalBar(
        '#sma-posts-per-platform-chart',
        @json($postsPerPlatform['labels'] ?? []),
        @json($postsPerPlatform['values'] ?? []),
        @json($postsPerPlatform['slugs'] ?? []),
        0
    );
    horizontalBar(
        '#sma-likes-per-platform-chart',
        @json($likesPerPlatform['labels'] ?? []),
        @json($likesPerPlatform['values'] ?? []),
        @json($likesPerPlatform['slugs'] ?? []),
        80
    );

    const postsOverTimeEl = document.querySelector('#sma-posts-over-time-chart');
    const postsOverTimeValues = @json($postsOverTime['values'] ?? []);
    if (postsOverTimeEl) {
        if (!postsOverTimeValues.length || postsOverTimeValues.every((v) => Number(v) === 0)) {
            showEmpty(postsOverTimeEl);
        } else {
            renderChart(postsOverTimeEl, {
                ...chartDefaults,
                series: [{ name: @json(__('Posts')), data: postsOverTimeValues }],
                chart: {
                    ...chartDefaults.chart,
                    type: 'bar',
                    height: 280,
                    animations: { ...animationDefaults, speed: 1000, animateGradually: { enabled: true, delay: 70 } },
                },
                plotOptions: { bar: { borderRadius: 8, columnWidth: '48%' } },
                xaxis: { categories: @json($postsOverTime['labels'] ?? []) },
                colors: ['hsl(var(--primary))'],
            }, 40);
        }
    }

    const engagementEl = document.querySelector('#sma-engagement-over-time-chart');
    const engagementSeries = @json($engagementOverTime['series'] ?? []);
    if (engagementEl) {
        const hasEngagement = engagementSeries.some((s) => (s.data || []).some((v) => Number(v) > 0));
        if (!hasEngagement) {
            showEmpty(engagementEl);
        } else {
            renderChart(engagementEl, {
                ...chartDefaults,
                series: engagementSeries,
                chart: {
                    ...chartDefaults.chart,
                    type: 'line',
                    height: 280,
                    animations: { ...animationDefaults, speed: 1200, animateGradually: { enabled: true, delay: 100 } },
                },
                stroke: { curve: 'smooth', width: 2.5 },
                markers: {
                    size: 0,
                    strokeWidth: 0,
                    hover: { size: 6, sizeOffset: 2 },
                },
                xaxis: { categories: @json($engagementOverTime['labels'] ?? []) },
                legend: { position: 'top', fontSize: '11px', fontWeight: 500 },
                colors: ['#8B5CF6', '#0EA5E9', '#10B981', '#F59E0B', '#6366F1'],
            }, 120);
        }
    }

    const followerEl = document.querySelector('#sma-follower-evolution-chart');
    const followerPoints = @json($followerEvolution['points'] ?? []);
    const followerYMin = @json($followerEvolution['y_min'] ?? 0);
    const followersLabel = @json(__('followers'));
    const formatFollowerCount = (value) => {
        const rounded = Math.round(Number(value) || 0);
        if (rounded >= 1_000_000) return `${(rounded / 1_000_000).toFixed(1)}M`;
        if (rounded >= 1_000) return `${(rounded / 1_000).toFixed(1)}K`;
        return rounded.toLocaleString();
    };

    if (followerEl) {
        const hasFollowers = followerPoints.some((point) => Number(point?.y) > 0);
        if (!hasFollowers) {
            showEmpty(followerEl);
        } else {
            const followerData = followerPoints.map((point) => ({
                x: point.x,
                y: Number(point.y),
            }));

            renderChart(followerEl, {
                ...chartDefaults,
                series: [{
                    name: @json(__('Total followers')),
                    data: followerData,
                }],
                chart: {
                    ...chartDefaults.chart,
                    type: 'area',
                    height: 320,
                    animations: {
                        ...animationDefaults,
                        speed: 1400,
                        animateGradually: { enabled: true, delay: 60 },
                    },
                    dropShadow: {
                        enabled: true,
                        top: 8,
                        left: 0,
                        blur: 8,
                        opacity: 0.12,
                        color: '#10B981',
                    },
                },
                stroke: { curve: 'smooth', width: 3, lineCap: 'round' },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shade: 'dark',
                        type: 'vertical',
                        shadeIntensity: 0.35,
                        gradientToColors: ['#059669'],
                        opacityFrom: 0.5,
                        opacityTo: 0.04,
                        stops: [0, 92, 100],
                    },
                },
                markers: {
                    size: 0,
                    strokeWidth: 0,
                    hover: { size: 6, strokeWidth: 2, strokeColors: '#fff' },
                },
                dataLabels: { enabled: false },
                xaxis: {
                    type: 'datetime',
                    tickAmount: Math.min(7, followerData.length),
                    labels: {
                        hideOverlappingLabels: true,
                        datetimeUTC: false,
                        style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px', fontWeight: 500 },
                    },
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    crosshairs: {
                        show: true,
                        stroke: { color: 'hsl(var(--primary) / 35%)', width: 1, dashArray: 4 },
                    },
                    tooltip: { enabled: false },
                },
                yaxis: {
                    min: followerYMin,
                    forceNiceScale: true,
                    labels: {
                        formatter: (value) => formatFollowerCount(value),
                        style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px' },
                    },
                },
                grid: {
                    ...chartDefaults.grid,
                    padding: { left: 4, right: 16, top: 0, bottom: 0 },
                    xaxis: { lines: { show: false } },
                },
                legend: { show: false },
                colors: ['#10B981'],
                tooltip: {
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    shared: false,
                    intersect: false,
                    x: { format: 'MMM d, yyyy' },
                    y: {
                        formatter: (value) => `${formatFollowerCount(value)} ${followersLabel}`,
                    },
                    marker: { show: true },
                },
            }, 160);
        }
    }

    const frequencyEl = document.querySelector('#sma-posting-frequency-chart');
    const frequencySeries = @json($postingFrequency['series'] ?? []);
    if (frequencyEl) {
        const hasFrequency = frequencySeries.some((s) => (s.data || []).length > 0);
        if (!hasFrequency) {
            showEmpty(frequencyEl);
        } else {
            renderChart(frequencyEl, {
                ...chartDefaults,
                series: frequencySeries,
                chart: {
                    ...chartDefaults.chart,
                    type: 'line',
                    height: 280,
                    animations: { ...animationDefaults, speed: 1100, animateGradually: { enabled: true, delay: 130 } },
                },
                stroke: { curve: 'smooth', width: 2 },
                markers: {
                    size: 4,
                    strokeWidth: 0,
                    hover: { size: 7, sizeOffset: 2 },
                },
                xaxis: { title: { text: @json(__('Posts / week')), style: { fontSize: '11px' } } },
                yaxis: { title: { text: @json(__('Engagement rate %')), style: { fontSize: '11px' } } },
                legend: { position: 'top', fontSize: '11px' },
            }, 200);
        }
    }

    const decayEl = document.querySelector('#sma-content-decay-chart');
    const decayValues = @json($contentDecay['values'] ?? []);
    const decayLabels = @json($contentDecay['labels'] ?? []);
    const hasDecayData = decayLabels.length > 0
        && decayValues.length > 0
        && decayValues.some((v) => Number(v) > 0);

    if (decayEl) {
        if (!hasDecayData) {
            revealCard(decayEl);
            showEmpty(decayEl);
        } else {
            renderChart(decayEl, {
                ...chartDefaults,
                series: [{ name: @json(__('Engagement %')), data: decayValues }],
                chart: {
                    ...chartDefaults.chart,
                    type: 'area',
                    height: 320,
                    animations: { ...animationDefaults, speed: 1400, animateGradually: { enabled: true, delay: 80 } },
                },
                stroke: { curve: 'smooth', width: 3, lineCap: 'round' },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.45,
                        opacityTo: 0.04,
                        stops: [0, 85, 100],
                    },
                },
                markers: { size: 0, hover: { size: 5 } },
                xaxis: {
                    categories: decayLabels,
                    tickAmount: Math.min(8, decayLabels.length),
                    labels: {
                        hideOverlappingLabels: true,
                        style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px', fontWeight: 500 },
                    },
                },
                yaxis: {
                    min: 0,
                    max: 100,
                    labels: {
                        formatter: (value) => `${Math.round(value)}%`,
                        style: { colors: 'hsl(var(--foreground) / 45%)', fontSize: '11px' },
                    },
                },
                grid: {
                    ...chartDefaults.grid,
                    padding: { left: 8, right: 16, bottom: 0 },
                },
                tooltip: {
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    y: { formatter: (value) => `${Number(value).toFixed(1)}%` },
                },
                colors: ['hsl(var(--primary))'],
            }, 240);
        }
    }

    const heatmapEl = document.querySelector('#sma-best-time-heatmap');
    const bestTimeMatrix = @json($bestTime['matrix'] ?? []);
    const bestTimeDays = @json($bestTime['days'] ?? []);
    const bestTimeHours = @json($bestTime['hours'] ?? []);

    if (heatmapEl) {
        if (!bestTimeDays.length || !bestTimeHours.length) {
            showEmpty(heatmapEl);
        } else {
            const series = bestTimeDays.map((day) => ({
                name: day,
                data: bestTimeHours.map((hour) => ({
                    x: `${String(hour).padStart(2, '0')}:00`,
                    y: Number(bestTimeMatrix?.[day]?.[hour] ?? 0),
                })),
            }));

            renderChart(heatmapEl, {
                series,
                chart: {
                    type: 'heatmap',
                    height: 280,
                    toolbar: { show: false },
                    fontFamily: 'inherit',
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 1000,
                        animateGradually: { enabled: true, delay: 25 },
                    },
                },
                dataLabels: { enabled: false },
                states: {
                    hover: { filter: { type: 'lighten', value: 0.15 } },
                },
                colors: ['#10B981'],
                plotOptions: {
                    heatmap: {
                        radius: 4,
                        enableShades: true,
                        shadeIntensity: 0.45,
                    },
                },
                tooltip: {
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                },
                xaxis: { type: 'category', labels: { style: { fontSize: '10px' } } },
            }, 180);
        }
    }
});
</script>
@endpush
