@php
    use App\Extensions\SocialMedia\System\Enums\PlatformEnum;

    $sort_buttons = [
        [
            'label' => __('Date'),
            'sort' => 'created_at',
        ],
        [
            'label' => __('Status'),
            'sort' => 'status',
        ],
        [
            'label' => __('Platform'),
            'sort' => 'platform',
        ],
    ];

    $filter_buttons = [
        [
            'label' => __('All'),
            'filter' => 'all',
        ],
    ];

    $filter = request()->query('filter', 'all');

    foreach ($platforms as $platform) {
        $filter_buttons[] = [
            'label' => str($platform->name)->replace('_', ' ')->title(),
            'filter' => $platform->name,
        ];
    }
@endphp

@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Social Media Posts'))

@section('titlebar_actions')
    @include('social-media::components.create-post-dropdown', ['platforms' => $platforms])
@endsection

@section('titlebar_after')
    <div class="flex flex-wrap items-center justify-between gap-2">
        <form
            class="lqd-filter-list flex flex-wrap items-center gap-x-4 gap-y-2 text-heading-foreground max-sm:gap-3"
            action="{{ route('dashboard.user.social-media.post.index', ['listOnly' => 'true']) }}"
            method="GET"
            x-init
            x-target="lqd-posts-container"
            @submit="$store.socialMediaPostsFilter.changePage('1')"
        >
            <input
                type="hidden"
                name="sort"
                :value="$store.socialMediaPostsFilter.sort"
            >
            <input
                type="hidden"
                name="page"
                value="1"
            >
            <input
                type="hidden"
                name="sortAscDesc"
                :value="$store.socialMediaPostsFilter.sortAscDesc"
            >
            @foreach ($filter_buttons as $button)
                <x-button
                    @class([
                        'lqd-filter-btn inline-flex rounded-full px-2.5 py-0.5 transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5 hover:translate-y-0 text-2xs leading-tight',
                        'active' => $filter == $button['filter'],
                    ])
                    tag="button"
                    type="submit"
                    name="filter"
                    value="{{ $button['filter'] }}"
                    variant="ghost"
                    ::class="{ active: $store.socialMediaPostsFilter.filter === '{{ $button['filter'] }}' }"
                    @click="$store.socialMediaPostsFilter.changeFilter('{{ $button['filter'] }}')"
                >
                    {{ $button['label'] }}
                </x-button>
            @endforeach
        </form>

        <div class="flex items-center gap-3">
            <x-dropdown.dropdown
                anchor="end"
                offsetY="1rem"
            >
                <x-slot:trigger
                    class="whitespace-nowrap px-2 py-1"
                    variant="link"
                    size="xs"
                >
                    {{ __('Sort by:') }}
                    <x-tabler-arrows-sort class="size-4 shrink-0" />
                </x-slot:trigger>

                <x-slot:dropdown
                    class="overflow-hidden text-2xs font-medium"
                >
                    <form
                        class="lqd-sort-list flex flex-col"
                        action="{{ route('dashboard.user.social-media.post.index', ['listOnly' => 'true']) }}"
                        method="GET"
                        x-init
                        x-target="lqd-posts-container"
                        @submit="$store.socialMediaPostsFilter.changePage('1')"
                    >
                        <input
                            type="hidden"
                            name="filter"
                            :value="$store.socialMediaPostsFilter.filter"
                        >
                        <input
                            type="hidden"
                            name="page"
                            value="1"
                        >
                        <input
                            type="hidden"
                            name="sortAscDesc"
                            :value="$store.socialMediaPostsFilter.sortAscDesc"
                        >
                        @foreach ($sort_buttons as $button)
                            <button
                                class="group flex w-full items-center gap-1 px-3 py-2 hover:bg-foreground/5 [&.active]:bg-foreground/5"
                                :class="$store.socialMediaPostsFilter.sort === '{{ $button['sort'] }}' && 'active'"
                                name="sort"
                                value="{{ $button['sort'] }}"
                                @click="$store.socialMediaPostsFilter.changeSort('{{ $button['sort'] }}')"
                            >
                                {{ $button['label'] }}
                                <x-tabler-caret-down-filled
                                    class="size-3 opacity-0 transition-all group-[&.active]:opacity-80"
                                    ::class="$store.socialMediaPostsFilter.sortAscDesc === 'asc' && 'rotate-180'"
                                />
                            </button>
                        @endforeach
                    </form>
                </x-slot:dropdown>
            </x-dropdown.dropdown>

            <div class="lqd-posts-view-toggle lqd-docs-view-toggle lqd-view-toggle relative z-1 flex w-full items-center gap-2 lg:ms-auto lg:justify-end">
                <button
                    class="lqd-view-toggle-trigger inline-flex size-7 items-center justify-center rounded-md transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5"
                    :class="$store.socialMediaPostsViewMode.socialMediaPostsViewMode === 'list' && 'active'"
                    x-init
                    @click="$store.socialMediaPostsViewMode.change('list')"
                    title="List view"
                >
                    <x-tabler-list
                        class="size-5"
                        stroke-width="1.5"
                    />
                </button>
                <button
                    class="lqd-view-toggle-trigger inline-flex size-7 items-center justify-center rounded-md transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5"
                    :class="$store.socialMediaPostsViewMode.socialMediaPostsViewMode === 'grid' && 'active'"
                    x-init
                    @click="$store.socialMediaPostsViewMode.change('grid')"
                    title="Grid view"
                >
                    <x-tabler-layout-grid
                        class="size-5"
                        stroke-width="1.5"
                    />
                </button>
            </div>
        </div>
    </div>
