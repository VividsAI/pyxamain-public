@php
    $promptParentCategories = collect();
    $promptChildCategories = collect();
    $isSingleColumnPromptLibraryRoute = request()->is('dashboard/user/openai/chat/pro/chat')
        || request()->is('dashboard/user/ai-video-pro')
        || request()->is('dashboard/user/openai/generator/ai_image_generator');
    $promptListContainerClass = $isSingleColumnPromptLibraryRoute
        ? 'grid grid-cols-1 gap-4'
        : 'grid grid-cols-1 gap-4 md:grid-cols-2';

    if (\Illuminate\Support\Facades\Schema::hasTable('prompt_categories')) {
        $promptParentCategories = \App\Models\PromptCategory::query()
            ->whereNull('parent_id')
            ->orderBy('name')
            ->get();

        $promptChildCategories = \App\Models\PromptCategory::query()
            ->whereNotNull('parent_id')
            ->where(function ($query) {
                $query->whereNull('user_id')
                    ->orWhere('user_id', auth()->id());
            })
            ->orderBy('name')
            ->get();
    }
@endphp

<script>
    window.__initPromptLibraryScope = window.__initPromptLibraryScope || function (scope) {
        if (!scope || typeof scope !== 'object') return;

        if (typeof scope.selectedPromptParentCategory === 'undefined') scope.selectedPromptParentCategory = '';
        if (typeof scope.selectedPromptChildCategory === 'undefined') scope.selectedPromptChildCategory = '';
        if (typeof scope.promptLibraryPerPage === 'undefined') scope.promptLibraryPerPage = 12;
        if (typeof scope.promptFilter === 'undefined') scope.promptFilter = 'all';
        if (typeof scope.searchPromptStr === 'undefined') scope.searchPromptStr = '';
        if (typeof scope.promptPreviewShow === 'undefined') scope.promptPreviewShow = false;
        if (typeof scope.promptPreviewTitle === 'undefined') scope.promptPreviewTitle = '';
        if (typeof scope.promptPreviewText === 'undefined') scope.promptPreviewText = '';

        if (typeof scope.loadPromptLibraryPage !== 'function') {
            scope.loadPromptLibraryPage = function (page = 1) {
                const params = new URLSearchParams({
                    page: String(page),
                    per_page: String(scope.promptLibraryPerPage || 12),
                });
                const search = (scope.searchPromptStr || '').trim();
                if (search !== '') params.set('search', search);
                if (scope.promptFilter === 'favorite') params.set('favorite', '1');
                if ((scope.selectedPromptParentCategory || '') !== '') params.set('parent_id', scope.selectedPromptParentCategory || '');
                if ((scope.selectedPromptChildCategory || '') !== '') params.set('child_id', scope.selectedPromptChildCategory || '');
                const url = '{{ route('dashboard.user.openai.chat.prompts') }}?' + params.toString();
                return fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                }).then((response) => response.text()).then((html) => {
                    const target = document.getElementById('lqd-prompt-list');
                    if (target) target.innerHTML = html;
                    return html;
                });
            };
        }

        if (typeof scope.togglePromptFavoriteFilter !== 'function') {
            scope.togglePromptFavoriteFilter = function () {
                scope.promptFilter = scope.promptFilter === 'favorite' ? 'all' : 'favorite';
                scope.loadPromptLibraryPage(1);
            };
        }
        if (typeof scope.applyPromptParentFilter !== 'function') {
            scope.applyPromptParentFilter = function (parentId = '') {
                scope.selectedPromptParentCategory = parentId;
                scope.selectedPromptChildCategory = '';
                scope.promptFilter = 'all';
                scope.searchPromptStr = '';
                const searchInput = document.getElementById('search_str');
                if (searchInput) searchInput.value = '';
                scope.loadPromptLibraryPage(1);
            };
        }
        if (typeof scope.applyPromptChildFilter !== 'function') {
            scope.applyPromptChildFilter = function (childId = '') {
                scope.selectedPromptChildCategory = childId;
                scope.loadPromptLibraryPage(1);
            };
        }
        if (typeof scope.handlePromptSearchInput !== 'function') {
            scope.handlePromptSearchInput = function () {
                scope.loadPromptLibraryPage(1);
            };
        }
        if (typeof scope.resetPromptFilters !== 'function') {
            scope.resetPromptFilters = function () {
                scope.selectedPromptParentCategory = '';
                scope.selectedPromptChildCategory = '';
                scope.promptFilter = 'all';
                scope.searchPromptStr = '';
                const searchInput = document.getElementById('search_str');
                if (searchInput) searchInput.value = '';
                scope.loadPromptLibraryPage(1);
            };
        }
        if (typeof scope.openPromptPreview !== 'function') {
            scope.openPromptPreview = function (title = '', text = '') {
                scope.promptPreviewTitle = title || '';
                scope.promptPreviewText = text || '';
                scope.promptPreviewShow = true;
            };
        }
        if (typeof scope.copyPromptText !== 'function') {
            scope.copyPromptText = async function (text = '') {
                const value = (text || '').toString();
                if (!value) return;
                try {
                    if (navigator.clipboard && window.isSecureContext) {
                        await navigator.clipboard.writeText(value);
                    } else {
                        const textarea = document.createElement('textarea');
                        textarea.value = value;
                        textarea.setAttribute('readonly', '');
                        textarea.style.position = 'absolute';
                        textarea.style.left = '-9999px';
                        document.body.appendChild(textarea);
                        textarea.select();
                        document.execCommand('copy');
                        textarea.remove();
                    }
                    window.toastr?.success?.('{{ __('Copied to clipboard') }}');
                } catch (e) {
                    window.toastr?.error?.('{{ __('Unable to copy prompt') }}');
                }
            };
        }
        if (typeof scope.setPrompt !== 'function') {
            scope.setPrompt = function (prompt = '') {
                const value = (prompt || '').toString();
                const target = document.querySelector('#photo-studio-form textarea[name], textarea[name=prompt], #prompt');
                if (!target) return;
                target.value = value;
                target.dispatchEvent(new Event('input', { bubbles: true }));
            };
        }
        if (typeof scope.focusOnPrompt !== 'function') {
            scope.focusOnPrompt = function () {
                const target = document.querySelector('#photo-studio-form textarea[name], textarea[name=prompt], #prompt');
                if (target && typeof target.focus === 'function') target.focus();
            };
        }
    };
