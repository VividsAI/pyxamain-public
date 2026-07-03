<div
    class="col-start-1 col-end-1 row-start-1 row-end-1 w-full transition duration-300"
    x-show="currentStep === 6"
    x-transition:enter-start="opacity-0 translate-x-3 blur-sm"
    x-transition:enter-end="opacity-100 translate-x-0 blur-0"
    x-transition:leave-start="opacity-100 translate-x-0 blur-0"
    x-transition:leave-end="opacity-0 -translate-x-3 blur-sm"
    x-cloak
    x-data="{ dropdownOpen: false }"
    @keydown.enter.prevent
>
    <h2 class="mb-8 text-center text-[24px] font-medium leading-[1.2em]">
        <span class="block text-[0.875em] opacity-50">
            @lang('Where would you like to publish this post?')
        </span>
        @lang('Select accounts and name your agent')
    </h2>

    @if ($platforms->isEmpty())
        <div class="mb-6 min-h-[72px] rounded-[10px] bg-foreground/5 px-6 py-[18px] text-center backdrop-blur-xl transition-all">
            <p class="mb-3 text-pretty text-sm font-medium opacity-50">
                @lang('No connected platforms found. Please connect your social media accounts first.')
            </p>
            <x-button
                class="underline"
                variant="link"
                href="{{ route('dashboard.user.social-media.agent.accounts') }}"
            >
                @lang('Connect Platforms')
            </x-button>
        </div>
    @else
        <div class="mb-6">
            <p class="mb-3 text-center text-2xs text-foreground/60" x-show="compatiblePlatforms.length < platforms.length" x-cloak>
                @lang('Showing only accounts that support your selected post type and media settings.')
            </p>

            <div
                class="relative select-none"
                @click.outside="dropdownOpen = false"
            >
                <div
                    class="flex min-h-[72px] flex-wrap items-center gap-3 rounded-[10px] border border-transparent bg-foreground/5 px-4 py-[18px] backdrop-blur-xl transition-all"
                    :class="{ 'rounded-b-none border-foreground/5': dropdownOpen && formData.platform_ids.length < compatiblePlatforms.length }"
                    @click.prevent="dropdownOpen = !dropdownOpen"
                >
                    <p
                        class="m-0 flex min-h-9 items-center"
                        x-show="!formData.platform_ids.length"
                    >
                        @lang('Select platforms')
                    </p>
                    <template
                        x-for="platformId in formData.platform_ids"
                        :key="platformId"
                    >
                        <div
                            class="flex items-center gap-2 rounded-full bg-background px-2.5 py-[9px] text-2xs font-medium transition"
                            x-show="getPlatformById(platformId)"
                            x-transition:enter-start="opacity-0 scale-95 blur-sm"
                            x-transition:enter-end="opacity-100 scale-100 blur-0"
                            x-transition:leave-start="opacity-100 scale-100 blur-0"
                            x-transition:leave-end="opacity-0 scale-95 blur-sm"
                        >
                            <figure class="w-5 transition-all group-hover:scale-125">
                                <img
                                    class="h-auto w-full"
                                    :class="{ 'dark:hidden': getPlatformById(platformId)?.image_dark_version }"
                                    :src="getPlatformById(platformId)?.image"
                                    :alt="getPlatformById(platformId)?.name"
                                />
                                <template x-if="getPlatformById(platformId)?.image_dark_version">
                                    <img
                                        class="hidden h-auto w-full dark:block"
                                        :src="getPlatformById(platformId)?.image_dark_version"
                                        :alt="getPlatformById(platformId)?.name"
                                    />
                                </template>
                            </figure>
                            <span x-text="getPlatformById(platformId)?.credentials?.username ?? '{{ __('Unknown') }}'"></span>
                            <button
                                class="inline-grid size-[17px] place-items-center rounded-full border p-0 transition hover:scale-110 hover:border-red-500 hover:bg-red-500 hover:text-white"
                                type="button"
                                @click.prevent.stop="togglePlatform(platformId)"
                            >
                                <x-tabler-x class="size-2.5" />
                            </button>
                        </div>
                    </template>
                </div>

                <div
                    class="absolute inset-x-0 top-full z-5 flex max-h-60 origin-top flex-wrap gap-3 overflow-y-auto rounded-b-[10px] border border-t-0 border-foreground/5 bg-background/50 p-4 backdrop-blur-xl transition"
                    x-show="dropdownOpen && compatiblePlatforms.length > formData.platform_ids.length"
                    x-transition:enter-start="opacity-0 scale-95 blur-sm"
                    x-transition:enter-end="opacity-100 scale-100 blur-0"
                    x-transition:leave-start="opacity-100 scale-100 blur-0"
                    x-transition:leave-end="opacity-0 scale-95 blur-sm"
                >
                    <template x-for="platform in compatiblePlatforms" :key="platform.id">
                        <div
                            class="flex cursor-pointer items-center gap-2 rounded-full bg-background px-3.5 py-[9px] text-2xs font-medium transition hover:-translate-y-0.5 hover:scale-105 hover:shadow-lg hover:shadow-black/5"
                            @click.prevent="togglePlatform(platform.id)"
                            x-show="!formData.platform_ids.includes(platform.id)"
                        >
                            <figure class="w-5">
                                <img
                                    class="h-auto w-full"
                                    :class="{ 'dark:hidden': platform.image_dark_version }"
                                    :src="platform.image"
                                    :alt="platform.name"
                                />
                                <template x-if="platform.image_dark_version">
                                    <img
                                        class="hidden h-auto w-full dark:block"
                                        :src="platform.image_dark_version"
                                        :alt="platform.name"
                                    />
                                </template>
                            </figure>
                            <span x-text="platform.credentials?.username ?? '{{ __('Unknown') }}'"></span>
                        </div>
                    </template>
                    <p
                        class="m-0 w-full px-2 py-3 text-center text-2xs text-foreground/60"
                        x-show="!compatiblePlatforms.length"
                        x-cloak
                    >
                        <span x-show="formData.publishing_type === 'spotlight' && !connectedPlatformSupportsPublishingType('spotlight')">
                            @lang('Spotlight requires a connected Snapchat account.')
                        </span>
                        <span x-show="formData.publishing_type !== 'spotlight' || connectedPlatformSupportsPublishingType('spotlight')">
                            @lang('No accounts match your media and post type settings.')
                        </span>
                    </p>
                </div>
            </div>
        </div>
    @endif

    <div class="relative flex select-none flex-col gap-2 rounded-[10px] border border-transparent bg-foreground/5 px-6 py-2 backdrop-blur-xl transition-all">
        <label
            class="mb-0 text-2xs font-medium text-foreground/50"
            for="social-media-agent-name"
        >
            @lang('Name of the Agent')
        </label>

        <input
            class="mb-0 border-none bg-transparent bg-none text-xs font-medium text-heading-foreground"
            id="social-media-agent-name"
            type="text"
            x-model="formData.name"
            @keydown.enter.prevent="submitForm"
            required
            placeholder="{{ __('Jetsy') }}"
        >
    </div>

    <div class="mt-2">
        @include('social-media-agent::create.step-error', ['step' => 6])
    </div>

    <x-button
        class="mt-5 w-full bg-gradient-to-r from-gradient-from via-gradient-via to-gradient-to py-[18px] text-xs font-medium leading-none text-primary-foreground disabled:from-foreground/5 disabled:via-foreground/5 disabled:to-foreground/5"
        type="submit"
    >
        @lang('Create Posts')
        <x-tabler-arrow-right class="size-4" />
    </x-button>
</div>
