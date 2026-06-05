@php
    $community_enabled = $community_enabled ?? false;
@endphp

@push('css')
    <style>
        .lqd-modal-img .lqd-modal-img-actions {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            padding-top: 1rem;
        }

        .lqd-modal-img .lqd-modal-img-action-btn {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            min-height: 2rem;
            width: 100%;
            background-color: #36454f !important;
            color: #fff !important;
            border-radius: 9999px;
            border: none;
            font-size: 0.75rem;
            font-weight: 500;
            line-height: 1.2;
            padding: 0.5rem 1rem !important;
            text-align: center;
            white-space: normal;
            box-shadow: none;
        }

        .lqd-modal-img .lqd-modal-img-action-row .lqd-modal-img-action-btn {
            font-size: 0.6875rem;
            padding: 0.5rem 0.625rem !important;
            white-space: nowrap;
        }

        .lqd-modal-img .lqd-modal-img-action-btn:hover,
        .lqd-modal-img .lqd-modal-img-action-btn:focus-visible {
            background-color: #4a5864 !important;
            color: #fff !important;
            transform: translateY(0) !important;
            box-shadow: none !important;
        }

        .lqd-modal-img .lqd-modal-img-action-btn--danger {
            background-color: transparent !important;
            color: #ef4444 !important;
            border: 1px solid rgb(239 68 68 / 0.35) !important;
        }

        .lqd-modal-img .lqd-modal-img-action-btn--danger:hover,
        .lqd-modal-img .lqd-modal-img-action-btn--danger:focus-visible {
            background-color: rgb(239 68 68 / 0.08) !important;
            color: #ef4444 !important;
        }

        .lqd-modal-img .lqd-modal-img-action-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.5rem;
        }
    </style>
@endpush