</script>

<template
    x-show="promptLibraryShow"
    x-teleport="body"
>
    <div
        class="lqd-modal-modal invisible fixed start-0 top-0 z-[100] flex h-screen w-screen items-center justify-center overflow-hidden overscroll-contain opacity-0 transition-opacity"
        :class="{ 'opacity-0 invisible': !promptLibraryShow }"
        @keyup.escape="promptLibraryShow = false"
    >
        <div
            class="lqd-modal-backdrop fixed inset-0 bg-black/5 backdrop-blur-sm"
            @click="promptLibraryShow = false"
        ></div>

        <div class="container max-w-[1025px]">
            <div
                class="lqd-modal-content relative z-50 max-h-[95vh] min-h-[550px] min-w-[min(calc(100%-2rem),1025px)] overflow-y-auto overscroll-contain rounded-xl bg-background shadow-2xl shadow-black/10">
                <div
                    class="lqd-modal-body p-4"
                    x-trap.inert="promptLibraryShow"
                    x-init="window.__initPromptLibraryScope && window.__initPromptLibraryScope($data)"
                >
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-6 rounded-xl border p-4">
                        <h4 class="m-0">
                            {{ __('Prompt Library') }}
                        </h4>

                        <div class="flex flex-wrap items-center gap-2">
                            <x-modal
                                class:modal-backdrop="backdrop-blur-none bg-foreground/15"
                                type="inline"
                                anchor="end"
                            >
                                <x-slot:trigger
                                    class="gap-1 font-bold text-primary"
                                    variant="link"
                                    disable-modal="{{ $app_is_demo }}"
                                    disable-modal-message="{{ __('This feature is disabled in Demo version.') }}"
                                >
                                    {{ __('Add') }}
                                    <x-tabler-plus class="size-3" stroke-width="3" />
                                </x-slot:trigger>

                                <x-slot:modal>
                                    <form
                                        class="flex flex-col gap-4"
                                        action='/dashboard/user/openai/chat/add-prompt'
                                        method="POST"
                                        x-init
                                        x-target="lqd-prompt-list"
                                        @submit="modalOpen = false;"
                                    >
                                        @csrf
                                        <x-forms.input name="title" size="lg" placeholder="{{ __('Add Title') }}" />
                                        <x-forms.input name="prompt" type="textarea" rows=6 placeholder="{{ __('Add custom prompt') }}" />
                                        <x-forms.input id="prompt_parent_category" type="select" size="lg" label="{{ __('Main category') }}">
                                            <option value="">{{ __('Select main category') }}</option>
                                            @foreach ($promptParentCategories as $parentCategory)
                                                <option value="{{ $parentCategory->id }}">{{ $parentCategory->name }}</option>
                                            @endforeach
                                        </x-forms.input>
                                        <x-forms.input id="prompt_category_id" name="category_id" type="select" size="lg" label="{{ __('Sub category') }}">
                                            <option value="">{{ __('Select sub category') }}</option>
                                            @foreach ($promptChildCategories as $childCategory)
                                                <option value="{{ $childCategory->id }}" data-parent-id="{{ $childCategory->parent_id }}">
                                                    {{ $childCategory->name }}
                                                </option>
                                            @endforeach
                                        </x-forms.input>
                                        @if (auth()->user()?->isAdmin())
                                            <x-forms.input
                                                class:container="mb-2"
                                                id="show_for_all"
                                                name="show_for_all"
                                                type="checkbox"
                                                label="{{ __('Show this prompt for all users') }}"
                                                switcher
                                            />
                                        @endif
                                        <div class="flex gap-4 border-t pt-3 text-end">
                                            <x-button class="grow basis-1/2" @click.prevent="modalOpen = false" variant="outline">
                                                {{ __('Cancel') }}
                                            </x-button>
                                            <x-button class="grow basis-1/2" tag="button" type="submit">
                                                {{ __('Add') }}
                                            </x-button>
                                        </div>
                                    </form>

                                    <script>
                                        (() => {
                                            const parentSelect = document.getElementById('prompt_parent_category');
                                            const childSelect = document.getElementById('prompt_category_id');
                                            if (!parentSelect || !childSelect) return;
                                            const allChildOptions = Array.from(childSelect.querySelectorAll('option[data-parent-id]'));
                                            const filterChildCategories = () => {
                                                const parentId = parentSelect.value;
                                                childSelect.value = '';
                                                allChildOptions.forEach(option => {
                                                    option.hidden = parentId !== '' && option.getAttribute('data-parent-id') !== parentId;
                                                });
                                            };
                                            parentSelect.addEventListener('change', filterChildCategories);
                                            filterChildCategories();
                                        })();
                                    </script>
                                </x-slot:modal>
                            </x-modal>

                            <x-modal class:modal-backdrop="backdrop-blur-none bg-foreground/15" type="inline" anchor="end">
                                <x-slot:trigger class="gap-1 font-bold text-primary" variant="link">
                                    {{ __('Sub category') }}
                                </x-slot:trigger>
                                <x-slot:modal>
                                    <form class="flex flex-col gap-3" action="/dashboard/user/openai/chat/prompt-categories/child" method="POST">
                                        @csrf
                                        <x-forms.input name="parent_id" type="select" size="lg" label="{{ __('Select main category') }}">
                                            <option value="">{{ __('Select main category') }}</option>
                                            @foreach ($promptParentCategories as $parentCategory)
                                                <option value="{{ $parentCategory->id }}">{{ $parentCategory->name }}</option>
                                            @endforeach
                                        </x-forms.input>
                                        <x-forms.input name="name" size="lg" placeholder="{{ __('Sub category name') }}" />
                                        @if (auth()->user()?->isAdmin())
                                            <x-forms.input
                                                class:container="mb-0"
                                                name="shared_with_all"
                                                type="checkbox"
                                                value="1"
                                                label="{{ __('Show this sub category to all users') }}"
                                                switcher
                                            />
                                        @endif
                                        <x-button tag="button" type="submit">{{ __('Add sub category') }}</x-button>
                                    </form>
                                </x-slot:modal>
                            </x-modal>

                            @if (auth()->user()?->isAdmin())
                                <x-modal class:modal-backdrop="backdrop-blur-none bg-foreground/15" type="inline" anchor="end">
                                    <x-slot:trigger class="gap-1 font-bold text-primary" variant="link">
                                        {{ __('Main category') }}
                                    </x-slot:trigger>
                                    <x-slot:modal>
                                        <form class="flex flex-col gap-3" action="/dashboard/user/openai/chat/prompt-categories/parent" method="POST">
                                            @csrf
                                            <x-forms.input
                                                name="name"
                                                size="lg"
                                                label="{{ __('Main category name') }}"
                                                placeholder="{{ __('Name') }}"
                                            />
                                            <x-button tag="button" type="submit">{{ __('Add main category') }}</x-button>
                                        </form>
                                    </x-slot:modal>
                                </x-modal>

                                <x-modal class:modal-backdrop="backdrop-blur-none bg-foreground/15" type="inline" anchor="end">
                                    <x-slot:trigger class="gap-1 font-bold text-primary" variant="link">
                                        {{ __('CSV Import') }}
                                    </x-slot:trigger>
                                    <x-slot:modal>
                                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                            <x-button
                                                tag="a"
                                                href="/dashboard/user/openai/chat/prompt-import-csv-template"
                                                variant="ghost"
                                                class="rounded-full border border-input-border px-3 py-1 text-3xs font-semibold"
                                            >
                                                {{ __('Download Sample CSV') }}
                                            </x-button>
                                        </div>
                                        <form class="flex flex-col gap-3" action="/dashboard/user/openai/chat/prompt-import-csv" enctype="multipart/form-data" method="POST">
                                            @csrf
                                            <x-forms.input id="csv_file" name="csv_file" type="file" accept=".csv,text/csv" />
                                            <x-button tag="button" type="submit">{{ __('Import CSV') }}</x-button>
                                        </form>
                                    </x-slot:modal>
                                </x-modal>
                            @endif
                        </div>
                    </div>

                    <div class="mb-4 rounded-2xl border border-input-border bg-background p-4">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <p class="m-0 text-2xs font-semibold uppercase tracking-wide text-muted-foreground">
                                {{ __('Filters') }}
                            </p>
                            <div class="flex items-center gap-2">
                                <x-button
                                    class="inline-flex rounded-full border border-input-border px-3 py-1.5 text-2xs font-semibold leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:border-secondary [&.active]:bg-secondary [&.active]:text-secondary-foreground"
                                    tag="button"
                                    type="button"
                                    variant="ghost"
                                    ::class="promptFilter === 'favorite' && 'active'"
                                    @click="togglePromptFavoriteFilter()"
                                >
                                    {{ __('Favorite') }}
                                </x-button>
                                <div class="relative w-full min-w-[220px] lg:w-56">
                                    <x-forms.input
                                        class="navbar-search-input rounded-full bg-clay ps-11 placeholder:text-heading-foreground"
                                        id="search_str"
                                        type="search"
                                        placeholder="{{ __('Search') }}"
                                        aria-label="{{ __('Search in website') }}"
                                        x-model="searchPromptStr"
                                        ::bind="searchPromptStr"
                                        x-on:input.debounce.300ms="handlePromptSearchInput()"
                                    />
                                    <x-tabler-search class="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2" />
                                </div>
                            </div>
                        </div>

                        <p class="mb-2 text-2xs font-semibold uppercase tracking-wide text-muted-foreground">
                            {{ __('Main categories') }}
                        </p>
                        <ul class="mb-4 flex flex-wrap items-center gap-2">
                            <li>
                                <x-button
                                    class="inline-flex rounded-full border border-input-border px-3 py-1.5 text-2xs font-semibold leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:border-secondary [&.active]:bg-secondary [&.active]:text-secondary-foreground"
                                    tag="button"
                                    type="button"
                                    variant="ghost"
                                    ::class="selectedPromptParentCategory === '' && 'active'"
                                    @click="applyPromptParentFilter('')"
                                >
                                    {{ __('All main categories') }}
                                </x-button>
                            </li>
                            @foreach ($promptParentCategories as $parentCategory)
                                <li class="relative flex items-center">
                                    <x-button
                                        class="inline-flex rounded-full border border-input-border px-3 py-1.5 text-2xs font-semibold leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:border-secondary [&.active]:bg-secondary [&.active]:text-secondary-foreground"
                                        tag="button"
                                        type="button"
                                        variant="ghost"
                                        ::class="selectedPromptParentCategory === '{{ (string) $parentCategory->id }}' && 'active'"
                                        @click="applyPromptParentFilter('{{ (string) $parentCategory->id }}')"
                                    >
                                        {{ $parentCategory->name }}
                                    </x-button>
                                    @unless ($app_is_demo)
                                        @if (auth()->user()?->isAdmin())
                                            <x-button
                                                class="absolute -end-1 -top-1 z-10 size-4 rounded-full border border-input-border bg-background p-0 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                                size="none"
                                                variant="ghost"
                                                tag="button"
                                                type="button"
                                                x-show="(typeof promptPreviewShow === 'undefined') || !promptPreviewShow"
                                                title="{{ __('Delete main category') }}"
                                                @click.prevent="(async () => { if (!confirm({{ \Illuminate\Support\Js::from(__('Delete this main category and all sub categories under it? All prompts in those categories will be permanently deleted.')) }})) return; const response = await fetch('{{ route('dashboard.user.openai.chat.prompt-categories.parent.delete') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ id: {{ $parentCategory->id }} }) }); if (!response.ok) { window.toastr?.error?.('{{ __('Unable to delete main category.') }}'); return; } const pid = {{ \Illuminate\Support\Js::from((string) $parentCategory->id) }}; document.querySelectorAll('[data-prompt-sub-parent-id=&quot;' + pid + '&quot;]').forEach(function (el) { el.remove(); }); $el.closest('li').remove(); if (String(selectedPromptParentCategory || '') === String(pid)) { selectedPromptParentCategory = ''; selectedPromptChildCategory = ''; } loadPromptLibraryPage(1); })()"
                                            >
                                                <x-tabler-x class="size-2.5" />
                                            </x-button>
                                        @endif
                                    @endunless
                                </li>
                            @endforeach
                        </ul>

                        <p class="mb-2 text-2xs font-semibold uppercase tracking-wide text-muted-foreground">
                            {{ __('Sub categories') }}
                        </p>
                        <ul class="flex flex-wrap items-center gap-2">
                            <li>
                                <x-button
                                    class="inline-flex rounded-full border border-input-border px-3 py-1.5 text-2xs font-semibold leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:border-secondary [&.active]:bg-secondary [&.active]:text-secondary-foreground"
                                    tag="button"
                                    type="button"
                                    variant="ghost"
                                    ::class="selectedPromptChildCategory === '' && 'active'"
                                    @click="applyPromptChildFilter('')"
                                >
                                    {{ __('All sub categories') }}
                                </x-button>
                            </li>
                            @foreach ($promptChildCategories as $childCategory)
                                <li
                                    data-prompt-sub-parent-id="{{ (string) $childCategory->parent_id }}"
                                    x-show="selectedPromptParentCategory === '' || selectedPromptParentCategory === '{{ (string) $childCategory->parent_id }}'"
                                >
                                    <div class="relative flex items-center">
                                        <x-button
                                            class="inline-flex rounded-full border border-input-border px-3 py-1.5 text-2xs font-semibold leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:border-secondary [&.active]:bg-secondary [&.active]:text-secondary-foreground"
                                            tag="button"
                                            type="button"
                                            variant="ghost"
                                            ::class="selectedPromptChildCategory === '{{ (string) $childCategory->id }}' && 'active'"
                                            @click="applyPromptChildFilter('{{ (string) $childCategory->id }}')"
                                        >
                                            {{ $childCategory->name }}
                                        </x-button>
                                        @unless ($app_is_demo)
                                            @if (auth()->user()?->isAdmin() || (int) $childCategory->user_id === (int) auth()->id())
                                                <x-button
                                                    class="absolute -end-1 -top-1 z-10 size-4 rounded-full border border-input-border bg-background p-0 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                                                    size="none"
                                                    variant="ghost"
                                                    tag="button"
                                                    type="button"
                                                    x-show="(typeof promptPreviewShow === 'undefined') || !promptPreviewShow"
                                                    title="{{ __('Delete sub category') }}"
                                                    @click.prevent="(async () => { if (!confirm({{ \Illuminate\Support\Js::from(__('Delete this sub category? All prompts using it will be permanently deleted.')) }})) return; const response = await fetch('{{ route('dashboard.user.openai.chat.prompt-categories.child.delete') }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ id: {{ $childCategory->id }} }) }); if (!response.ok) { window.toastr?.error?.('{{ __('Unable to delete sub category.') }}'); return; } const cid = {{ \Illuminate\Support\Js::from((string) $childCategory->id) }}; $el.closest('li').remove(); if (String(selectedPromptChildCategory || '') === String(cid)) { selectedPromptChildCategory = ''; } loadPromptLibraryPage(1); })()"
                                                >
                                                    <x-tabler-x class="size-2.5" />
                                                </x-button>
                                            @endif
                                        @endunless
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        <div class="mt-3 flex items-center justify-between border-t border-input-border pt-3">
                            <p class="text-2xs text-muted-foreground">
                                {{ __('Tip: Pick main category first, then sub category for precise filtering.') }}
                            </p>
                            <x-button
                                class="rounded-full border border-input-border px-3 py-1 text-3xs font-semibold"
                                tag="button"
                                type="button"
                                variant="ghost"
                                @click="resetPromptFilters()"
                            >
                                {{ __('Reset') }}
                            </x-button>
                        </div>
                    </div>

                    <div
                        class="{{ $promptListContainerClass }}"
                        id="lqd-prompt-list"
                        x-init="loadPromptLibraryPage(1)"
                    >
                    </div>

                    <div
                        class="fixed inset-0 z-[130] flex items-center justify-center bg-black/50 p-4 backdrop-blur-[2px]"
                        x-cloak
                        x-show="(typeof promptPreviewShow !== 'undefined') && promptPreviewShow"
                        @click.self="if (typeof promptPreviewShow !== 'undefined') promptPreviewShow = false"
                        @keyup.escape.window="if (typeof promptPreviewShow !== 'undefined') promptPreviewShow = false"
                    >
                        <div
                            class="isolate flex flex-col overflow-hidden rounded-2xl border border-input-border bg-background p-5 shadow-2xl"
                            style="width: 760px; max-width: 92vw; height: 520px; max-height: 78vh; min-height: 320px;"
                        >
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h4 class="m-0 flex-1 pe-3 text-base font-semibold" x-text="((typeof promptPreviewTitle !== 'undefined') && promptPreviewTitle) ? promptPreviewTitle : '{{ __('Prompt Preview') }}'"></h4>
                                <div class="flex items-center gap-1">
                                    <x-button
                                        class="size-8 rounded-full"
                                        size="none"
                                        variant="ghost"
                                        tag="button"
                                        type="button"
                                        title="{{ __('Copy prompt') }}"
                                        @click.prevent="if (typeof copyPromptText === 'function') { copyPromptText((typeof promptPreviewText !== 'undefined') ? promptPreviewText : ''); }"
                                    >
                                        <x-tabler-copy class="size-4" />
                                    </x-button>
                                    <x-button
                                        class="size-8 rounded-full"
                                        size="none"
                                        variant="ghost"
                                        tag="button"
                                        type="button"
                                        @click.prevent="if (typeof promptPreviewShow !== 'undefined') promptPreviewShow = false"
                                    >
                                        <x-tabler-x class="size-4" />
                                    </x-button>
                                </div>
                            </div>
                            <div
                                class="flex-1 overflow-y-auto rounded-xl border border-input-border bg-foreground/[2%] p-4 text-sm leading-6 whitespace-pre-wrap"
                                style="min-height: 180px;"
                                x-text="(typeof promptPreviewText !== 'undefined') ? promptPreviewText : ''"
                            ></div>
                        </div>
                    </div>

                    {{-- <div
						class="px-6 py-11 text-center"
						id="no_prompt"
					>
						<h4 class="font-semibold">
							{{ __('No Prompts, Please input new one') }}
						</h4>
					</div>

					<div
						class="mx-2 flex max-h-[550px] flex-wrap justify-between gap-y-6 overflow-scroll p-3"
						id="prompts"
					>
					</div> --}}
                </div>
            </div>
        </div>
    </div>
</template>
