@php
    $formatNumber = static function ($value): string {
        $value = (float) $value;

        if ($value <= 0) {
            return '—';
        }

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
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="m-0 text-base font-semibold text-heading-foreground">@lang('Top performing posts')</h2>
            <p class="mb-0 mt-1 text-sm text-heading-foreground/55">@lang('Sorted by engagement from your connected accounts.')</p>
        </div>
        <span class="rounded-full border border-heading-foreground/10 bg-heading-foreground/[0.03] px-3 py-1.5 text-xs font-semibold text-heading-foreground/70">
            {{ count($topPosts) }} @lang('posts')
        </span>
    </div>
</div>

<x-card class="overflow-hidden" class:body="p-0">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1100px] text-left text-sm">
            <thead class="border-b bg-heading-foreground/[0.03] text-[11px] uppercase tracking-wide text-heading-foreground/55">
                <tr>
                    <th class="px-6 py-3.5 font-semibold">@lang('Post')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Likes')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Comments')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Shares')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Views')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Impressions')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('Reach')</th>
                    <th class="px-4 py-3.5 font-semibold">@lang('ER')</th>
                    <th class="px-6 py-3.5 font-semibold text-end">@lang('Actions')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($topPosts as $post)
                    @php
                        $metrics = $post['metrics'] ?? [];
                    @endphp
                    <tr class="border-b border-heading-foreground/5 transition last:border-0 hover:bg-heading-foreground/[0.02]">
                        <td class="px-6 py-4 align-top">
                            <div class="flex items-start gap-3">
                                @if (! empty($post['thumbnail_url']))
                                    <img class="size-14 shrink-0 rounded-xl object-cover ring-1 ring-heading-foreground/10" src="{{ $post['thumbnail_url'] }}" alt="">
                                @else
                                    <span class="inline-flex size-14 shrink-0 items-center justify-center rounded-xl bg-heading-foreground/[0.04] text-heading-foreground/35">
                                        <x-tabler-photo class="size-5" />
                                    </span>
                                @endif
                                <div class="min-w-0">
                                    <div class="mb-1.5 flex items-center gap-2">
                                        @if (! empty($post['platform']))
                                            <img class="size-4 dark:hidden" src="{{ asset('vendor/social-media/icons/' . $post['platform'] . '.svg') }}" alt="{{ $post['platform_label'] }}">
                                            <img class="hidden size-4 dark:block" src="{{ asset('vendor/social-media/icons/' . $post['platform'] . '-mono-light.svg') }}" alt="{{ $post['platform_label'] }}">
                                        @endif
                                        <span class="text-xs font-medium text-heading-foreground/55">{{ $post['platform_label'] }}</span>
                                    </div>
                                    <p class="mb-0 max-w-md font-medium leading-snug text-heading-foreground">{{ $post['content'] ?: '—' }}</p>
                                    <p class="mb-0 mt-1 text-xs text-heading-foreground/45">{{ $post['published_at'] ?? '—' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['like_count'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['comment_count'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['share_count'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['view_count'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['impressions'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top font-medium text-heading-foreground/80">{{ $formatNumber($metrics['reach'] ?? 0) }}</td>
                        <td class="px-4 py-4 align-top">
                            <span class="inline-flex rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary">
                                {{ number_format((float) ($metrics['engagement_rate'] ?? 0), 2) }}%
                            </span>
                        </td>
                        <td class="px-6 py-4 align-top text-end">
                            @if (! empty($post['agent_post_id']))
                                <a
                                    href="{{ route('dashboard.user.social-media.agent.posts.analytics', $post['agent_post_id']) }}"
                                    class="inline-flex items-center gap-2 rounded-xl border border-primary/20 bg-primary/5 px-3.5 py-2 text-xs font-semibold text-primary transition hover:bg-primary hover:text-primary-foreground"
                                >
                                    <x-tabler-chart-bar class="size-4" />
                                    @lang('Details')
                                </a>
                            @elseif (! empty($post['platform_post_url']))
                                <a
                                    href="{{ $post['platform_post_url'] }}"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-2 rounded-xl border border-heading-foreground/10 px-3.5 py-2 text-xs font-semibold transition hover:bg-heading-foreground/5"
                                >
                                    <x-tabler-external-link class="size-4" />
                                    @lang('Open')
                                </a>
                            @else
                                <span class="text-xs text-heading-foreground/45">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-6 py-14 text-center text-heading-foreground/55">
                            @lang('No post analytics available for this period.')
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-card>