<template x-teleport="body">
    <div
        class="lqd-modal-img group/modal invisible fixed start-0 top-0 z-[999] grid h-screen w-screen place-items-center px-5 opacity-0 [&.is-active]:visible [&.is-active]:opacity-100"
        :class="{ 'is-active': modalShow }"
        @keyup.escape.window="modalShow = false"
        @keydown.left.window="if (modalShow) prevImageModal()"
        @keydown.right.window="if (modalShow) nextImageModal()"
    >
        <div
            class="lqd-modal-img-backdrop absolute start-0 top-0 z-0 h-screen w-screen bg-black/50 opacity-0 backdrop-blur transition-opacity group-[&.is-active]/modal:opacity-100"
            @click="modalShow = false"
        ></div>

        <div class="lqd-modal-img-content-wrap relative z-10 w-[min(1230px,calc(100%-4rem))]">
            {{-- Close button --}}
            <a
                class="absolute -end-4 -top-4 z-10 flex size-9 items-center justify-center rounded-full bg-background text-inherit shadow-sm transition-all hover:bg-red-500 hover:text-white lg:-end-12 lg:top-0"
                @click.prevent="modalShow = false"
                href="#"
            >
                <x-tabler-x class="size-4" />
            </a>

            <div
                class="lqd-modal-img-content relative flex h-full max-h-[calc(100vh-50px)] scale-[0.985] flex-wrap justify-between overflow-y-auto overscroll-contain rounded-xl bg-background opacity-0 shadow-2xl transition-all group-[&.is-active]/modal:translate-y-0 group-[&.is-active]/modal:scale-100 group-[&.is-active]/modal:opacity-100 md:h-[min(90vh,850px)] md:flex-nowrap">

                {{-- Image Section --}}
                <div class="lqd-modal-fig relative flex min-h-px w-full items-center justify-center border-b p-6 md:w-1/2 md:border-b-0 md:border-e lg:sticky lg:top-0 lg:h-full lg:w-8/12">
                    <div
                        class="absolute inset-6 grid place-items-center rounded bg-foreground/[0.04]"
                        x-show="modalImageLoading"
                    >
                        <div class="size-10 animate-spin rounded-full border-2 border-foreground/20 border-t-foreground/70"></div>
                    </div>

                    <div
                        class="relative flex w-full max-w-full items-center justify-center"
                        :style="modalImageFrameStyle"
                    >
                        <img
                            class="lqd-modal-img h-full w-full rounded object-cover"
                            :src="modalImageSrc"
                            :alt="activeModal?.title || activeModal?.input"
                            x-show="!modalImageLoading && modalImageSrc"
                        />
                    </div>
                </div>

                {{-- Details Sidebar --}}
                <div class="w-full p-6 md:w-1/2 md:px-10 lg:w-4/12 lg:py-7">
                    {{-- Header with User Info --}}
                    <button
                        @class([
                            'mb-4 flex items-center gap-2',
                            'cursor-pointer' => $community_enabled,
                            'cursor-default' => !$community_enabled,
                        ])
                        @if ($community_enabled) @click.prevent="viewUserGallery(activeModal?.user?.id)" @endif
                        type="button"
                        title="{{ __('View user gallery') }}"
                    >
                        <span class="flex size-5 shrink-0 overflow-hidden rounded-full">
                            <template x-if="activeModal?.user && activeModal.user.avatar">
                                <img
                                    class="size-full object-cover"
                                    :src="activeModal.user.avatar"
                                    alt=""
                                >
                            </template>
                            <template x-if="!activeModal?.user || !activeModal.user.avatar">
                                <span
                                    class="inline-grid size-full place-items-center bg-foreground/10 text-3xs font-semibold text-foreground"
                                    x-text="activeModal?.user?.initial || 'U'"
                                ></span>
                            </template>
                        </span>
                        <span
                            class="m-0 min-w-0 flex-1 truncate text-3xs font-medium text-foreground/70"
                            x-text="activeModal?.user?.name || '{{ __('Anonymous') }}'"
                        ></span>
                    </button>

                    <p
                        class="text-2xs leading-[1.4em] text-foreground/70"
                        x-text="activeModal?.input ?? activeModal?.prompt"
                        x-show="activeModal?.input || activeModal?.prompt"
                    ></p>

                    {{-- Action Buttons Row --}}
                    <div class="-ms-2 flex items-center gap-2">
                        <x-button
                            class="size-8 p-0"
                            @click.prevent.stop="toggleFavorite(activeModal?.id)"
                            variant="ghost"
                            size="none"
                            href="#"
                        >
                            <x-tabler-bookmark
                                class="size-[18px]"
                                ::fill="isFavorite(activeModal?.id) ? 'currentColor' : 'none'"
                            />
                        </x-button>

                        <x-button
                            class="size-8 p-0"
                            @click.prevent.stop="toggleLike(activeModal?.id)"
                            variant="ghost"
                            size="none"
                            href="#"
                        >
                            <x-tabler-thumb-up
                                class="size-[18px]"
                                ::fill="isLiked(activeModal?.id) ? 'currentColor' : 'none'"
                            />
                        </x-button>

                    </div>

                    @php
                        $modalActionBtnClass = 'lqd-modal-img-action-btn';
                    @endphp

                    <div class="lqd-modal-img-actions">
                        <div class="lqd-modal-img-action-row">
                            <x-button
                                class="{{ $modalActionBtnClass }}"
                                variant="none"
                                hover-variant="none"
                                size="none"
                                href="#"
                                @click.prevent="downloadImage(activeModal)"
                            >
                                {{ __('Download') }}
                            </x-button>
                            <x-button
                                class="{{ $modalActionBtnClass }}"
                                variant="none"
                                hover-variant="none"
                                @click.prevent="shareImage(activeModal?.id, activeModal)"
                                size="none"
                                href="#"
                            >
                                {{ __('Share') }}
                            </x-button>
                        </div>

                        <x-button
                            class="{{ $modalActionBtnClass }}"
                            variant="none"
                            hover-variant="none"
                            @click.prevent="publishImage(activeModal?.id)"
                            size="none"
                            href="#"
                            x-show="activeModal?.can_publish"
                            x-cloak
                        >
                            {{ __('Post To Community') }}
                        </x-button>

                        <x-button
                            class="{{ $modalActionBtnClass }}"
                            href="#"
                            variant="none"
                            hover-variant="none"
                            size="none"
                            @click.prevent="editWithAssistant(activeModal)"
                        >
                            {{ __('Open With AI Assistant') }}
                        </x-button>

                        <x-button
                            class="{{ $modalActionBtnClass }}"
                            href="#"
                            variant="none"
                            hover-variant="none"
                            size="none"
                            @click.prevent="openWithCreativeSuite(activeModal)"
                        >
                            {{ __('EDIT With Creative Suite') }}
                        </x-button>

                        <x-button
                            class="{{ $modalActionBtnClass }} lqd-modal-img-action-btn--danger"
                            href="#"
                            variant="none"
                            hover-variant="none"
                            size="none"
                            @click.prevent="deleteGeneratedImage(activeModal?.id)"
                            x-show="activeModal?.can_publish"
                            x-cloak
                        >
                            {{ __('Delete') }}
                        </x-button>
                    </div>

                    {{-- Metadata --}}
                    <div class="mt-10 space-y-3.5">
                        <div class="flex w-full items-center justify-between gap-1 py-1.5 text-2xs font-medium">
                            <p class="mb-0">
                                @lang('Date')
                            </p>
                            <p
                                class="mb-0 opacity-50"
                                x-text="activeModal?.date || activeModal?.format_date || activeModal?.formatted_date || '{{ __('None') }}'"
                            ></p>
                        </div>

                        <div
                            class="flex w-full items-center justify-between gap-1 py-1.5 text-2xs font-medium"
                            x-show="activeModal?.ratio || activeModal?.size"
                        >
                            <p class="mb-0">
                                @lang('Ratio')
                            </p>
                            <p
                                class="mb-0 opacity-50"
                                x-text="activeModal?.ratio || activeModal?.size || '{{ __('None') }}'"
                            ></p>
                        </div>

                        <div
                            class="flex w-full items-center justify-between gap-1 py-1.5 text-2xs font-medium"
                            x-show="activeModal?.credits"
                        >
                            <p class="mb-0">
                                @lang('Credit')
                            </p>
                            <p
                                class="mb-0 opacity-50"
                                x-text="activeModal?.credits || '{{ __('None') }}'"
                            ></p>
                        </div>

                        <div
                            class="flex w-full items-center justify-between gap-1 py-1.5 text-2xs font-medium"
                            x-show="activeModal?.model || activeModal?.response"
                        >
                            <p class="mb-0">
                                @lang('AI Model')
                            </p>
                            <p
                                class="mb-0 opacity-50"
                                x-text="activeModal?.model || activeModal?.response || '{{ __('None') }}'"
                            ></p>
                        </div>

                        <div
                            class="flex w-full items-center justify-between gap-1 py-1.5 text-2xs font-medium"
                            x-show="activeModal?.style || activeModal?.image_style"
                        >
                            <p class="mb-0">
                                @lang('Art Style')
                            </p>
                            <p
                                class="mb-0 opacity-50"
                                x-text="activeModal?.style || activeModal?.image_style || '{{ __('None') }}'"
                            ></p>
                        </div>
                    </div>

                    {{-- Tags --}}
                    <div
                        class="border-t border-border/50 pt-4"
                        x-show="activeModal?.tags && activeModal.tags.length > 0"
                    >
                        <h4 class="mb-3 text-sm font-medium text-foreground/70">{{ __('Tags') }}</h4>
                        <div class="flex flex-wrap gap-2">
                            <template
                                x-for="tag in activeModal?.tags || []"
                                :key="tag"
                            >
                                <span
                                    class="rounded-lg bg-foreground/5 px-3 py-1.5 text-xs font-medium text-foreground/70"
                                    x-text="tag"
                                ></span>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Prev/Next Navigation Buttons --}}
            <a
                class="absolute -start-2 top-[20vh] z-10 inline-flex size-9 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:scale-110 hover:bg-primary hover:text-primary-foreground md:top-1/2 md:-translate-y-1/2 lg:-start-4"
                href="#"
                @click.prevent="prevImageModal()"
            >
                <x-tabler-chevron-left class="size-5" />
            </a>
            <a
                class="absolute -end-2 top-[20vh] z-10 inline-flex size-9 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:scale-110 hover:bg-primary hover:text-primary-foreground md:top-1/2 md:-translate-y-1/2 lg:-end-4"
                href="#"
                @click.prevent="nextImageModal()"
            >
                <x-tabler-chevron-right class="size-5" />
            </a>
        </div>
    </div>
</template>
