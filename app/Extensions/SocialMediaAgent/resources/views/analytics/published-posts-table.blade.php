@php
    use Illuminate\Support\Str;
@endphp

<x-card class="mt-2" class:body="p-0">
    <x-slot:head class="flex flex-wrap items-center justify-between gap-3 border-b px-6 py-5">
        <div>
            <h3 class="m-0 text-base font-semibold">@lang('Published Posts')</h3>
            <p class="mb-0 mt-1 text-sm text-heading-foreground/60">
                @lang('Open a post to view charts and metrics on its analytics page.')
            </p>
        </div>
        <span class="rounded-full bg-heading-foreground/5 px-3 py-1 text-xs font-medium">
            {{ $publishedPostRows->total() }} @lang('posts')
        </span>
    </x-slot:head>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[700px] text-left text-sm">
            <thead class="border-b bg-heading-foreground/[0.03] text-xs uppercase tracking-wide text-heading-foreground/60">
                <tr>
                    <th class="px-6 py-3 font-medium">@lang('Post')</th>
                    <th class="px-4 py-3 font-medium">@lang('Platform')</th>
                    <th class="px-4 py-3 font-medium">@lang('Published')</th>
                    <th class="px-6 py-3 font-medium text-end">@lang('Actions')</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($publishedPostRows as $post)
                    @php
                        $platform = $post->platform;
                        $publishedAt = $post->published_at ?? $post->socialPost?->posted_at;
                        $platformSlug = (string) ($platform?->platform ?? '');
                        $platformLabel = $platform?->platformLabel()
                            ?? \App\Extensions\SocialMedia\System\Enums\PlatformEnum::tryFrom($platformSlug)?->label()
                            ?? Str::headline(str_replace(['_', '-'], ' ', $platformSlug));
                        $canViewAnalytics = filled($post->socialPost?->post_id);
                    @endphp
                    <tr class="border-b border-heading-foreground/5 last:border-0">
                        <td class="px-6 py-4 align-top">
                            <p class="mb-0 max-w-xs font-medium text-heading-foreground">
                                {{ Str::limit(trim(strip_tags((string) $post->content)), 80) }}
                            </p>
                            <p class="mb-0 mt-1 text-xs text-heading-foreground/50">#{{ $post->id }}</p>
                        </td>
                        <td class="px-4 py-4 align-top">
                            @if ($platformSlug !== '')
                                <div class="flex items-center gap-2">
                                    <img class="size-5 dark:hidden" src="{{ asset('vendor/social-media/icons/' . $platformSlug . '.svg') }}" alt="{{ $platformLabel }}">
                                    <img class="hidden size-5 dark:block" src="{{ asset('vendor/social-media/icons/' . $platformSlug . '-mono-light.svg') }}" alt="{{ $platformLabel }}">
                                    <span>{{ $platformLabel }}</span>
                                </div>
                            @else
                                <span class="text-heading-foreground/50">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-4 align-top whitespace-nowrap text-heading-foreground/80">
                            {{ $publishedAt ? $publishedAt->timezone(config('app.timezone'))->format('M j, Y g:i A') : '—' }}
                        </td>
                        <td class="px-6 py-4 align-top text-end">
                            @if ($canViewAnalytics)
                                <a
                                    href="{{ route('dashboard.user.social-media.agent.posts.analytics', $post) }}"
                                    class="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-4 py-2 text-xs font-semibold text-primary transition hover:bg-primary hover:text-primary-foreground"
                                >
                                    <x-tabler-chart-bar class="size-4" />
                                    @lang('View analytics')
                                </a>
                            @else
                                <span class="text-xs text-heading-foreground/50">@lang('Not published')</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-6 py-10 text-center text-heading-foreground/60">
                            @lang('No published posts yet. Publish posts through your connected accounts to see analytics here.')
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($publishedPostRows->hasPages())
        <div class="border-t px-6 py-4">
            {{ $publishedPostRows->links() }}
        </div>
    @endif
</x-card>
