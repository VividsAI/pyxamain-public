<div x-data="aiImageProGenerationsDropdown">
    <x-dropdown.dropdown class:dropdown-dropdown="w-[min(100%,300px)]">
        <x-slot:trigger
            class="inline-flex items-center gap-1.5 px-0"
            variant="none"
        >
            <span class="relative inline-grid size-[38px] grid-cols-1 place-items-center rounded-button border border-foreground/10 text-base font-medium text-heading-foreground">
                <svg
                    style="stroke-dasharray: 130; stroke-dashoffset: 100;"
                    width="43"
                    height="43"
                    viewBox="0 0 43 43"
                    fill="none"
                    xmlns="http://www.w3.org/2000/svg"
                    @class([
                        'col-start-1 col-end-1 row-start-1 row-end-1 h-full w-full animate-spin',
                        'hidden' => $imageStats['in_progress_count'] === 0,
                    ])
                    :class="{ 'hidden': inProgressCount === 0 }"
                >
                    <circle
                        cx="21.5"
                        cy="21.5"
                        r="20.5"
                        stroke="currentColor"
                        stroke-width="2"
                    />
                </svg>
                <span
                    x-text="inProgressCount >= 100 ? '99+' : inProgressCount"
                    @class([
                        'col-start-1 col-end-1 row-start-1 row-end-1',
                        'hidden' => $imageStats['in_progress_count'] === 0,
                    ])
                    :class="{ 'hidden': inProgressCount === 0 }"
                >
                    {{ $imageStats['in_progress_count'] >= 100 ? '99+' : $imageStats['in_progress_count'] }}
                </span>
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    width="32"
                    height="32"
                    fill="currentColor"
                    viewBox="0 0 256 256"
                    @class([
                        'col-start-1 col-end-1 row-start-1 row-end-1 size-[19px]',
                        'hidden' => $imageStats['in_progress_count'] > 0,
                    ])
                    :class="{ 'hidden': inProgressCount > 0 }"
                >
                    <path
                        d="M208,88H48a16,16,0,0,0-16,16v96a16,16,0,0,0,16,16H208a16,16,0,0,0,16-16V104A16,16,0,0,0,208,88Zm0,112H48V104H208v96ZM48,64a8,8,0,0,1,8-8H200a8,8,0,0,1,0,16H56A8,8,0,0,1,48,64ZM64,32a8,8,0,0,1,8-8H184a8,8,0,0,1,0,16H72A8,8,0,0,1,64,32Z"
                    ></path>
                </svg>
            </span>
            <span
                @class([
                    'hidden' => $imageStats['in_progress_count'] === 0,
                ])
                :class="{ 'hidden': inProgressCount === 0 }"
            >
                {{ __('In progress.') }}
            </span>
        </x-slot:trigger>

        <x-slot:dropdown
            class="w-full max-h-[calc(100vh-var(--header-height,0px)-var(--bottom-menu-height,0px)-var(--body-padding,0px)-1rem)] overflow-y-auto"
        >
            <!-- In Progress Section -->
            <template x-if="inProgressCount > 0">
                <div>
                    <p class="m-0 block border-b px-4 py-3 text-4xs font-medium uppercase tracking-widest text-foreground/50">
                        {{ __('In progress') }}
                    </p>
                    <template
                        x-for="image in inProgressImages"
                        :key="image.id"
                    >
                        <div class="flex items-center gap-3 border-b px-6 py-3.5 last:border-b-0">
                            <div class="lqd-loading-skeleton lqd-is-loading relative size-6 shrink-0 overflow-hidden rounded">
                                <div
                                    class="absolute size-full"
                                    data-lqd-skeleton-el
                                ></div>
                            </div>
                            <p
                                class="m-0 w-full truncate text-2xs font-medium"
                                :title="image.prompt"
                                x-text="image.prompt"
                            ></p>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Recent completed (latest 5 from DB) -->
            <template x-if="recentCompletedImages.length > 0">
                <div :class="{ 'border-t': inProgressCount > 0 }">
                    <p class="m-0 block border-b px-4 py-3 text-4xs font-medium uppercase tracking-widest text-foreground/50">
                        {{ __('Generated Images') }}
                        <span class="normal-case tracking-normal text-foreground/40">({{ __('latest') }} <span x-text="recentLimit"></span>)</span>
                    </p>
                    <template x-for="image in recentCompletedImages" :key="'completed-' + image.id">
                        <div
                            class="image-result flex w-full cursor-pointer items-center gap-3 border-b px-6 py-3.5 transition last:border-b-0 hover:bg-foreground/5"
                            data-id-prefix="topnav"
                            :data-id="`topnav-${image.id}-0`"
                            :data-payload="JSON.stringify({ ...image, url: image.url, output: image.url, title: image.prompt, input: image.prompt, prompt: image.prompt })"
                            @click="openImageModal(image); toggle('collapse')"
                        >
                            <img
                                class="size-6 shrink-0 rounded object-cover"
                                src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0iI2UwZTBlMCI+PHJlY3Qgd2lkdGg9IjI0IiBoZWlnaHQ9IjI0IiByeD0iNCIvPjwvc3ZnPg=="
                                :data-src="image.thumbnail || image.url"
                                :alt="image.prompt"
                                x-intersect:enter.once="if ($el.dataset.src) { $el.src = $el.dataset.src }"
                            >
                            <p
                                class="m-0 truncate text-2xs font-medium"
                                :title="image.prompt"
                                x-text="image.prompt"
                            ></p>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Recent failed (latest 5 from DB) -->
            <template x-if="recentFailedImages.length > 0">
                <div :class="{ 'border-t': inProgressCount > 0 || recentCompletedImages.length > 0 }">
                    <p class="m-0 block border-b px-4 py-3 text-4xs font-medium uppercase tracking-widest text-foreground/50">
                        {{ __('Failed') }}
                        <span class="normal-case tracking-normal text-foreground/40">({{ __('latest') }} <span x-text="recentLimit"></span>)</span>
                    </p>
                    <template x-for="image in recentFailedImages" :key="'failed-' + image.id">
                        <div class="flex items-start gap-3 border-b px-6 py-3.5 last:border-b-0">
                            <div class="mt-0.5 inline-grid size-6 shrink-0 place-items-center rounded bg-red-500/10 text-red-700 dark:text-red-300">
                                <x-tabler-alert-circle class="size-4" />
                            </div>
                            <div class="min-w-0">
                                <p class="m-0 w-full truncate text-2xs font-medium" :title="image.prompt" x-text="image.prompt"></p>
                                <p class="mt-1 mb-0 text-3xs text-foreground/70 line-clamp-2" x-text="image.error_message || image.metadata?.error || failedFallback"></p>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="inProgressCount === 0 && recentCompletedImages.length === 0 && recentFailedImages.length === 0">
                <x-empty-state
                    class="p-5"
                    icon="tabler-photo-off"
                    title="{{ __('No images yet') }}"
                    description="{{ __('Your generations will appear here') }}"
                />
            </template>
        </x-slot:dropdown>
    </x-dropdown.dropdown>
