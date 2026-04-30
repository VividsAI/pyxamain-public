<div
    class="flex w-full flex-wrap gap-4"
    id="lqd-prompt-list"
>
    @forelse ($promptData as $prompt)
        <div
            class="relative cursor-pointer rounded-2xl p-4 shadow-[0_2px_5px_rgba(29,39,59,0.05)] transition-all duration-300 hover:-translate-y-1 hover:shadow-lg dark:bg-foreground/[1%] lg:py-6 lg:ps-6"
            style="width: calc(50% - 0.5rem);"
            data-title="{{ str()->lower($prompt->title) }}"
            data-prompt="{{ str()->lower($prompt->prompt) }}"
            data-favorite="{{ $favData->pluck('item_id')->contains($prompt->id) ? 'true' : 'false' }}"
            data-parent-category-id="{{ (string) ($prompt->category?->parent_id ?? '') }}"
            data-child-category-id="{{ (string) ($prompt->category?->id ?? '') }}"
            x-init
            x-show="
                (
                    (searchPromptStr === '' && promptFilter === 'all') ||
                    (
                        ($el.getAttribute('data-title').includes(searchPromptStr) || $el.getAttribute('data-prompt').includes(searchPromptStr)) &&
                        (promptFilter === 'all' || (promptFilter === 'favorite' && $el.getAttribute('data-favorite') === 'true'))
                    )
                ) &&
                (
                    (selectedPromptParentCategory || '') === '' ||
                    (($el.getAttribute('data-parent-category-id') || '') == (selectedPromptParentCategory || ''))
                ) &&
                (
                    (selectedPromptChildCategory || '') === '' ||
                    (($el.getAttribute('data-child-category-id') || '') == (selectedPromptChildCategory || ''))
                )
            "
        >
            <div class="w-full pe-28 md:pe-32">
                <h4 class="mb-3 text-lg font-semibold">
                    {{ $prompt->title }}
                </h4>
                @if ($prompt->category)
                    <p class="mb-2 text-2xs font-semibold text-primary">
                        {{ $prompt->category->parent?->name }} @if ($prompt->category->parent) / @endif {{ $prompt->category->name }}
                    </p>
                @endif
                <p
                    class="text-2xs font-normal leading-5"
                    style="max-height: 120px; overflow-y: auto; overflow-x: hidden;"
                >
                    {{ $prompt->prompt }}
                </p>
            </div>
            <a
                class="absolute inset-0 rounded-2xl"
                href="#"
                @click.prevent="$root.setPrompt($el.parentElement.getAttribute('data-prompt')); $root.promptLibraryShow = false; $root.focusOnPrompt()"
            >
                <span class="sr-only">{{ __('Add the template') }}</span>
            </a>
            <div
                class="absolute end-4 top-3 z-20 flex items-center gap-1"
                x-show="(typeof promptPreviewShow === 'undefined') || !promptPreviewShow"
            >
                <x-button
                    class="lqd-fav-btn z-10 size-9"
                    size="none"
                    variant="ghost-shadow"
                    tag="button"
                    type="button"
                    title="{{ __('Preview prompt') }}"
                    @click.prevent="if (typeof openPromptPreview === 'function') { openPromptPreview({{ \Illuminate\Support\Js::from($prompt->title) }}, {{ \Illuminate\Support\Js::from($prompt->prompt) }}); }"
                >
                    <x-tabler-eye class="size-5" />
                </x-button>

                <x-button
                    class="lqd-fav-btn z-10 size-9"
                    size="none"
                    variant="ghost-shadow"
                    tag="button"
                    type="button"
                    title="{{ __('Copy prompt') }}"
                    @click.prevent="if (typeof copyPromptText === 'function') { copyPromptText({{ \Illuminate\Support\Js::from($prompt->prompt) }}); }"
                >
                    <x-tabler-copy class="size-5" />
                </x-button>

                <x-favorite-button
                    class="z-10 size-9"
                    id="{{ $prompt->id }}"
                    is-favorite="{{ $favData->pluck('item_id')->contains($prompt->id) }}"
                    update-url="/dashboard/user/openai/chat/update-prompt"
                    @click="$el.parentElement.parentElement.setAttribute('data-favorite',  $el.parentElement.parentElement.getAttribute('data-favorite') === 'true' ? 'false' : 'true')"
                />

                @if ($prompt->user_id === auth()->id() || auth()->user()?->isAdmin())
                    <x-trash-button
                        class="z-10 size-9"
                        id="{{ $prompt->id }}"
                        delete-url="/dashboard/user/openai/chat/delete-prompt"
                    />
                @endif
            </div>
        </div>
    @empty
        <h4>{{ __('No Prompts, Please input new one') }}</h4>
    @endforelse

    @if (method_exists($promptData, 'hasPages') && $promptData->hasPages())
        @php
            $prevPage = max(1, $promptData->currentPage() - 1);
            $nextPage = min($promptData->lastPage(), $promptData->currentPage() + 1);
        @endphp
        <div class="lqd-prompt-pagination mt-2 flex w-full items-center justify-end gap-2 border-t border-input-border pt-3">
            <button
                class="inline-flex h-8 items-center justify-center rounded-input border border-input-border bg-background px-3 text-2xs font-medium disabled:cursor-not-allowed disabled:opacity-50"
                type="button"
                x-target="lqd-prompt-list"
                x-on:click="loadPromptLibraryPage({{ $prevPage }})"
                {{ $promptData->onFirstPage() ? 'disabled' : '' }}
            >
                {{ __('Prev') }}
            </button>
            <span class="text-2xs text-muted-foreground">
                {{ __('Page') }} {{ $promptData->currentPage() }} / {{ $promptData->lastPage() }}
            </span>
            <button
                class="inline-flex h-8 items-center justify-center rounded-input border border-input-border bg-background px-3 text-2xs font-medium disabled:cursor-not-allowed disabled:opacity-50"
                type="button"
                x-target="lqd-prompt-list"
                x-on:click="loadPromptLibraryPage({{ $nextPage }})"
                {{ !$promptData->hasMorePages() ? 'disabled' : '' }}
            >
                {{ __('Next') }}
            </button>
        </div>
    @endif
</div>
