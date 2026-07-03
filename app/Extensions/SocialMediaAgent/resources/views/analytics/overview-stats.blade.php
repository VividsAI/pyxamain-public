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

    $metricCellClass = 'flex min-w-0 flex-1 basis-0 flex-col border-b border-heading-foreground/8 p-4 sm:border-b-0 sm:border-e sm:p-5 last:sm:border-e-0';
@endphp

<x-card class="mb-6" class:body="p-0">
    <div class="flex flex-col border-b border-heading-foreground/8 sm:flex-row sm:items-stretch">
        <div class="{{ $metricCellClass }}">
            <div class="mb-3 inline-flex size-9 items-center justify-center rounded-xl bg-violet-500/10 text-violet-600 dark:text-violet-300">
                <x-tabler-chart-arcs class="size-4" />
            </div>
            <p class="mb-1 text-xs font-medium text-heading-foreground/55">@lang('Engagement rate')</p>
            <p class="m-0 mt-auto font-heading text-2xl font-semibold leading-none tracking-tight text-heading-foreground">
                {{ number_format((float) ($overview['engagement_rate'] ?? 0), 2) }}%
            </p>
        </div>

        <div class="{{ $metricCellClass }}">
            <div class="mb-3 inline-flex size-9 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-300">
                <x-tabler-broadcast class="size-4" />
            </div>
            <p class="mb-1 text-xs font-medium text-heading-foreground/55">@lang('Total reach')</p>
            <p class="m-0 mt-auto font-heading text-2xl font-semibold leading-none tracking-tight text-heading-foreground">
                {{ $formatNumber($overview['total_reach'] ?? 0) }}
            </p>
        </div>

        <div class="{{ $metricCellClass }}">
            <div class="mb-3 inline-flex size-9 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-300">
                <x-tabler-users class="size-4" />
            </div>
            <p class="mb-1 text-xs font-medium text-heading-foreground/55">@lang('Total followers')</p>
            <p class="m-0 mt-auto font-heading text-2xl font-semibold leading-none tracking-tight text-heading-foreground">
                {{ $formatNumber($overview['total_followers'] ?? 0) }}
            </p>
        </div>

        <div class="{{ $metricCellClass }}">
            <div class="mb-3 inline-flex size-9 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-300">
                <x-tabler-article class="size-4" />
            </div>
            <p class="mb-1 text-xs font-medium text-heading-foreground/55">@lang('Posts this period')</p>
            <p class="m-0 mt-auto font-heading text-2xl font-semibold leading-none tracking-tight text-heading-foreground">
                {{ $formatNumber($overview['posts_count'] ?? 0) }}
            </p>
        </div>
    </div>

    <div class="p-4 sm:p-5">
        <div class="mb-3 flex items-center gap-2">
            <div class="inline-flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                <x-tabler-trophy class="size-4" />
            </div>
            <p class="m-0 text-xs font-medium text-heading-foreground/55">@lang('Best post')</p>
        </div>

        @if (! empty($bestPost))
            <div class="flex min-w-0 items-start gap-4">
                @if (! empty($bestPost['thumbnail_url']))
                    <img
                        class="size-16 shrink-0 rounded-xl object-cover ring-1 ring-heading-foreground/10"
                        src="{{ $bestPost['thumbnail_url'] }}"
                        alt=""
                    >
                @endif
                <div class="min-w-0">
                    <p class="m-0 text-base font-semibold leading-snug text-heading-foreground">
                        {{ $bestPost['content'] ?? '—' }}
                    </p>
                    <p class="mb-0 mt-1.5 text-xs text-heading-foreground/50">{{ $bestPost['published_at'] ?? '' }}</p>
                </div>
            </div>
        @else
            <p class="m-0 font-heading text-2xl font-semibold leading-none text-heading-foreground/35">—</p>
        @endif
    </div>
</x-card>
