@php
    //Replicating table styles from table component
    $base_class = 'rounded-xl transition-colors';

    $variations = [
        'variant' => [
            'solid' => 'rounded-card bg-card-background pt-1 group-[&[data-view-mode=grid]]:bg-transparent',
            'outline' => 'rounded-card border border-card-border pt-1 group-[&[data-view-mode=grid]]:border-0',
            'shadow' => ' rounded-card shadow-card bg-card-background pt-1 group-[&[data-view-mode=grid]]:shadow-none group-[&[data-view-mode=grid]]:bg-transparent',
            'outline-shadow' => 'rounded-card border border-card-border pt-1 shadow-card bg-card-background',
            'plain' => '',
        ],
    ];

    $variant =
        isset($variant) && isset($variations['variant'][$variant])
            ? $variations['variant'][$variant]
            : $variations['variant'][Theme::getSetting('defaultVariations.table.variant', 'outline')];

    $class = @twMerge($base_class, $variant);
@endphp

<div
    class="lqd-social-media-posts-wrap"
    x-data="socialMediaPosts"
    @modal:open.window="setModalOpen(true);"
    @modal:close.window="setModalOpen(false);"
    @keyup.escape.window="$dispatch('modal:close')"
    @keydown.left.window="modalOpen && !$refs.prevBtn.hasAttribute('disabled') && $refs.prevBtn.click();"
    @keydown.right.window="modalOpen && !$refs.nextBtn.hasAttribute('disabled') && $refs.nextBtn.click();"