@endsection

@section('content')
    <div class="py-10">
        @include('social-media::components.post.posts-container', ['posts' => $posts, 'filter' => $filter])
    </div>
@endsection
@push('script')
	<script>
		(() => {
			document.addEventListener('alpine:init', () => {
				Alpine.data('socialMediaPosts', () => ({
					modalOpen: false,
					loadingState: 'loading',
					prevPostUrl: null,
					nextPostUrl: null,
					async submitDuplicate() {
						let form = this.$refs.form;

						let formData = new FormData(form);
						try {
							let response = await fetch(formData.get('route'), {
								method: "POST",
								headers: {
									"X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
									"Accept": "application/json"
								},
								body: formData // JSON yerine FormData nesnesini direkt gönderiyoruz
							});

							let result = await response.json();

							if (result.status === 'success') {
								toastr.success(result.message);
								window.location = `${result.redirect}`;
								this.setModalOpen(false);
							}else {
								toastr.error(result.message);
							}
						} catch (error) {
							console.error("Hata:", error);
						}
					},
					setModalOpen(state) {
						if (state === this.modalOpen) return;

						this.setLoadingState('loading');
						this.modalOpen = state;

						if (!this.modalOpen) {
							const url = new URL(window.location);
							url.searchParams.delete('show');
							window.history.replaceState({}, document.title, url);
						}
					},
					setLoadingState(state) {
						if (state === this.loadingState) return;

						this.loadingState = state;
					},
					onAjaxBefore() {
						this.$dispatch('modal:open');
						this.setLoadingState('loading');
					},
					onAjaxSuccess() {
						const { url } = this.$event.detail;
						this.setLoadingState('loaded');

						if (url) {
							const postId = url.split('/').pop();
							const newUrl = new URL(window.location);
							newUrl.searchParams.set('show', postId);
							window.history.replaceState({}, document.title, newUrl);
						}
					},
					onAjaxError() {
						this.$dispatch('modal:close');
						toastr.error('{{ __('Failed fetching post.') }}.');
					},
				}));
			});
		})();
	</script>
    <script>
    // Helpers
    function showModal() {
        const modal = document.getElementById('analyticsModal');
        const card  = document.getElementById('analyticsCard');
        const back  = document.getElementById('analyticsBackdrop');

        modal.classList.remove('hidden');
        requestAnimationFrame(() => {
            back.classList.remove('opacity-0');
            back.classList.add('opacity-100');
            card.classList.remove('translate-y-3', 'scale-[0.98]', 'opacity-0');
            card.classList.add('translate-y-0', 'scale-100', 'opacity-100');
        });

        document.addEventListener('keydown', escCloser);
        back.addEventListener('click', closeAnalyticsModal, { once: true });
    }

    function hideModal() {
        const modal = document.getElementById('analyticsModal');
        const card  = document.getElementById('analyticsCard');
        const back  = document.getElementById('analyticsBackdrop');
        const footer = document.getElementById('analyticsFooter');

        back.classList.remove('opacity-100');
        back.classList.add('opacity-0');
        card.classList.add('translate-y-3', 'scale-[0.98]', 'opacity-0');
        card.classList.remove('translate-y-0', 'scale-100', 'opacity-100');
        footer?.classList.add('hidden');

        setTimeout(() => modal.classList.add('hidden'), 220);
        document.removeEventListener('keydown', escCloser);
    }

    function escCloser(e){ if(e.key === 'Escape') closeAnalyticsModal(); }
    function closeAnalyticsModal(){ hideModal(); }

    function formatDate(value) {
        if (value === null || value === undefined || value === '') return '—';

        let d;
        if (typeof value === 'number') {
            d = new Date(value < 1e12 ? value * 1000 : value);
        } else {
            const parsed = Date.parse(value);
            if (Number.isNaN(parsed)) return escapeHtml(String(value));
            d = new Date(parsed);
        }

        return new Intl.DateTimeFormat(undefined, {
            dateStyle: 'medium',
            timeStyle: 'short'
        }).format(d);
    }

    function formatNumber(n) {
        const num = Number(n);
        if (!Number.isFinite(num)) return '0';

        if (num >= 1_000_000) {
            return `${(num / 1_000_000).toFixed(1).replace(/\.0$/, '')}M`;
        }

        if (num >= 1_000) {
            return `${(num / 1_000).toFixed(1).replace(/\.0$/, '')}K`;
        }

        return new Intl.NumberFormat().format(num);
    }

    function formatMetricValue(label, value) {
        const percentLabels = [
            @json(__('Engagement Rate')),
            @json(__('Click-through Rate')),
            'CTR',
        ];

        if (percentLabels.includes(label)) {
            return `${formatNumber(value ?? 0)}%`;
        }

        return formatNumber(value ?? 0);
    }

    function escapeHtml(s) {
        return String(s)
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'",'&#039;');
    }

    const ANALYTICS_ICON_SVGS = {
        impressions: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l3 8 4 -16 3 8h4"/></svg>',
        views: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0"/><path d="M21 12c-2.4 4 -5.4 6 -9 6c-3.6 0 -6.6 -2 -9 -6c2.4 -4 5.4 -6 9 -6c3.6 0 6.6 2 9 6"/></svg>',
        reach: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 8a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"/><path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/><path d="M21 21v-2a4 4 0 0 0 -3 -3.85"/></svg>',
        engagement: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 10.105a1.105 1.105 0 0 1 1.105 1.105v2.79a1.105 1.105 0 0 1 -1.105 1.105h-2.79a1.105 1.105 0 0 1 -1.105 -1.105v-2.79a1.105 1.105 0 0 1 1.105 -1.105z"/><path d="M7 12a5 5 0 1 0 10 0a5 5 0 1 0 -10 0"/></svg>',
        likes: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M19.5 12.572l-7.5 7.428l-7.5 -7.428a5 5 0 1 1 7.5 -6.566a5 5 0 1 1 7.5 6.572"/></svg>',
        comments: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9h8"/><path d="M8 13h6"/><path d="M12 21l-3 -3h-3a3 3 0 0 1 -3 -3v-8a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v5.5"/></svg>',
        shares: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M13 4v4c-6.575 1.028 -9.02 6.788 -10 12c-.977 -4.417 3.5 -10.988 10 -12v4l8 -5.5z"/></svg>',
        clicks: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 13v-8.5a1.5 1.5 0 0 1 3 0v7.5"/><path d="M11 11.5v-2a1.5 1.5 0 0 1 3 0v2.5"/><path d="M14 10.5a1.5 1.5 0 0 1 3 0v1.5"/><path d="M17 11.5a1.5 1.5 0 0 1 3 0v4.5a6 6 0 0 1 -6 6h-2h.208a6 6 0 0 1 -5.012 -2.7l-.196 -.3c-.312 -.479 -1.407 -2.388 -3.286 -5.728a1.5 1.5 0 0 1 .536 -2.022a1.867 1.867 0 0 1 2.28 .28l1.47 1.47"/></svg>',
        saves: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4h11a2 2 0 0 1 2 2v12l-5 -3l-5 3v-12a2 2 0 0 1 2 -2"/></svg>',
        engagements: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v-7a3 3 0 0 1 3 -3h13a1 1 0 0 1 1 1v12a1 1 0 0 1 -1 1h-13a3 3 0 0 1 -3 -3"/><path d="M8 16h.01"/><path d="M12 16h.01"/><path d="M16 16h.01"/></svg>',
        ctr: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6 -6l4 4l8 -8"/><path d="M14 7h7v7"/></svg>',
        quotes: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7h-3v4a3 3 0 0 0 3 3"/><path d="M17 7h-3v4a3 3 0 0 0 3 3"/></svg>',
        bookmarks: '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4h6a2 2 0 0 1 2 2v14l-5 -3l-5 3v-14a2 2 0 0 1 2 -2"/></svg>',
    };

    const ANALYTICS_CARD_THEMES = {
        impressions: 'bg-violet-500/10 text-violet-600 dark:text-violet-300',
        views: 'bg-sky-500/10 text-sky-600 dark:text-sky-300',
        reach: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-300',
        engagement: 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
        likes: 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
        comments: 'bg-blue-500/10 text-blue-600 dark:text-blue-300',
        shares: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-300',
        clicks: 'bg-orange-500/10 text-orange-600 dark:text-orange-300',
        saves: 'bg-fuchsia-500/10 text-fuchsia-600 dark:text-fuchsia-300',
        engagements: 'bg-teal-500/10 text-teal-600 dark:text-teal-300',
        ctr: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-300',
        quotes: 'bg-purple-500/10 text-purple-600 dark:text-purple-300',
        bookmarks: 'bg-pink-500/10 text-pink-600 dark:text-pink-300',
    };

    function analyticsHeroCard(key, label, value) {
        return `
            <div class="flex min-w-0 flex-col rounded-2xl border border-heading-foreground/8 bg-heading-foreground/[0.02] p-4 sm:p-5">
                <div class="mb-3 inline-flex size-9 items-center justify-center rounded-xl ${ANALYTICS_CARD_THEMES[key] || ANALYTICS_CARD_THEMES.impressions}">
                    ${ANALYTICS_ICON_SVGS[key] || ANALYTICS_ICON_SVGS.impressions}
                </div>
                <p class="mb-1 text-xs font-medium text-heading-foreground/55">${escapeHtml(label)}</p>
                <p class="m-0 font-heading text-2xl font-semibold leading-none tracking-tight text-heading-foreground">${formatMetricValue(label, value)}</p>
            </div>
        `;
    }

    function analyticsEngagementCard(key, label, value, maxValue) {
        const width = maxValue > 0 ? Math.max(8, Math.round((Number(value || 0) / maxValue) * 100)) : 0;

        return `
            <div class="rounded-2xl border border-heading-foreground/8 bg-background p-4">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <div class="inline-flex size-8 items-center justify-center rounded-lg ${ANALYTICS_CARD_THEMES[key] || ANALYTICS_CARD_THEMES.likes}">
                        ${ANALYTICS_ICON_SVGS[key] || ANALYTICS_ICON_SVGS.likes}
                    </div>
                    <span class="font-heading text-lg font-semibold text-heading-foreground">${formatNumber(value ?? 0)}</span>
                </div>
                <p class="mb-2 text-xs font-medium text-heading-foreground/55">${escapeHtml(label)}</p>
                <div class="h-1.5 overflow-hidden rounded-full bg-heading-foreground/8">
                    <div class="h-full rounded-full bg-primary transition-all duration-500" style="width: ${width}%"></div>
                </div>
            </div>
        `;
    }

    function analyticsLoadingView() {
        return `
            <div class="animate-pulse space-y-5">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    ${Array.from({ length: 4 }).map(() => '<div class="h-28 rounded-2xl bg-heading-foreground/5"></div>').join('')}
                </div>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
                    ${Array.from({ length: 3 }).map(() => '<div class="h-24 rounded-2xl bg-heading-foreground/5"></div>').join('')}
                </div>
                <div class="h-4 w-40 rounded-full bg-heading-foreground/5"></div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    ${Array.from({ length: 5 }).map(() => '<div class="h-20 rounded-2xl bg-heading-foreground/5"></div>').join('')}
                </div>
            </div>
        `;
    }

    const ANALYTICS_PLATFORM_LABELS = {
        x: @json(__('X (Twitter)')),
        twitter: @json(__('X (Twitter)')),
        instagram: @json(__('Instagram')),
        facebook: @json(__('Facebook')),
        linkedin: @json(__('LinkedIn')),
        tiktok: @json(__('TikTok')),
        youtube: @json(__('YouTube')),
        threads: @json(__('Threads')),
        bluesky: @json(__('Bluesky')),
        reddit: @json(__('Reddit')),
        pinterest: @json(__('Pinterest')),
        snapchat: @json(__('Snapchat')),
        telegram: @json(__('Telegram')),
        googlebusiness: @json(__('Google Business')),
    };

    function analyticsPlatformLabel(slug) {
        const key = String(slug || '').toLowerCase();

        return ANALYTICS_PLATFORM_LABELS[key]
            || (key ? key.charAt(0).toUpperCase() + key.slice(1) : @json(__('Unknown')));
    }

    function analyticsPlatformBreakdownSection(rows = []) {
        if (!Array.isArray(rows) || rows.length === 0) {
            return '';
        }

        const headers = [
            @json(__('Platform')),
            @json(__('Impressions')),
            @json(__('Reach')),
            @json(__('Views')),
            @json(__('Engagements')),
            @json(__('CTR')),
        ];

        const body = rows.map((row) => {
            const syncing = row.sync_status === 'pending';
            const platform = escapeHtml(analyticsPlatformLabel(row.platform));
            const syncBadge = syncing
                ? `<span class="ml-1.5 inline-flex rounded-full bg-sky-500/10 px-2 py-0.5 text-[10px] font-medium text-sky-700 dark:text-sky-300">${escapeHtml(@json(__('Syncing')))}</span>`
                : '';

            return `
                <tr class="border-t border-heading-foreground/8">
                    <td class="px-3 py-3 text-sm font-medium text-heading-foreground">${platform}${syncBadge}</td>
                    <td class="px-3 py-3 text-sm text-heading-foreground/80">${formatNumber(row.impressions ?? 0)}</td>
                    <td class="px-3 py-3 text-sm text-heading-foreground/80">${formatNumber(row.reach ?? 0)}</td>
                    <td class="px-3 py-3 text-sm text-heading-foreground/80">${formatNumber(row.views ?? 0)}</td>
                    <td class="px-3 py-3 text-sm text-heading-foreground/80">${formatNumber(row.engagement_count ?? 0)}</td>
                    <td class="px-3 py-3 text-sm text-heading-foreground/80">${formatNumber(row.ctr ?? 0)}%</td>
                </tr>
            `;
        }).join('');

        return `
            <div class="mt-6">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h3 class="m-0 text-sm font-semibold text-heading-foreground">@lang('By platform')</h3>
                    <span class="text-xs text-heading-foreground/45">@lang('Per-network breakdown')</span>
                </div>
                <div class="overflow-x-auto rounded-2xl border border-heading-foreground/8">
                    <table class="min-w-full text-left">
                        <thead class="bg-heading-foreground/[0.03]">
                            <tr>
                                ${headers.map((label) => `<th class="px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-heading-foreground/50">${escapeHtml(label)}</th>`).join('')}
                            </tr>
                        </thead>
                        <tbody>${body}</tbody>
                    </table>
                </div>
            </div>
        `;
    }

    function rateLimitView() {
        return `
            <div class="rounded-2xl border border-amber-300/40 bg-amber-50 px-5 py-4 text-amber-950 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-100">
                <div class="mb-1 flex items-center gap-2 font-semibold">
                    <span class="inline-flex size-8 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300">!</span>
                    @lang('Rate limit exceeded')
                </div>
                <p class="mb-0 text-sm opacity-80">@lang('Please try again in a little while.')</p>
            </div>
        `;
    }

    function errorView(msg) {
        return `
            <div class="rounded-2xl border border-red-300/40 bg-red-50 px-5 py-4 text-red-950 dark:border-red-500/20 dark:bg-red-500/10 dark:text-red-100">
                <div class="mb-1 flex items-center gap-2 font-semibold">
                    <span class="inline-flex size-8 items-center justify-center rounded-xl bg-red-500/15 text-red-600 dark:text-red-300">!</span>
                    @lang('Unable to load analytics')
                </div>
                <p class="mb-0 text-sm opacity-80">${escapeHtml(msg)}</p>
            </div>
        `;
    }

    function analyticsIsSyncing(body, metrics) {
        const message = String(body.message || '').toLowerCase();

        return message.includes('sync')
            || body.syncStatus === 'pending'
            || metrics?.sync_status === 'pending'
            || (Array.isArray(body.platformAnalytics) && body.platformAnalytics.some(
                (item) => item?.syncStatus === 'pending'
            ));
    }

    function setAnalyticsPostMeta(meta = {}) {
        const metaEl = document.getElementById('analyticsPostMeta');
        if (!metaEl) return;

        const parts = [meta.platform, meta.content].filter(Boolean);
        metaEl.textContent = parts.join(' · ') || '';
        metaEl.classList.toggle('hidden', parts.length === 0);
    }

    function setAnalyticsFooter(lastUpdated) {
        const footer = document.getElementById('analyticsFooter');
        const label = document.getElementById('analyticsLastUpdated');

        if (!footer || !label) return;

        label.textContent = `${@json(__('Last updated'))}: ${formatDate(lastUpdated)}`;
        footer.classList.remove('hidden');
    }

    function openAnalyticsModal(postId, meta = {}) {
        const content = document.getElementById('analyticsContent');
        const analyticsUrl = @json(route('dashboard.user.social-media.post.analytics', ['post' => '__POST__'])).replace('__POST__', encodeURIComponent(postId));

        setAnalyticsPostMeta(meta);
        content.innerHTML = analyticsLoadingView();
        document.getElementById('analyticsFooter')?.classList.add('hidden');
        showModal();

        fetch(analyticsUrl)
            .then(r => r.json().then(j => ({ ok: r.ok, status: r.status, body: j })))
            .then(({ ok, status, body }) => {
                if (status === 429 || body.status === 'rate_limit') {
                    content.innerHTML = rateLimitView();
                    return;
                }

                if (!ok || body.success === false) {
                    content.innerHTML = errorView(body.message || 'Failed to load analytics.');
                    return;
                }

                const metrics = body.metrics || {};
                const isSyncing = analyticsIsSyncing(body, metrics);

                const heroMetrics = [
                    ['impressions', @json(__('Impressions')), metrics.impressions],
                    ['views', @json(__('Views')), metrics.view_count],
                    ['reach', @json(__('Reach')), metrics.reach],
                    ['engagement', @json(__('Engagement Rate')), metrics.engagement_rate],
                ];

                const insightMetrics = [
                    ['engagements', @json(__('Total Engagements')), metrics.engagement_count],
                    ['ctr', @json(__('Click-through Rate')), metrics.ctr],
                    ['saves', @json(__('Saves')), metrics.save_count],
                ];

                const engagementMetrics = [
                    ['likes', @json(__('Likes')), metrics.like_count],
                    ['comments', @json(__('Comments')), metrics.comment_count],
                    ['shares', @json(__('Shares')), metrics.share_count],
                    ['clicks', @json(__('Clicks')), metrics.clicks],
                    ['saves', @json(__('Saves')), metrics.save_count],
                ];

                const extraMetrics = [
                    ['quotes', @json(__('Quotes')), metrics.quote_count],
                    ['bookmarks', @json(__('Bookmarks')), metrics.bookmark_count],
                ].filter(([, , value]) => Number(value || 0) > 0);

                const maxEngagement = Math.max(
                    1,
                    ...engagementMetrics.map(([, , value]) => Number(value || 0))
                );

                const platformBreakdown = analyticsPlatformBreakdownSection(metrics.platform_breakdown || []);

                const syncingNotice = isSyncing
                    ? `
                        <div class="mb-5 rounded-2xl border border-sky-300/40 bg-sky-50 px-5 py-4 text-sky-950 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-100">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-300">
                                    <span class="size-2 animate-pulse rounded-full bg-current"></span>
                                </span>
                                <div>
                                    <p class="mb-1 font-semibold">@lang('Analytics are still syncing')</p>
                                    <p class="mb-0 text-sm opacity-80">${escapeHtml(body.message || @json(__('Analytics are being synced from the platform. Please try again in a few moments.')))}</p>
                                </div>
                            </div>
                        </div>
                    `
                    : '';

                content.innerHTML = `
                    ${syncingNotice}

                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        ${heroMetrics.map(([key, label, value]) => analyticsHeroCard(key, label, value)).join('')}
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
                        ${insightMetrics.map(([key, label, value]) => analyticsHeroCard(key, label, value)).join('')}
                    </div>

                    <div class="mt-6 mb-3 flex items-center justify-between gap-3">
                        <h3 class="m-0 text-sm font-semibold text-heading-foreground">@lang('Engagement breakdown')</h3>
                        <span class="text-xs text-heading-foreground/45">@lang('Likes, comments, shares, clicks, and saves')</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        ${engagementMetrics.map(([key, label, value]) => analyticsEngagementCard(key, label, value, maxEngagement)).join('')}
                    </div>

                    ${extraMetrics.length > 0 ? `
                        <div class="mt-6 mb-3 flex items-center justify-between gap-3">
                            <h3 class="m-0 text-sm font-semibold text-heading-foreground">@lang('Additional metrics')</h3>
                            <span class="text-xs text-heading-foreground/45">@lang('Platform-specific signals')</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-${Math.min(extraMetrics.length, 4)}">
                            ${extraMetrics.map(([key, label, value]) => analyticsEngagementCard(key, label, value, Math.max(1, ...extraMetrics.map(([, , v]) => Number(v || 0))))).join('')}
                        </div>
                    ` : ''}

                    ${platformBreakdown}
                `;

                setAnalyticsFooter(metrics.last_updated || body.fetched_at || null);
            })
            .catch(() => {
                content.innerHTML = errorView('Network error fetching analytics.');
            });
    }

    // ===== Failed logs modal helpers =====
    function showLogsModal() {
        const modal = document.getElementById('logsModal');
        const card  = document.getElementById('logsCard');
        const back  = document.getElementById('logsBackdrop');

        modal.classList.remove('hidden');
        requestAnimationFrame(() => {
            back.classList.remove('opacity-0');
            back.classList.add('opacity-100');
            card.classList.remove('translate-y-4', 'opacity-0');
            card.classList.add('translate-y-0', 'opacity-100');
        });

        document.addEventListener('keydown', logsEscCloser);
        back.addEventListener('click', closeLogsModal, { once: true });
    }

    function hideLogsModal() {
        const modal = document.getElementById('logsModal');
        const card  = document.getElementById('logsCard');
        const back  = document.getElementById('logsBackdrop');

        back.classList.remove('opacity-100');
        back.classList.add('opacity-0');
        card.classList.add('translate-y-4', 'opacity-0');
        card.classList.remove('translate-y-0', 'opacity-100');

        setTimeout(() => modal.classList.add('hidden'), 180);
        document.removeEventListener('keydown', logsEscCloser);
    }

    function logsEscCloser(e){ if(e.key === 'Escape') closeLogsModal(); }
    function closeLogsModal(){ hideLogsModal(); }

    function renderFormattedLogItem(log) {
        const formatted = log.formatted || {};
        const createdAt = formatDate(log.created_at);
        const title = escapeHtml(formatted.title || @json(__('Publishing failed')));
        const summary = escapeHtml(formatted.summary || @json(__('Something went wrong while publishing your post.')));
        const willRetry = Boolean(formatted.will_retry);
        const platformErrors = Array.isArray(formatted.platform_errors) ? formatted.platform_errors : [];

        const retryNotice = willRetry
            ? `<p class="mt-3 mb-0 text-xs text-blue-700 dark:text-blue-300">${escapeHtml(@json(__('We\'ll automatically retry publishing this post.')))}</p>`
            : '';

        const platformList = platformErrors.length > 1
            ? `<div class="mt-3 space-y-2">
                ${platformErrors.map(item => `
                    <div class="rounded-lg bg-black/5 dark:bg-white/5 p-3">
                        <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-foreground/60">${escapeHtml(item.platform || '')}</p>
                        <p class="mb-0 text-sm leading-relaxed">${escapeHtml(item.message || '')}</p>
                    </div>
                `).join('')}
               </div>`
            : '';

        return `
            <div class="rounded-lg border border-black/5 dark:border-white/10 p-4 bg-black/[0.01] dark:bg-white/[0.02]">
                <div class="flex items-start justify-between gap-3 mb-2">
                    <h3 class="text-sm font-semibold mb-0">${title}</h3>
                    <span class="shrink-0 text-xs text-foreground/60">${createdAt}</span>
                </div>
                <p class="text-sm leading-relaxed text-foreground/80 mb-0">${summary}</p>
                ${platformList}
                ${retryNotice}
            </div>
        `;
    }

    function openLogsModal(postId) {
        const content = document.getElementById('logsContent');
        content.innerHTML = `
            <div class="animate-pulse space-y-2">
                <div class="h-4 w-40 rounded bg-black/10 dark:bg-white/10"></div>
                <div class="h-4 w-full rounded bg-black/10 dark:bg-white/10"></div>
                <div class="h-4 w-3/4 rounded bg-black/10 dark:bg-white/10"></div>
            </div>
        `;

        showLogsModal();

        fetch(`/dashboard/user/social-media/logs/${encodeURIComponent(postId)}`)
            .then(r => r.json().then(j => ({ ok: r.ok, status: r.status, body: j })))
            .then(({ ok, status, body }) => {
                if (!ok || body.success === false) {
                    content.innerHTML = errorView(body.message || 'Failed to load logs.');
                    return;
                }

                const logs = Array.isArray(body.logs) ? body.logs : [];
                if (!logs.length) {
                    content.innerHTML = `
                        <div class="rounded-xl border border-black/5 dark:border-white/10 p-4 bg-black/[0.02] dark:bg-white/[0.03]">
                            <p class="text-sm mb-0">{{ __('No failed logs found for this post.') }}</p>
                        </div>
                    `;
                    return;
                }

                const items = logs.map(log => renderFormattedLogItem(log)).join('');

                content.innerHTML = items;
            })
            .catch(() => {
                content.innerHTML = errorView('Network error fetching logs.');
            });
    }
    </script>
@endpush
