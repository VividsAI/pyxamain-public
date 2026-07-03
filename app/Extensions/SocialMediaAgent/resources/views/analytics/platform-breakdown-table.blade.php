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
@endphp

<div class="mb-3 mt-10">
    <h2 class="m-0 text-base font-semibold text-heading-foreground">@lang('Platform breakdown')</h2>
    <p class="mb-0 mt-1 text-sm text-heading-foreground/55">@lang('Compare performance across connected networks.')</p>
</div>

<x-card class="overflow-hidden" class:body="p-0">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-left text-sm">
            <thead class="border-b bg-heading-foreground/[0.03] text-[11px] uppercase tracking-wide text-heading-foreground/55">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">@lang('Platform')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Posts')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Likes')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Comments')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Shares')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Views')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Impressions')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Reach')</th>
                    <th class="px-6 py-3.5 font-semibold">@lang('ER')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-b border-heading-foreground/5 transition last:border-0 hover:bg-heading-foreground/[0.02]">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                @if (! empty($row['platform']))
                                    <span class="inline-flex size-8 items-center justify-center rounded-xl bg-heading-foreground/[0.04]">
                                        <img class="size-4 dark:hidden" src="{{ asset('vendor/social-media/icons/' . $row['platform'] . '.svg') }}" alt="{{ $row['platform_label'] }}">
                                        <img class="hidden size-4 dark:block" src="{{ asset('vendor/social-media/icons/' . $row['platform'] . '-mono-light.svg') }}" alt="{{ $row['platform_label'] }}">
                                    </span>
                                @endif
                                <span class="font-medium text-heading-foreground">{{ $row['platform_label'] }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['post_count'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['likes'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['comments'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['shares'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['views'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['impressions'] ?? 0) }}</td>
                        <td class="px-4 py-4 text-heading-foreground/80">{{ $formatNumber($row['reach'] ?? 0) }}</td>
                        <td class="px-6 py-4">
                            <span class="inline-flex rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary">
                                {{ number_format((float) ($row['engagement_rate'] ?? 0), 2) }}%
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-6 py-14 text-center text-heading-foreground/55">
                            @lang('No platform analytics available for this period.')
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-card>