</div>

@pushOnce('script')
    <script>
        (() => {
            document.addEventListener('alpine:init', () => {
                Alpine.data('aiImageProGenerationsDropdown', () => ({
                    inProgressCount: {{ $imageStats['in_progress_count'] ?? 0 }},
                    inProgressImages: @json($imageStats['in_progress_images'] ?? []),
                    recentCompletedImages: @json($imageStats['completed_images'] ?? []),
                    recentFailedImages: @json($imageStats['failed_images'] ?? []),
                    recentLimit: {{ $imageStats['recent_limit'] ?? 5 }},
                    failedFallback: @json(__('Generation failed')),
                    pollingInterval: null,
                    lastCompletedCount: {{ $imageStats['completed_count'] ?? 0 }},
                    lastFailedCount: {{ $imageStats['failed_count'] ?? 0 }},

                    init() {
                        this.startPolling();

                        // Listen for new image generation requests
                        window.addEventListener('ai-image-generation-started', (event) => {
                            this.onGenerationStarted(event.detail);
                        });
                    },

                    onGenerationStarted(detail) {
                        // Immediately increment in-progress count for instant feedback
                        this.inProgressCount++;

                        // Fetch fresh stats after a short delay
                        setTimeout(() => {
                            this.fetchImageStats();
                        }, 1000);

                        // Ensure polling is running
                        this.startPolling();
                    },

                    startPolling() {
                        // Clear any existing interval first
                        if (this.pollingInterval) {
                            clearInterval(this.pollingInterval);
                        }

                        if (this.inProgressCount > 0) {
                            this.pollingInterval = setInterval(() => {
                                this.fetchImageStats();
                            }, 10000);
                        }
                    },

                    stopPolling() {
                        if (this.pollingInterval) {
                            clearInterval(this.pollingInterval);
                            this.pollingInterval = null;
                        }
                    },

                    async fetchImageStats() {
                        try {
                            const response = await fetch('{{ route('ai-image-pro.stats') }}');
                            const data = await response.json();

                            const hadInProgress = this.inProgressCount > 0;
                            const previousInProgressCount = this.inProgressCount;
                            const completedCount = data.completed_count || 0;
                            const failedCount = data.failed_count || 0;

                            this.inProgressCount = data.in_progress_count;
                            this.inProgressImages = data.in_progress_images || [];
                            this.recentCompletedImages = data.completed_images || [];
                            this.recentFailedImages = data.failed_images || [];
                            if (typeof data.recent_limit === 'number') {
                                this.recentLimit = data.recent_limit;
                            }

                            if (typeof data.user_image_credits === 'number') {
                                window.dispatchEvent(new CustomEvent('ai-image-credits-updated', {
                                    detail: { credits: data.user_image_credits }
                                }));
                            }

                            const shouldRefreshCreations = (
                                (hadInProgress && this.inProgressCount < previousInProgressCount)
                                || completedCount > this.lastCompletedCount
                                || failedCount !== this.lastFailedCount
                            );

                            if (shouldRefreshCreations) {
                                this.lastCompletedCount = completedCount;
                                this.lastFailedCount = failedCount;
                                this.refreshDashboard();
                            }

                            if (this.inProgressCount > 0) {
                                this.startPolling();
                            } else {
                                this.stopPolling();
                            }
                        } catch (error) {
                            console.error('Error fetching image stats:', error);
                        }
                    },

                    refreshDashboard() {
                        window.dispatchEvent(new CustomEvent('ai-images-completed'));
                    },

                    openImageModal(image) {
                        if (!image?.url) {
                            return;
                        }

                        const imageData = {
                            id: image.id,
                            url: image.url,
                            output: image.url,
                            title: image.prompt,
                            input: image.prompt,
                            prompt: image.prompt,
                        };

                        const parentEl = document.querySelector('.lqd-adv-img-editor');
                        if (parentEl?._x_dataStack?.[0]?.setActiveModal) {
                            parentEl._x_dataStack[0].setActiveModal(imageData, `topnav-${image.id}-0`);
                        }
                    },
                }))
            })
        })();
    </script>
@endPushOnce