>
    <div
        class="lqd-posts-container lqd-social-posts-container group transition-all [&[aria-busy=true]]:animate-pulse"
        id="lqd-posts-container"
        data-view-mode="list"
        x-bind:data-view-mode="$store.socialMediaPostsViewMode.socialMediaPostsViewMode"
        x-init
        x-merge.transition
    >
        {{-- Setting the view mode attribute before contents load to avoid page flashes --}}
        <script>
            document.querySelector('.lqd-posts-container')?.setAttribute('data-view-mode', localStorage.getItem('socialMediaPostsViewMode')?.replace(/\"/g, '') || 'list');
        </script>

        @if (filled($posts))
            <div class="{{ $class }}">
                <div
                    class="lqd-social-posts-head grid gap-x-5 border-b px-4 py-3 text-4xs font-medium uppercase leading-tight tracking-wider text-foreground/50 group-[&[data-view-mode=grid]]:hidden max-lg:hidden"
                    style="grid-template-columns: 3fr repeat(3, minmax(0, 1fr)) 100px 1fr;">
                    <span>
                        {{ __('Content') }}
                    </span>

                    <span>
                        {{ __('Status') }}
                    </span>

                    <span>
                        {{ __('Publish Date') }}
                    </span>

                   
                    <span>
                        {{ __('Platform') }}
                    </span>
                    <span>
                        {{ __('Analytics') }}
                    </span>

                    <span class="text-end">
                        {{ __('Actions') }}
                    </span>
                </div>

                <div
                    class="lqd-posts-list lqd-social-media-posts-list group-[&[data-view-mode=grid]]:grid group-[&[data-view-mode=grid]]:grid-cols-2 group-[&[data-view-mode=grid]]:gap-5 md:group-[&[data-view-mode=grid]]:grid-cols-3 lg:group-[&[data-view-mode=grid]]:grid-cols-4 lg:group-[&[data-view-mode=grid]]:gap-8 xl:group-[&[data-view-mode=grid]]:grid-cols-5"
                    id="lqd-posts-list"
                >
                    @foreach ($posts as $post)
                        @if ($filter === 'all' || (isset($filter) && !empty($filter) && isset($post?->platform['platform']) && $post?->platform['platform'] === $filter))
                            @include('social-media::components.post.posts-list-item', ['post' => $post])
                        @endif
                    @endforeach
                </div>
            </div>

            {{ $posts->links('pagination::ajax', [
                'action' => '#',
            ]) }}
        @else
            <h2>
                {{ __('No posts found.') }}
            </h2>
        @endif

    </div>
    {{-- Analytics Modal --}}
<div
    id="analyticsModal"
    class="fixed inset-0 z-[9999] hidden"
    aria-hidden="true"
    role="dialog"
    aria-labelledby="analyticsModalTitle"
>
    <div
        id="analyticsBackdrop"
        class="absolute inset-0 bg-black/50 opacity-0 backdrop-blur-sm transition-opacity duration-300"
    ></div>

    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none sm:p-6">
        <x-card
            id="analyticsCard"
            class="relative pointer-events-auto flex max-h-[min(90vh,820px)] w-full max-w-4xl translate-y-3 scale-[0.98] flex-col overflow-hidden opacity-0 shadow-2xl transition-all duration-300 text-heading-foreground rounded-2xl"
            class:body="flex min-h-0 flex-1 flex-col p-0 rounded-[inherit]"
        >
            <x-outline-glow class="rounded-[inherit] opacity-100" />

            <div class="flex shrink-0 items-start justify-between gap-4 border-b border-heading-foreground/8 px-6 py-5 sm:px-8">
                <div class="min-w-0">
                    <div class="mb-2 inline-flex items-center gap-2 rounded-full bg-primary/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-primary">
                        <x-tabler-chart-bar class="size-3.5" />
                        @lang('Performance')
                    </div>
                    <h2 id="analyticsModalTitle" class="m-0 text-xl font-semibold tracking-tight text-heading-foreground">
                        @lang('Post Analytics')
                    </h2>
                    <p id="analyticsPostMeta" class="mb-0 mt-1 line-clamp-2 text-sm text-heading-foreground/55"></p>
                </div>

                <button
                    type="button"
                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl border border-heading-foreground/10 bg-background text-heading-foreground/70 transition hover:border-heading-foreground/20 hover:bg-heading-foreground/5 hover:text-heading-foreground"
                    onclick="closeAnalyticsModal()"
                    aria-label="{{ __('Close') }}"
                >
                    <x-tabler-x class="size-5" />
                </button>
            </div>

            <div id="analyticsContent" class="min-h-0 flex-1 overflow-y-auto px-6 py-5 sm:px-8 sm:py-6">
                <div class="animate-pulse space-y-5">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        @foreach (range(1, 4) as $i)
                            <div class="h-28 rounded-2xl bg-heading-foreground/5"></div>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
                        @foreach (range(1, 3) as $i)
                            <div class="h-24 rounded-2xl bg-heading-foreground/5"></div>
                        @endforeach
                    </div>
                    <div class="h-4 w-40 rounded-full bg-heading-foreground/5"></div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach (range(1, 5) as $i)
                            <div class="h-20 rounded-2xl bg-heading-foreground/5"></div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div
                id="analyticsFooter"
                class="hidden shrink-0 items-center justify-between gap-3 border-t border-heading-foreground/8 px-6 py-4 text-xs text-heading-foreground/50 sm:px-8"
            >
                <span id="analyticsLastUpdated"></span>
                <span>@lang('Synced from connected platforms')</span>
            </div>
        </x-card>
    </div>
</div>

    {{-- Logs Modal --}}
    <div
        id="logsModal"
        class="fixed inset-0 z-[9999] hidden"
        aria-hidden="true"
    >
        {{-- Backdrop --}}
        <div
            id="logsBackdrop"
            class="absolute inset-0 bg-black/40 opacity-0 transition-opacity duration-200"
        ></div>

        {{-- CENTER WRAPPER --}}
        <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
            {{-- Card (centered) --}}
            <x-card
                id="logsCard"
                class="relative pointer-events-auto w-full max-w-2xl mx-3 
                       translate-y-4 opacity-0 transition-all duration-200
                       text-heading-foreground shadow-2xl rounded-2xl"
                class:body="p-6 sm:p-8 rounded-[inherit] flex flex-col"
            >
                <x-outline-glow class="rounded-[inherit] opacity-100" />

                {{-- Header --}}
                <div class="flex items-start justify-between gap-4 mb-5">
                    <h2 class="text-xl font-semibold">@lang('Publishing Issue')</h2>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center size-9 rounded-full border bg-background
                               text-inherit shadow-sm transition-all hover:bg-primary hover:text-primary-foreground"
                        onclick="closeLogsModal()"
                        aria-label="Close"
                    >
                        <x-tabler-x class="size-5" />
                    </button>
                </div>

                {{-- Content --}}
                <div id="logsContent" class="min-h-[120px] text-sm space-y-3">
                    <div class="animate-pulse space-y-2">
                        <div class="h-4 w-40 rounded bg-black/10 dark:bg-white/10"></div>
                        <div class="h-4 w-full rounded bg-black/10 dark:bg-white/10"></div>
                        <div class="h-4 w-3/4 rounded bg-black/10 dark:bg-white/10"></div>
                    </div>
                </div>
            </x-card>
        </div>
    </div>

    {{-- Modal --}}
    <div
        class="lqd-modal-post group/modal invisible fixed start-0 top-0 z-[999] flex h-screen w-screen flex-col items-center border p-3 opacity-0 [&.is-active]:visible [&.is-active]:opacity-100"
        :class="{ 'is-active': modalOpen }"
    >
        <div
            class="lqd-modal-post-backdrop absolute start-0 top-0 z-0 h-screen w-screen bg-black/10 opacity-0 backdrop-blur-sm transition-opacity group-[&.is-active]/modal:opacity-100"
            @click="$dispatch('modal:close')"
        ></div>

        <div class="lqd-modal-post-content-wrap pointer-events-none relative z-10 my-auto max-h-[90vh] w-full">
            <div class="container relative h-full max-w-4xl">
                <a
                    class="pointer-events-auto absolute -end-1 -top-4 z-10 flex size-9 items-center justify-center rounded-full border bg-background text-inherit shadow-sm transition-all hover:bg-black hover:text-white dark:hover:bg-white dark:hover:text-black"
                    @click.prevent="$dispatch('modal:close')"
                    href="#"
                >
                    <x-tabler-x class="size-4" />
                </a>
                <div
                    class="lqd-modal-post-content pointer-events-auto relative flex h-full translate-y-2 scale-[0.985] flex-wrap justify-between overflow-y-auto rounded-xl bg-background p-8 opacity-0 shadow-2xl transition-all group-[&.is-active]/modal:translate-y-0 group-[&.is-active]/modal:scale-100 group-[&.is-active]/modal:opacity-100">

                    @include('social-media::post.show', ['post', []])
                </div>

                <!-- Prev/Next buttons -->
                <x-button
                    class="pointer-events-auto absolute -start-1 top-1/2 z-10 inline-flex size-9 -translate-y-1/2 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:-translate-y-1/2 hover:scale-110 hover:bg-primary hover:text-primary-foreground [&[disabled]]:pointer-events-none [&[disabled]]:opacity-50"
                    size="none"
                    variant="ghost-shadow"
                    ::href="prevPostUrl"
                    ::disabled="!prevPostUrl"
                    x-target="lqd-social-media-post-content"
                    @ajax:before="onAjaxBefore()"
                    @ajax:success="onAjaxSuccess()"
                    @ajax:error="onAjaxError()"
                    x-ref="prevBtn"
                >
                    <x-tabler-chevron-left class="size-5" />
                </x-button>
                <x-button
                    class="pointer-events-auto absolute -end-1 top-1/2 z-10 inline-flex size-9 -translate-y-1/2 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:-translate-y-1/2 hover:scale-110 hover:bg-primary hover:text-primary-foreground [&[disabled]]:pointer-events-none [&[disabled]]:opacity-50"
                    size="none"
                    variant="ghost-shadow"
                    ::href="nextPostUrl"
                    ::disabled="!nextPostUrl"
                    x-target="lqd-social-media-post-content"
                    @ajax:before="onAjaxBefore()"
                    @ajax:success="onAjaxSuccess()"
                    @ajax:error="onAjaxError()"
                    x-ref="nextBtn"
                >
                    <x-tabler-chevron-right class="size-5" />
                </x-button>
            </div>
        </div>
    </div>
</div>

@push('script')
    <script src="{{ custom_theme_url('/assets/libs/markdown-it.min.js') }}"></script>
    <script src="{{ custom_theme_url('/assets/js/format-string.js') }}"></script>
@endpush
