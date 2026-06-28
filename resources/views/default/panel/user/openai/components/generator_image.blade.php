@php
    use App\Helpers\Classes\ImageHelper;

    $items_per_page = $userOpenai->perPage(); // Use pagination per page value
    $total_items = $userOpenai->total();
    $prompt_filters = [
        'all' => __('All'),
        'favorite' => __('Favorite'),
    ];

    $ai_tools = [
        [
            'title' => 'Sketch to Image',
            'desc' => 'Transform your ideas into reality.',
            'icon' =>
                '<svg width="22" height="17" viewBox="0 0 22 17" fill="none" stroke="#2C3E50" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M1.5 11.5C3.5 14.5 5.5 15.5 8.5 15.5C11.5 15.5 15.5 12.5 15.5 8.5C15.5 4.5 12.5 1.5 9.5 1.5C6.5 1.5 4.5 3 4.5 5.5C4.5 8 6.5 10.5 10.5 10.5C14.5 10.5 18.908 8.047 20.5 5.5"/> </svg>',
            'color' => '#F1F1F0',
        ] + ImageHelper::toolShow('sketch_to_image'),
        [
            'title' => 'Reimagine',
            'desc' => 'Generate similar variants easily.',
            'icon' =>
                '<svg width="20" height="19" viewBox="0 0 20 19" fill="none" stroke="#3C5C66" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M16.5 17.5L14.5 15.5V3.5C14.5 2.379 15.379 1.5 16.5 1.5C17.621 1.5 18.5 2.379 18.5 3.5V15.5L16.5 17.5ZM16.5 17.5H3.5C2.96957 17.5 2.46086 17.2893 2.08579 16.9142C1.71071 16.5391 1.5 16.0304 1.5 15.5C1.5 14.9696 1.71071 14.4609 2.08579 14.0858C2.46086 13.7107 2.96957 13.5 3.5 13.5H7.5C8.03043 13.5 8.53914 13.2893 8.91421 12.9142C9.28929 12.5391 9.5 12.0304 9.5 11.5C9.5 10.9696 9.28929 10.4609 8.91421 10.0858C8.53914 9.71071 8.03043 9.5 7.5 9.5H4.5M14.5 5.5H18.5"/> </svg>',
            'color' => '#C2EBF8',
        ] + ImageHelper::toolShow('reimagine'),
        [
            'title' => 'Upscale',
            'desc' => 'Enlarge your images by 4x easily.',
            'icon' =>
                '<svg width="21" height="17" viewBox="0 0 21 17" fill="none" stroke="#4A9180" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M9.5 15.5H3.5C2.96957 15.5 2.46086 15.2893 2.08579 14.9142C1.71071 14.5391 1.5 14.0304 1.5 13.5V3.5C1.5 2.96957 1.71071 2.46086 2.08579 2.08579C2.46086 1.71071 2.96957 1.5 3.5 1.5H17.5C18.0304 1.5 18.5391 1.71071 18.9142 2.08579C19.2893 2.46086 19.5 2.96957 19.5 3.5V7.5M12.5 11.5C12.5 11.2348 12.6054 10.9804 12.7929 10.7929C12.9804 10.6054 13.2348 10.5 13.5 10.5H18.5C18.7652 10.5 19.0196 10.6054 19.2071 10.7929C19.3946 10.9804 19.5 11.2348 19.5 11.5V14.5C19.5 14.7652 19.3946 15.0196 19.2071 15.2071C19.0196 15.3946 18.7652 15.5 18.5 15.5H13.5C13.2348 15.5 12.9804 15.3946 12.7929 15.2071C12.6054 15.0196 12.5 14.7652 12.5 14.5V11.5Z"/> </svg>',
            'color' => '#EDF4F2',
        ] + ImageHelper::toolShow('upscale'),
        [
            'title' => 'Replace BG',
            'desc' => 'Change the background of anyimage.',
            'icon' =>
                '<svg width="19" height="17" viewBox="0 0 19 17" fill="none" stroke="#887B38" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M3.5 14.2084C2.96957 14.2084 2.46086 14.0065 2.08579 13.647C1.71071 13.2876 1.5 12.8001 1.5 12.2917M1.5 8.45841V6.54175M1.5 2.70841C1.5 2.20008 1.71071 1.71257 2.08579 1.35313C2.46086 0.993682 2.96957 0.791748 3.5 0.791748M7.5 0.791748H9.5M13.5 0.791748C14.0304 0.791748 14.5391 0.993682 14.9142 1.35313C15.2893 1.71257 15.5 2.20008 15.5 2.70841M15.5 6.54175V8.45841M15.5 12.2917V16.1251M17.5 14.2084H13.5M9.5 14.2084H7.5"/> </svg>',
            'color' => '#FEF3DE',
        ] + ImageHelper::toolShow('replace_background'),
        [
            'title' => 'Remove BG',
            'desc' => 'Extract the main object/subject.',
            'icon' =>
                '<svg width="19" height="21" viewBox="0 0 19 21" fill="none" stroke="#55B084" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M1.5 5.5H17.5M7.5 9.5V15.5M11.5 9.5V15.5M2.5 5.5L3.5 17.5C3.5 18.0304 3.71071 18.5391 4.08579 18.9142C4.46086 19.2893 4.96957 19.5 5.5 19.5H13.5C14.0304 19.5 14.5391 19.2893 14.9142 18.9142C15.2893 18.5391 15.5 18.0304 15.5 17.5L16.5 5.5M6.5 5.5V2.5C6.5 2.23478 6.60536 1.98043 6.79289 1.79289C6.98043 1.60536 7.23478 1.5 7.5 1.5H11.5C11.7652 1.5 12.0196 1.60536 12.2071 1.79289C12.3946 1.98043 12.5 2.23478 12.5 2.5V5.5"/> </svg>',
            'color' => '#DEFFEF',
        ] + ImageHelper::toolShow('remove_background'),
        [
            'title' => 'Remove Text',
            'desc' => 'Change or remove text.',
            'icon' =>
                '<svg width="17" height="17" viewBox="0 0 17 17" fill="none" stroke="#552A61" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg"> <path d="M1.5 8.50002H15.5M12.5 3.00002C12.2732 2.55998 11.7536 2.17167 11.0265 1.89902C10.2994 1.62638 9.40837 1.48565 8.5 1.50002H7.5C6.57174 1.50002 5.6815 1.86877 5.02513 2.52515C4.36875 3.18153 4 4.07177 4 5.00002C4 5.92828 4.36875 6.81852 5.02513 7.4749C5.6815 8.13128 6.57174 8.50002 7.5 8.50002H9.5C10.4283 8.50002 11.3185 8.86877 11.9749 9.52515C12.6313 10.1815 13 11.0718 13 12C13 12.9283 12.6313 13.8185 11.9749 14.4749C11.3185 15.1313 10.4283 15.5 9.5 15.5H8C7.09163 15.5144 6.20056 15.3737 5.4735 15.101C4.74644 14.8284 4.22675 14.4401 4 14"/> </svg>',
            'color' => '#F7DEFE',
        ] + ImageHelper::toolShow('remove_text'),
    ];

    $ai_tools = array_filter($ai_tools, function ($tool) {
        return $tool['show'];
    });

    $ai_tools = array_values($ai_tools);
@endphp

<x-card
    id="prompt-library-generator-image-scope"
    class="lqd-image-generator mb-10 border-0 bg-secondary dark:bg-surface"
    class:body="max-sm:px-6"
    size="lg"
    x-target="lqd-prompt-list"
    @image-credits-updated.window="userImageCredits = $event.detail?.image_credits ?? userImageCredits"
    x-init="
        activeGenerator = normalizeGeneratorKey(activeGenerator);
        const hasActive = $el.querySelector('[data-generator-name][data-active=true]');
        if (!hasActive) {
            const first = $el.querySelector('[data-generator-name]');
            if (first) activeGenerator = normalizeGeneratorKey(first.getAttribute('data-generator-name') || '');
        }
    "
    x-data="{
        promptLibraryShow: false,
        togglePromptLibraryShow() { this.promptLibraryShow = !this.promptLibraryShow },
        promptFilter: 'all',
        changePromptFilter(filter) { filter !== this.promptFilter && (this.promptFilter = filter) },
        searchPromptStr: '',
        setSearchPromptStr(str) { this.searchPromptStr = str.trim().toLowerCase() },
        selectedPromptParentCategory: '',
        selectedPromptChildCategory: '',
        promptLibraryPerPage: 12,
        loadPromptLibraryPage(page = 1) {
            const params = new URLSearchParams({
                page: String(page),
                per_page: String(this.promptLibraryPerPage || 12),
            });
            const search = (this.searchPromptStr || '').trim();
            if (search !== '') params.set('search', search);
            if (this.promptFilter === 'favorite') params.set('favorite', '1');
            if ((this.selectedPromptParentCategory || '') !== '') params.set('parent_id', this.selectedPromptParentCategory || '');
            if ((this.selectedPromptChildCategory || '') !== '') params.set('child_id', this.selectedPromptChildCategory || '');
            const url = '{{ route('dashboard.user.openai.chat.prompts') }}?' + params.toString();
            return fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            })
                .then((response) => response.text())
                .then((html) => {
                    const target = document.getElementById('lqd-prompt-list');
                    if (target) target.innerHTML = html;
                    return html;
                })
                .catch((error) => {
                    console.error('Prompt library load failed:', error);
                    return '';
                });
        },
        togglePromptFavoriteFilter() {
            this.promptFilter = this.promptFilter === 'favorite' ? 'all' : 'favorite';
            this.loadPromptLibraryPage(1);
        },
        applyPromptParentFilter(parentId = '') {
            this.selectedPromptParentCategory = parentId;
            this.selectedPromptChildCategory = '';
            this.promptFilter = 'all';
            this.searchPromptStr = '';
            const searchInput = document.getElementById('search_str');
            if (searchInput) searchInput.value = '';
            this.loadPromptLibraryPage(1);
        },
        applyPromptChildFilter(childId = '') {
            this.selectedPromptChildCategory = childId;
            this.loadPromptLibraryPage(1);
        },
        handlePromptSearchInput() {
            this.loadPromptLibraryPage(1);
        },
        resetPromptFilters() {
            this.selectedPromptParentCategory = '';
            this.selectedPromptChildCategory = '';
            this.promptFilter = 'all';
            this.searchPromptStr = '';
            const searchInput = document.getElementById('search_str');
            if (searchInput) searchInput.value = '';
            this.loadPromptLibraryPage(1);
        },
        promptPreviewShow: false,
        promptPreviewTitle: '',
        promptPreviewText: '',
        openPromptPreview(title = '', text = '') {
            this.promptPreviewTitle = title || '';
            this.promptPreviewText = text || '';
            this.promptPreviewShow = true;
        },
        async copyPromptText(text = '') {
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
        },
        setPrompt(prompt) { this.prompt = prompt },
        focusOnPrompt() { $nextTick(() => $refs.prompt.focus()) },
        activeGenerator: '{{ setting('enabled_gpt_image_1', '0') != '0' ? 'gpt_image_1' : (\App\Helpers\Classes\ApiHelper::setPiAPIKey() ? 'midjourney' : (\App\Helpers\Classes\ApiHelper::setFalAIKey() ? 'flux-pro' : 'gpt_image_1')) }}',
        userImageCredits: {{ $userImageCredits ?? 0 }},
        imageModelCredits: {{ Js::from($imageModelCreditsMap ?? []) }},
        imageModelUnlimited: {{ Js::from($imageModelUnlimitedMap ?? []) }},
        nanoBananaProResolution: '1K',
        nanoBanana2Resolution: '1K',
        gptImage15Quality: 'medium',
        gptImage15T2IQuality: 'medium',
        ideogramV3RenderingSpeed: 'BALANCED',
        ideogramCharacterRenderingSpeed: 'BALANCED',
        ideogramCharacterNumImages: '1',
        googleImagen4FastNumImages: '1',
        get selectedModelCreditKey() {
            if (!this.activeGenerator) return null;
            if (this.activeGenerator === 'nano-banana-pro') {
                const res = (this.nanoBananaProResolution || '1K').toString().toLowerCase();
                return 'nano-banana-pro/' + res;
            }
            if (this.activeGenerator === 'nano-banana-2') {
                const res = (this.nanoBanana2Resolution || '1K').toString().toLowerCase();
                return 'nano-banana-2/' + res;
            }
            if (this.activeGenerator === 'gpt-image-1.5') {
                return 'gpt-image-1__5/' + (this.gptImage15Quality || 'medium');
            }
            if (this.activeGenerator === 'gpt-image-1.5-t2i') {
                return 'gpt-image-1__5-text-to-image/' + (this.gptImage15T2IQuality || 'medium');
            }
            if (this.activeGenerator === 'ideogram-v3') {
                return 'ideogram/v3-text-to-image/' + (this.ideogramV3RenderingSpeed || 'BALANCED');
            }
            if (this.activeGenerator === 'ideogram-character') {
                const speed = (this.ideogramCharacterRenderingSpeed || 'BALANCED').toLowerCase();
                const num = this.ideogramCharacterNumImages || '1';
                return 'ideogram/character/' + speed + '/' + num;
            }
            if (this.activeGenerator === 'imagen4-fast') {
                const num = this.googleImagen4FastNumImages || '1';
                return 'google/imagen4-fast/' + num;
            }
            return this.activeGenerator;
        },
        get selectedModelCredit() {
            if (!this.selectedModelCreditKey) return 0;
            const key = this.selectedModelCreditKey;
            return this.imageModelCredits[key] !== undefined ? this.imageModelCredits[key] : 0;
        },
        get isModelUnlimited() {
            if (!this.selectedModelCreditKey) return false;
            return this.imageModelUnlimited[this.selectedModelCreditKey] === true;
        },
        get remainingCredits() {
            if (this.isModelUnlimited) return Infinity;
            return Math.max(0, this.userImageCredits - this.selectedModelCredit);
        },
        changeActiveGenerator(tab) {
            tab = this.normalizeGeneratorKey(tab);
            if (tab === this.activeGenerator) return;

            const effectiveKey =
                (tab === 'nano-banana-pro')
                    ? ('nano-banana-pro/' + (this.nanoBananaProResolution || '1K').toString().toLowerCase())
                : (tab === 'nano-banana-2')
                    ? ('nano-banana-2/' + (this.nanoBanana2Resolution || '1K').toString().toLowerCase())
                : (tab === 'gpt-image-1.5')
                    ? ('gpt-image-1__5/' + (this.gptImage15Quality || 'medium'))
                : (tab === 'gpt-image-1.5-t2i')
                    ? ('gpt-image-1__5-text-to-image/' + (this.gptImage15T2IQuality || 'medium'))
                : (tab === 'ideogram-v3')
                    ? ('ideogram/v3-text-to-image/' + (this.ideogramV3RenderingSpeed || 'BALANCED'))
                : (tab === 'ideogram-character')
                    ? ('ideogram/character/' + (this.ideogramCharacterRenderingSpeed || 'BALANCED').toLowerCase() + '/' + (this.ideogramCharacterNumImages || '1'))
                : (tab === 'imagen4-fast')
                    ? ('google/imagen4-fast/' + (this.googleImagen4FastNumImages || '1'))
                : tab;
            this.$dispatch('active-generator-changed', effectiveKey);

            if (!document.startViewTransition) {
                return this.activeGenerator = tab;
            }
            document.startViewTransition(() => this.activeGenerator = tab);
        },
        prompts: [
            '{{ addslashes(__('Cityscape at sunset in retro vector illustration')) }}',
            '{{ addslashes(__('Painting of a flower vase on a kitchen table with a window in the backdrop.')) }}',
            '{{ addslashes(__('Memphis style painting of a flower vase on a kitchen table with a window in the backdrop.')) }}',
            '{{ addslashes(__('Illustration of a cat sitting on a couch in a living room with a coffee mug in its hand.')) }}',
            '{{ addslashes(__('Delicious pizza with all the toppings.')) }}',
            '{{ addslashes(__('a super detailed infographic of a working time machine 8k')) }}',
            '{{ addslashes(__('hedgehog smelling a flower')) }}',
            '{{ addslashes(__('Freeform ferrofluids, beautiful dark chaos')) }}',
            '{{ addslashes(__('a home built in a huge Soap bubble, windows')) }}',
            '{{ addslashes(__('photo of an extremely cute alien fish swimming an alien habitable underwater planet')) }}',
        ],
        generateRandomPrompt() {
            return this.prompts[Math.floor(Math.random() * this.prompts.length)];
        },
        prompt: '',
        normalizeGeneratorKey(key) {
            if (!key) return '';
            return key === 'gpt-image-1' ? 'gpt_image_1' : key;
        },
        isActiveGenerator(key) {
            return this.normalizeGeneratorKey(this.activeGenerator) === this.normalizeGeneratorKey(key);
        },
        setIdeogramCharacterOptions(detail) {
            if (detail && detail.speed !== undefined) this.ideogramCharacterRenderingSpeed = detail.speed;
            if (detail && detail.num !== undefined) this.ideogramCharacterNumImages = String(detail.num);
        }
    }"
    @ideogram-character-options-changed="setIdeogramCharacterOptions($event.detail)"
>
    <div class="mb-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="lqd-image-generator-tabs-nav flex flex-wrap gap-x-0.5 gap-y-0.5 self-center">
            @if (setting('enabled_gpt_image_1', '0') != '0')
                <x-button
                    class="lqd-image-generator-tabs-trigger active px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
                    data-generator-name="gpt-image-1"
                    tag="button"
                    type="button"
                    variant="ghost"
                    x-data="{}"
                    ::class="{ 'active': isActiveGenerator('gpt_image_1') }"
                    x-bind:data-active="isActiveGenerator('gpt_image_1')"
                    @click="changeActiveGenerator('gpt_image_1')"
                >
                    {{ __('GPT-IMAGE-1') }}
                </x-button>
            @endif

            @if (\App\Helpers\Classes\ApiHelper::setPiAPIKey())
                @includeIf('midjourney::midjourney-tab')
            @endif

            @if (\App\Helpers\Classes\ApiHelper::setFalAIKey())
                @includeFirst(['flux-pro::flux-pro-tab', 'panel.user.openai.includes.flux-pro-tab', 'vendor.empty'])
                @includeFirst(['ideogram::ideogram-tab', 'panel.user.openai.includes.ideogram-tab', 'vendor.empty'])
				@includeIf('nano-banana::nano-banana-tab')
				@includeIf('nano-banana::nano-banana-pro-tab')
				@includeIf('nano-banana::nano-banana-2-tab')
				@include('pyxal::z-image-tab')
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="gpt-image-1.5"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'gpt-image-1.5' }"
					x-bind:data-active="activeGenerator === 'gpt-image-1.5'"
					@click="changeActiveGenerator('gpt-image-1.5')"
				>
					{{ __('GPT Image (Image to Image)') }}
				</x-button>
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="gpt-image-1.5-t2i"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'gpt-image-1.5-t2i' }"
					x-bind:data-active="activeGenerator === 'gpt-image-1.5-t2i'"
					@click="changeActiveGenerator('gpt-image-1.5-t2i')"
				>
					{{ __('GPT Image (Text to Image)') }}
				</x-button>
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="ideogram-v3"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'ideogram-v3' }"
					x-bind:data-active="activeGenerator === 'ideogram-v3'"
					@click="changeActiveGenerator('ideogram-v3')"
				>
					{{ __('Ideogram V3') }}
				</x-button>
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="ideogram-character"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'ideogram-character' }"
					x-bind:data-active="activeGenerator === 'ideogram-character'"
					@click="changeActiveGenerator('ideogram-character')"
				>
					{{ __('Ideogram Character') }}
				</x-button>
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="imagen4"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'imagen4' }"
					x-bind:data-active="activeGenerator === 'imagen4'"
					@click="changeActiveGenerator('imagen4')"
				>
					{{ __('Imagen 4') }}
				</x-button>
				<x-button
					class="lqd-image-generator-tabs-trigger px-3 py-1.5 text-xs font-semibold text-heading-foreground hover:shadow-none [&.active]:bg-foreground/10"
					data-generator-name="imagen4-fast"
					tag="button"
					type="button"
					variant="ghost"
					x-data="{}"
					::class="{ 'active': activeGenerator === 'imagen4-fast' }"
					x-bind:data-active="activeGenerator === 'imagen4-fast'"
					@click="changeActiveGenerator('imagen4-fast')"
				>
					{{ __('Imagen 4 Fast') }}
				</x-button>
            @endif

            @if (\App\Helpers\Classes\ApiHelper::setFalAIKey())
				@includeIf('see-dream-v4::see-dream-v4-tab')
            @endif
        </div>
        <div class="max-sm:-order-1 max-sm:mb-4 max-sm:w-full md:flex-shrink-0">
            <div class="inline-flex items-center gap-3 rounded-t-xl bg-foreground/[0.06] px-4 py-2.5 shadow-sm">
                <div class="inline-flex items-center gap-2 whitespace-nowrap">
                    <span class="size-2 shrink-0 rounded-full bg-primary/70" aria-hidden="true"></span>
                    <span class="text-sm font-medium tracking-tight text-foreground/80">{{ __('Image credits') }}</span>
                    <span class="text-sm font-semibold tabular-nums tracking-tight text-heading-foreground" x-text="(userImageCredits ?? 0).toLocaleString()"></span>
                </div>
                <div class="h-4 w-px shrink-0 bg-foreground/15" aria-hidden="true"></div>
                <div class="relative h-8 w-8 shrink-0">
                    <x-credit-list
                        :aiImage="true"
                        modal-trigger-pos="inline"
                        show-type="button"
                        class:modal-trigger="!size-8 !rounded-full border border-foreground/15 bg-foreground/[0.06] !p-0 inline-flex items-center justify-center text-foreground/70 transition-colors hover:bg-foreground/10 hover:border-foreground/25 hover:text-foreground"
                        class="!m-0 !min-h-0 !min-w-0 !p-0 !pe-8"
                    />
                </div>
            </div>
        </div>
    </div>

    @if (setting('enabled_gpt_image_1', '0') != '0')
        <div
            class="lqd-image-generator-tabs-content lqd-image-generator-gpt-image-1"
            x-data="{}"
            :class="{ 'hidden': !isActiveGenerator('gpt_image_1') }"
        >
            <form
                class="lqd-image-generator-dalle-form flex flex-col items-start gap-4"
                id="openai_generator_form"
                onsubmit="return sendOpenaiGeneratorForm();"
                x-data="{ advancedSettingsShow: false }"
            >
                <h3
                    class="flex w-full flex-wrap items-center gap-2"
                >
                    {{ __('Explain your idea') }}. |
                    <button
                        class="lqd-image-generator-random-prompt-trigger cursor-pointer text-green-600 hover:underline"
                        type="button"
                        x-data="{}"
                        @click="prompt = generateRandomPrompt()"
                    >
                        {{ __('Generate example prompt') }}
                    </button>

                    @if (setting('user_ai_image_prompt_library') === null || setting('user_ai_image_prompt_library'))
                        <button
                            class="lqd-generator-templates-trigger flex size-10 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-full text-heading-foreground transition-all max-md:h-auto max-md:w-auto max-md:bg-transparent md:hover:bg-heading-background md:hover:text-heading-foreground"
                            type="button"
                            @click.prevent="togglePromptLibraryShow()"
                        >
                            <x-tabler-article
                                class="size-6"
                                stroke-width="1.5"
                            />
                            <span class="md:hidden">{{ __('Browse prompt library') }}</span>
                        </button>
                    @endif
                </h3>

                <div class="lqd-image-generator-inputs-wrap relative w-full">
                    @foreach (json_decode($openai->questions, false, 512, JSON_THROW_ON_ERROR) ?? [] as $question)
                        @if ($question->type === 'textarea')
                            <x-forms.input
                                class="lqd-image-generator-prompt h-14 resize-none overflow-hidden rounded-full bg-background px-6 py-4 text-heading-foreground shadow-sm placeholder:text-foreground/50 max-md:min-h-32 max-md:rounded-md"
                                id="gpt_1_{{ $question->name }}"
                                type="textarea"
                                name="gpt_1_{{ $question->name }}"
                                x-data="{}"
                                ::value="prompt"
                                ::placeholder="generateRandomPrompt()"
                            />
                        @endif
                    @endforeach

                    <x-button
                        class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                        id="gpt_openai_generator_button"
                        tag="button"
                        type="submit"
                    >
                        {{ __('Generate') }}
                        <x-tabler-arrow-right class="size-5" />
                    </x-button>
                </div>

                <x-button
                    class="lqd-generator-advanced-trigger group text-3xs font-semibold text-heading-foreground"
                    ::class="{ 'active': advancedSettingsShow }"
                    tag="button"
                    type="button"
                    variant="link"
                    @click="advancedSettingsShow = !advancedSettingsShow"
                >
                    {{ __('Advanced Settings') }}
                    <span class="inline-flex size-9 items-center justify-center rounded-full bg-background shadow-sm">
                        <x-tabler-plus
                            class="size-4"
                            ::class="{ 'hidden': advancedSettingsShow }"
                        />
                        <x-tabler-minus
                            class="hidden size-4"
                            ::class="{ 'hidden': !advancedSettingsShow }"
                        />
                    </span>
                </x-button>

                <div
                    class="hidden w-full flex-wrap justify-between gap-3"
                    x-data="{}"
                    x-show="advancedSettingsShow"
                    :class="{ 'hidden': !advancedSettingsShow, 'flex': advancedSettingsShow }"
                >
                    @include('panel.user.openai.components.generator_image_gpt_image_1_options')
                </div>
            </form>
        </div>
    @endif

    @if (\App\Helpers\Classes\ApiHelper::setPiAPIKey())
        @includeIf('midjourney::midjourney-tab-body')
    @endif

    @if (\App\Helpers\Classes\ApiHelper::setFalAIKey())
        @includeFirst(['flux-pro::flux-pro-tab-body', 'panel.user.openai.includes.flux-pro-tab-body', 'vendor.empty'])
        @includeFirst(['ideogram::ideogram-tab-body', 'panel.user.openai.includes.ideogram-tab-body', 'vendor.empty'])
		@includeIf('nano-banana::nano-banana-tab-body')
		@includeIf('nano-banana::nano-banana-pro-tab-body')
		@includeIf('nano-banana::nano-banana-2-tab-body')
		@include('pyxal::z-image-tab-body')
		@include('panel.user.openai.components.generator_image_gpt_image_15_tab_body')
		@include('panel.user.openai.components.generator_image_gpt_image_15_t2i_tab_body')
		@include('panel.user.openai.components.generator_image_ideogram_v3_tab_body')
		@include('panel.user.openai.components.generator_image_ideogram_character_tab_body')
		@include('panel.user.openai.components.generator_image_imagen4_tab_body')
		@include('panel.user.openai.components.generator_image_imagen4_fast_tab_body')
    @endif

    @if (\App\Helpers\Classes\ApiHelper::setFalAIKey())
		@includeIf('see-dream-v4::see-dream-v4-tab-body')
    @endif

    @include('panel.user.openai_chat.components.prompt_library_modal')

    {{-- Image Credits Deduction Summary --}}
    <div
        x-show="activeGenerator"
        x-cloak
        class="mt-4 rounded-lg border-2 p-4"
        :class="isModelUnlimited ? 'border-green-500/20 bg-green-50/50 dark:bg-green-900/10' : 'border-primary/20 bg-primary/5'"
    >
        <div class="flex flex-col gap-2">
            <div
                x-show="isModelUnlimited"
                x-cloak
                class="mb-3 flex items-center gap-2 rounded-md bg-green-100 p-3 text-sm font-semibold text-green-800 dark:bg-green-900/30 dark:text-green-300"
            >
                <x-tabler-infinity class="size-5" />
                <span>{{ __('Unlimited Generation: This model has unlimited credits. You can generate images without any credit deduction.') }}</span>
            </div>

            <template x-if="!isModelUnlimited && selectedModelCreditKey">
                <div class="flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-heading-foreground">{{ __('Your Total Image Credits') }}:</span>
                        <span class="text-sm font-bold text-primary" x-text="(userImageCredits || 0).toLocaleString()"></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-heading-foreground">
                            {{ __('Selected Model Cost') }}:
                     
                        </span>
                        <span class="text-sm font-bold text-amber-600" x-text="'-' + (selectedModelCredit || 0).toLocaleString()"></span>
                    </div>
                    <div class="mt-2 flex items-center justify-between border-t border-primary/10 pt-2">
                        <span class="text-sm font-semibold text-heading-foreground">{{ __('Remaining Credits After Generation') }}:</span>
                        <span
                            class="text-sm font-bold"
                            :class="remainingCredits >= 0 ? 'text-green-600' : 'text-red-600'"
                            x-text="remainingCredits.toLocaleString()"
                        ></span>
                    </div>
                    <div
                        x-show="remainingCredits < 0"
                        x-cloak
                        class="mt-2 rounded-md bg-red-50 p-2 text-xs text-red-600 dark:bg-red-900/20 dark:text-red-400"
                    >
                        {{ __('Warning: You do not have enough image credits to generate this image.') }}
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-card>



<div
    id="generator_sidebar_table"
    x-data="{
        modalShow: false,
        activeItem: null,
        activeItemId: null,
        imageLoading: false,
        setActiveItem(data) {
            this.imageLoading = true;
            this.activeItem = data;
            this.activeItemId = data.id;
        },
        prevItem() {
            const currentEl = document.querySelector(`.image-result[data-id='${this.activeItemId}']`);
            const prevEl = currentEl?.previousElementSibling;
            if (!prevEl) return;
            const data = JSON.parse(prevEl.querySelector('.lqd-image-result-view').getAttribute('data-payload') || {});
            this.setActiveItem(data);
        },
        nextItem() {
            const currentEl = document.querySelector(`.image-result[data-id='${this.activeItemId}']`);
            const nextEl = currentEl?.nextElementSibling;
            if (!nextEl) return;
            const data = JSON.parse(nextEl.querySelector('.lqd-image-result-view').getAttribute('data-payload') || {});
            this.setActiveItem(data);
        },
    }"
    @keyup.escape.window="modalShow = false"
>
    <h2 class="mb-5">{{ __('Result') }}</h2>
    <div class="image-results grid grid-cols-2 gap-8 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        @foreach ($userOpenai as $item)
            @if ($item->status === 'FAILED')
                <div
                    class="image-result group w-full"
                    data-id="{{ $item->id }}"
                    data-generator="{{ str()->lower($item->response) }}"
                    data-status="FAILED"
                >
                    <div class="lqd-image-result-fig relative mb-3 aspect-square overflow-hidden rounded-lg shadow-md bg-red-50 dark:bg-red-900/10 flex flex-col items-center justify-center p-4 text-center">
                        <svg class="mx-auto mb-2 size-8 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span class="text-xs font-semibold text-red-500">{{ __('Failed') }}</span>
                        @if (!empty($item->fail_msg))
                            <p class="mt-1 break-words text-[11px] font-medium text-foreground/60">{!! nl2br(e(\Illuminate\Support\Str::limit($item->fail_msg, 120))) !!}</p>
                        @endif
                        <div class="mt-3">
                            <x-button
                                class="lqd-image-result-delete delete size-8 bg-background text-foreground hover:bg-red-500 hover:text-white"
                                size="none"
                                onclick="return confirm('{{ __('Are you sure?') }}')"
                                href="{{ route('dashboard.user.openai.documents.image.delete', $item->slug) }}"
                            >
                                <x-tabler-x class="size-3.5" />
                            </x-button>
                        </div>
                    </div>
                    <p class="lqd-image-result-title mb-1 w-full overflow-hidden overflow-ellipsis whitespace-nowrap text-heading-foreground/50 transition-opacity text-xs">
                        {{ \Illuminate\Support\Str::limit($item->input, '30', '...') }}
                    </p>
                </div>
            @else
                <div
                    class="image-result lqd-loading-skeleton group w-full {{ $item->status === 'IN_QUEUE' ? 'lqd-is-loading' : '' }}"
                    data-id="{{ $item->id }}"
                    data-generator="{{ str()->lower($item->response) }}"
                    {{ $item->request_id ? 'data-request-id=' . $item->request_id : '' }}
                >

                    <figure
                        class="lqd-image-result-fig relative mb-3 aspect-square overflow-hidden rounded-lg shadow-md transition-all group-hover:-translate-y-1 group-hover:scale-105 group-hover:shadow-lg"
                        data-lqd-skeleton-el
                    >
                        <img
                            class="lqd-image-result-img aspect-square h-full w-full object-cover object-center"
                            id="img-{{ $item->response . '-' . $item->id }}"
                            loading="lazy"
                            src="{{ ThumbImage($item->output) }}"
                        >
                        <div
                            class="lqd-image-result-actions absolute inset-0 flex w-full flex-col items-center justify-center gap-2 p-4 transition-opacity group-[&.lqd-is-loading]:invisible group-[&.lqd-is-loading]:opacity-0">
                            <div class="opacity-0 transition-opacity group-hover:opacity-100">
                                <x-button
                                    class="lqd-image-result-download download size-9 bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
                                    size="none"
                                    href="#"
                                    onclick="event.preventDefault(); var card = this.closest('.image-result'); var pl = card ? card.querySelector('.lqd-image-result-view[data-payload]') : null; var d = pl ? JSON.parse(pl.getAttribute('data-payload') || '{}') : {}; if (typeof downloadImage === 'function') downloadImage(d.output_url || d.output || '', d.slug || 'image');"
                                >
                                    <x-tabler-download class="size-5" />
                                </x-button>
                                <x-button
                                    class="lqd-image-result-view gallery size-9 bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
                                    id="img-{{ $item->response . '-' . $item->id }}-payload"
                                    data-payload="{{ json_encode(array_merge($item->toArray(), ['output_url' => $item->output_url])) }}"
                                    @click.prevent="setActiveItem( JSON.parse($el.getAttribute('data-payload') || {}) ); modalShow = true"
                                    size="none"
                                    href="#"
                                >
                                    <x-tabler-eye class="size-5" />
                                </x-button>
                                @if(\App\Helpers\Classes\MarketplaceHelper::isRegistered('advanced-image'))
                                <x-button
                                    class="lqd-image-result-edit size-9 bg-background text-foreground hover:bg-background hover:bg-blue-500 hover:text-white"
                                    size="none"
                                    href="{{ route('dashboard.user.advanced-image.index', ['image_id' => $item->id]) }}"
                                    title="{{ __('Edit in Advanced Image Editor') }}"
                                >
                                    <x-tabler-pencil-minus class="size-5" />
                                </x-button>
                                @endif
                                <x-button
                                    class="lqd-image-result-delete delete size-9 bg-background text-foreground hover:bg-background hover:bg-red-500 hover:text-white"
                                    size="none"
                                    onclick="return confirm('Are you sure?')"
                                    href="{{ route('dashboard.user.openai.documents.image.delete', $item->slug) }}"
                                >
                                    <x-tabler-x class="size-4" />
                                </x-button>
                            </div>
                            <span
                                class="lqd-image-result-type absolute bottom-4 end-4 mb-0 rounded-full bg-background px-2 py-1 text-3xs font-semibold uppercase leading-none transition-opacity group-[&.lqd-is-loading]:invisible group-[&[data-generator=de]]:text-red-500 group-[&[data-generator=sd]]:text-blue-500 group-[&.lqd-is-loading]:opacity-0"
                            >
                                {{ $item->response === 'ZI' ? 'Pyxal' : ($item->response === 'GI' ? __('GPT Image') : $item->response) }}
                            </span>
                        </div>
                    </figure>
                    <p class="lqd-image-result-title mb-1 w-full overflow-hidden overflow-ellipsis whitespace-nowrap text-heading-foreground transition-opacity">
                        {{ \Illuminate\Support\Str::limit($item->input, '30', '...') }}
                    </p>
                </div>
            @endif
        @endforeach
    </div>

    @if ($userOpenai->hasPages() || $userOpenai->total() > 0)
        <div class="mt-8 border-t border-foreground/10 pt-6">
			@if ($userOpenai->hasPages())
				{{ $userOpenai->links('vendor.pagination.bootstrap-5-with-perpage', ['showPerPage' => true, 'itemType' => 'images']) }}
            @else
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="m-0 text-sm text-foreground/70">
                        {{ __('Total') }}: <span class="font-medium">{{ $userOpenai->total() }}</span> {{ __('images') }}
                    </p>
                    <div class="flex items-center gap-2">
                        <label for="per_page_select" class="text-sm text-foreground/70 whitespace-nowrap">
                            {{ __('Per page') }}:
                        </label>
                        <select
                            id="per_page_select"
                            name="per_page"
                            class="h-8 min-w-[70px] rounded-md border border-foreground/20 bg-background px-2.5 py-1 text-sm text-foreground transition-colors hover:border-foreground/30 focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                            onchange="changePerPage(this.value)"
                        >
                            <option value="10" {{ $userOpenai->perPage() == 10 ? 'selected' : '' }}>10</option>
                            <option value="20" {{ $userOpenai->perPage() == 20 ? 'selected' : '' }}>20</option>
                            <option value="30" {{ $userOpenai->perPage() == 30 ? 'selected' : '' }}>30</option>
                        </select>
                    </div>
                </div>
            @endif
        </div>
    @elseif ($userOpenai->count() > 0)
        <div
            class="lqd-load-more-trigger group min-h-px w-full py-8 text-center font-medium text-heading-foreground"
            data-all-loaded="true"
        >
            <span class="lqd-load-more-trigger-all-loaded flex items-center justify-center gap-2 text-center">
                {{ __('All images loaded') }}
                <x-tabler-check class="size-5" />
            </span>
        </div>
    @endif

    <div
        class="lqd-modal-img group/modal invisible fixed start-0 top-0 z-[999] flex h-screen w-screen flex-col items-center border p-3 opacity-0 [&.is-active]:visible [&.is-active]:opacity-100"
        id="modal_image"
        x-data="{}"
        :class="{ 'is-active': modalShow }"
    >
        <div
            class="lqd-modal-img-backdrop absolute start-0 top-0 z-0 h-screen w-screen bg-black/10 opacity-0 backdrop-blur-sm transition-opacity group-[&.is-active]/modal:opacity-100"
            @click="modalShow = false"
        ></div>

        <div class="lqd-modal-img-content-wrap relative z-10 my-auto h-[85vh] w-[85vw] min-h-[500px] min-w-[400px] max-h-[95vh] max-w-[95vw]">
            <div class="container relative h-full w-full px-4">
                <div
                    class="lqd-modal-img-content relative flex h-full translate-y-2 scale-[0.985] flex-wrap justify-between overflow-y-auto rounded-xl bg-background p-6 opacity-0 shadow-2xl transition-all group-[&.is-active]/modal:translate-y-0 group-[&.is-active]/modal:scale-100 group-[&.is-active]/modal:opacity-100">
                    <a
                        class="absolute end-2 top-3 z-10 flex size-9 items-center justify-center rounded-full border bg-background text-inherit shadow-sm transition-all hover:bg-black hover:text-white dark:hover:bg-white dark:hover:text-black"
                        @click.prevent="modalShow = false"
                        href="#"
                    >
                        <x-tabler-x class="size-4" />
                    </a>

                    <figure class="lqd-modal-fig relative flex h-[420px] min-h-[300px] w-full max-w-full items-center justify-center rounded-lg bg-muted/30 max-md:h-[380px] md:w-6/12 md:h-[580px]">
                        <!-- Loading spinner -->
                        <div
                            class="absolute inset-0 flex items-center justify-center bg-muted/30"
                            x-show="imageLoading"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                        >
                            <svg class="size-10 animate-spin text-heading-foreground" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </div>
                        <!-- Image -->
                        <img
                            class="lqd-modal-img h-full max-h-full w-auto max-w-full object-contain object-center transition-opacity duration-200"
                            :class="{ 'opacity-0': imageLoading, 'opacity-100': !imageLoading }"
                            :src="activeItem?.output_url || activeItem?.output"
                            :alt="activeItem?.input"
                            x-on:load="imageLoading = false"
                            x-on:error="imageLoading = false"
                        />
                        <a
                            class="absolute bottom-7 end-7 inline-flex size-9 items-center justify-center rounded-full bg-background text-inherit shadow-sm transition-all hover:scale-105"
                            :class="{ 'opacity-0 pointer-events-none': imageLoading }"
                            href="#"
                            @click.prevent="downloadImage(activeItem?.output_url || activeItem?.output || '', activeItem?.slug || 'image')"
                        >
                            <x-tabler-download class="size-4" />
                        </a>
                    </figure>

                    <div class="relative flex w-full flex-col p-3 md:w-5/12">
                        <div class="relative flex flex-col items-start pb-6">
                            <h3 class="mb-4">
                                {{ __('Image Details') }}
                            </h3>

                            <span
                                class="mb-3 inline-flex cursor-copy items-center justify-center gap-2 rounded-md bg-secondary px-2 py-1 text-center text-[11px] font-semibold text-secondary-foreground"
                                @click="navigator.clipboard.writeText(activeItem?.input); toastr.success('{{ __('Copied prompt') }}');"
                            >
                                <x-tabler-copy class="size-4" />
                                {{ __('Prompt') }}
                            </span>

                            <span
                                class="mt-2"
                                x-text="activeItem?.input"
                            ></span>
                        </div>

                        <div class="mt-auto flex flex-wrap justify-between gap-y-3 text-[13px] font-medium">
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('Date')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="activeItem?.format_date ?? '{{ __('None') }}'"
                                    ></p>
                                </div>
                            </div>
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('Resolution')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="activeItem?.size ?? '{{ __('None') }}'"
                                    >
                                    </p>
                                </div>
                            </div>
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('Credit')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="activeItem?.credits ?? '{{ __('None') }}'"
                                    ></p>
                                </div>
                            </div>
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('AI Model')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="(() => {
                                            if (!activeItem?.response) {
                                                return '{{ __('None') }}';
                                            }
                                            const resp = activeItem.response;
                                            const model = activeItem?.payload?.model;

                                            if (resp === 'ZI') {
                                                return 'Pyxal';
                                            }

                                            if (resp === 'GI') {
                                                return 'GPT Image' + (model ? ' | ' + model : '');
                                            }

                                            if (resp === 'ICHAR') {
                                                return 'Ideogram Character';
                                            }

                                            if (resp === 'IM4') {
                                                return 'Google Imagen 4';
                                            }

                                            if (resp === 'IM4F') {
                                                return 'Google Imagen 4 Fast';
                                            }

                                            return resp + (model ? ' | ' + model : '');
                                        })()"
                                    ></p>
                                </div>
                            </div>
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('Art Style')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="activeItem?.image_style ?? '{{ __('None') }}'"
                                    ></p>
                                </div>
                            </div>
                            <div class="w-full md:w-[30%]">
                                <div class="lqd-modal-img-info rounded-lg bg-black/[3%] p-2.5 dark:bg-white/[3%]">
                                    <p class="mb-1">@lang('Mood')</p>
                                    <p
                                        class="mb-0 opacity-60"
                                        x-text="activeItem?.image_mood ?? '{{ __('None') }}'"
                                    ></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Prev/Next buttons -->
                <a
                    class="absolute -start-1 top-1/2 z-10 inline-flex size-9 -translate-y-1/2 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:scale-110 hover:bg-primary hover:text-primary-foreground"
                    href="#"
                    @click.prevent="prevItem()"
                >
                    <x-tabler-chevron-left class="size-5" />
                </a>
                <a
                    class="absolute -end-1 top-1/2 z-10 inline-flex size-9 -translate-y-1/2 items-center justify-center rounded-full bg-background text-inherit shadow-md transition-all hover:scale-110 hover:bg-primary hover:text-primary-foreground"
                    href="#"
                    @click.prevent="nextItem()"
                >
                    <x-tabler-chevron-right class="size-5" />
                </a>
            </div>
        </div>
    </div>
</div>

<template id="image_result">
    <div class="image-result lqd-loading-skeleton lqd-is-loading group w-full">
        <figure
            class="lqd-image-result-fig relative mb-3 aspect-square overflow-hidden rounded-lg shadow-md transition-all group-hover:-translate-y-1 group-hover:scale-105 group-hover:shadow-lg"
            data-lqd-skeleton-el
        >
            <img
                class="lqd-image-result-img aspect-square h-full w-full object-cover object-center"
                loading="lazy"
                src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxMDAiIGhlaWdodD0iMTAwIj48cmVjdCB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgc3R5bGU9ImZpbGw6I2VlZWVlZTsiLz48L3N2Zz4="
            >
            <div
                class="lqd-image-result-actions absolute inset-0 flex w-full flex-col items-center justify-center gap-2 p-4 transition-opacity group-[&.lqd-is-loading]:invisible group-[&.lqd-is-loading]:opacity-0">
                <div class="opacity-0 transition-opacity group-hover:opacity-100">
                    <x-button
                        class="lqd-image-result-download download size-9 bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
                        size="none"
                        href="#"
                        onclick="event.preventDefault(); const payload = this.closest('[data-payload]')?.getAttribute('data-payload'); if (payload) { const data = JSON.parse(payload); downloadImage(data.output_url || data.output || '', data.slug || 'image'); }"
                    >
                        <x-tabler-download class="size-5" />
                    </x-button>
                    <x-button
                        class="lqd-image-result-view gallery size-9 bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
                        @click.prevent="setActiveItem( JSON.parse($el.getAttribute('data-payload') || {}) ); modalShow = true"
                        size="none"
                        href="#"
                    >
                        <x-tabler-eye class="size-5" />
                    </x-button>
                    @if(\App\Helpers\Classes\MarketplaceHelper::isRegistered('advanced-image'))
                    <x-button
                        class="lqd-image-result-edit size-9 bg-background text-foreground hover:bg-background hover:bg-blue-500 hover:text-white"
                        size="none"
                        href="#"
                        title="{{ __('Edit in Advanced Image Editor') }}"
                    >
                        <x-tabler-pencil-minus class="size-5" />
                    </x-button>
                    @endif
                    <x-button
                        class="lqd-image-result-delete delete size-9 bg-background text-foreground hover:bg-background hover:bg-red-500 hover:text-white"
                        size="none"
                        onclick="return confirm('Are you sure?')"
                        href="#"
                    >
                        <x-tabler-x class="size-4" />
                    </x-button>
                </div>
                <span
                    class="lqd-image-result-type absolute bottom-4 end-4 mb-0 rounded-full bg-background px-2 py-1 text-3xs font-semibold uppercase leading-none transition-opacity group-[&.lqd-is-loading]:invisible group-[&[data-generator=de]]:text-red-500 group-[&[data-generator=sd]]:text-blue-500 group-[&.lqd-is-loading]:opacity-0"
                ></span>
            </div>
        </figure>
        <p
            class="lqd-image-result-title mb-1 w-full overflow-hidden overflow-ellipsis whitespace-nowrap text-heading-foreground transition-opacity"
            data-lqd-skeleton-el
        ></p>
    </div>
</template>

<template id="prompt-template">
    <div class="each-prompt flex items-center justify-between gap-2">
        <x-forms.input
            class="multi_prompts_description rounded-full bg-background shadow-sm placeholder:text-foreground/50"
            container-class="grow"
            size="xl"
            type="text"
            name="titles[]"
            placeholder="Type another title or description"
            required
        />

        <x-button
            class="size-11"
            data-toggle="remove-parent"
            tag="button"
            size="none"
            variant="danger"
            title="{{ __('Remove item') }}"
        >
            <x-tabler-trash class="size-5" />
        </x-button>
    </div>
</template>

@push('script')
    <script src="{{ custom_theme_url('/assets/libs/fslightbox/fslightbox.js') }}"></script>

    <script>
        // Poll /dashboard/user/openai/generator/check/status and load images for queued items (FL, NB, GI, IV3, ICHAR)
        (function() {
            async function fetchImageStatus() {
                const hasQueueItems = document.querySelectorAll('.image-results .image-result.lqd-is-loading, .image-results .image-result.lqd-image-result-in-queue').length > 0;
                if (!hasQueueItems) return;
                try {
                    const response = await fetch('{{ route("dashboard.user.openai.check.status") }}');
                    const data = await response.json();
                    if (data.data && data.data.length) {
                        data.data.forEach(function(item) { updateImageFromStatus(item); });
                    }
                } catch (err) {
                    console.error('Error fetching image status:', err);
                }
            }
            function appendImageResultFromStatus(item) {
                var container = document.querySelector('.image-results');
                if (!container) return;
                if (item.status === 'FAILED') {
                    var failedCard = buildFailedCard(item);
                    container.insertBefore(failedCard, container.firstChild);
                    return;
                }
                var template = document.querySelector('#image_result');
                if (!template || !template.content) return;
                var node = template.content.cloneNode(true);
                var card = node.querySelector('.image-result');
                if (!card) return;
                var imgId = 'img-' + item.response + '-' + item.id;
                var payloadId = imgId + '-payload';
                var deleteUrl = (window.location.origin || (window.location.protocol + '//' + window.location.host)) + '/dashboard/user/openai/documents/delete/image/' + (item.slug || '');
                card.setAttribute('data-id', String(item.id));
                card.setAttribute('data-generator', (item.response || '').toLowerCase());
                card.classList.remove('lqd-is-loading');
                var imgEl = card.querySelector('.lqd-image-result-img');
                if (imgEl) {
                    imgEl.id = imgId;
                    imgEl.src = item.img || item.output_url || item.output || '';
                    imgEl.alt = item.title || item.input || '';
                }
                var payloadBtn = card.querySelector('.lqd-image-result-view');
                if (payloadBtn) {
                    payloadBtn.id = payloadId;
                    payloadBtn.setAttribute('data-payload', JSON.stringify(item));
                }
                var downloadBtn = card.querySelector('.lqd-image-result-download');
                if (downloadBtn) {
                    downloadBtn.onclick = function(e) {
                        e.preventDefault();
                        var pl = card.querySelector('.lqd-image-result-view[data-payload]');
                        var d = pl ? JSON.parse(pl.getAttribute('data-payload') || '{}') : {};
                        if (typeof downloadImage === 'function') downloadImage(d.output_url || d.output || '', d.slug || 'image');
                    };
                }
                var deleteBtn = card.querySelector('.lqd-image-result-delete');
                if (deleteBtn) deleteBtn.setAttribute('href', deleteUrl);
                var typeLabel = card.querySelector('.lqd-image-result-type');
                if (typeLabel) typeLabel.textContent = item.response === 'ZI' ? 'Pyxal' : (item.response === 'GI' ? 'GPT Image' : (item.response || ''));
                var titleEl = card.querySelector('.lqd-image-result-title');
                if (titleEl) {
                    var input = (item.input || '').substring(0, 30);
                    if ((item.input || '').length > 30) input += '...';
                    titleEl.textContent = input;
                    titleEl.setAttribute('title', item.input || '');
                }
                container.insertBefore(node, container.firstChild);
                if (typeof refreshFsLightbox === 'function') refreshFsLightbox();
            }
            function buildFailedCard(item) {
                var deleteUrl = (window.location.origin || (window.location.protocol + '//' + window.location.host)) + '/dashboard/user/openai/documents/delete/image/' + (item.slug || '');
                var failMsg = item.fail_msg || '';
                var msgHtml = failMsg ? '<p class="mt-1 break-words text-[11px] font-medium text-foreground/60" style="word-break:break-word;">' + failMsg.substring(0, 120).replace(/\n/g, '<br>') + '</p>' : '';
                var div = document.createElement('div');
                div.className = 'image-result group w-full';
                div.setAttribute('data-id', String(item.id));
                div.setAttribute('data-generator', (item.response || '').toLowerCase());
                div.setAttribute('data-status', 'FAILED');
                div.innerHTML = '<div class="lqd-image-result-fig relative mb-3 aspect-square overflow-hidden rounded-lg shadow-md bg-red-50 flex flex-col items-center justify-center p-4 text-center">'
                    + '<svg class="mx-auto mb-2 size-8 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
                    + '<span class="text-xs font-semibold text-red-500">{{ __('Failed') }}</span>'
                    + msgHtml
                    + '<div class="mt-3"><a class="lqd-image-result-delete delete inline-flex size-8 items-center justify-center rounded-full bg-white text-foreground hover:bg-red-500 hover:text-white shadow-sm" href="' + deleteUrl + '" onclick="return confirm(\'{{ __('Are you sure?') }}\')" title="{{ __('Delete') }}">'
                    + '<svg xmlns="http://www.w3.org/2000/svg" class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>'
                    + '</a></div>'
                    + '</div>'
                    + '<p class="lqd-image-result-title mb-1 w-full overflow-hidden overflow-ellipsis whitespace-nowrap text-heading-foreground/50 text-xs">'
                    + ((item.input || '').substring(0, 30) + ((item.input || '').length > 30 ? '...' : ''))
                    + '</p>';
                return div;
            }
            function updateImageFromStatus(item) {
                var wrapperEl = document.querySelector('.image-result[data-id="' + item.id + '"]');
                if (!wrapperEl) {
                    appendImageResultFromStatus(item);
                    return;
                }
                if (item.status === 'FAILED') {
                    var failedCard = buildFailedCard(item);
                    wrapperEl.parentNode.replaceChild(failedCard, wrapperEl);
                    return;
                }
                var imgEl = wrapperEl.querySelector('#img-' + item.response + '-' + item.id);
                var payloadEl = wrapperEl.querySelector('#img-' + item.response + '-' + item.id + '-payload');
                if (imgEl) {
                    imgEl.src = item.img || item.output_url || item.output || '';
                    imgEl.alt = item.title || item.input || '';
                }
                if (payloadEl) {
                    payloadEl.setAttribute('data-payload', JSON.stringify(item));
                }
                wrapperEl.classList.remove('lqd-is-loading');
                if (typeof refreshFsLightbox === 'function') {
                    refreshFsLightbox();
                }
            }
            document.addEventListener('DOMContentLoaded', function() {
                // Frequent enough for queued jobs (MJAPI, FAL, Kie) to finish without a full reload
                setInterval(fetchImageStatus, 5000);
            });
        })();

        var resizedImage;

        function handleTabClick(type) {
            stablediffusionType = type;
            let imageResolution = document.getElementById("image_resolution");
            let negativePrompt = document.getElementById("negative_prompt");
            let clipGuidancePreset = document.getElementById("clip_guidance_preset");
            imageResolution.disabled = false;
            negativePrompt.disabled = false;
            clipGuidancePreset.disabled = false;
            switch (type) {
                case 'text-to-image':
                    break;
                case 'image-to-image':
                    clipGuidancePreset.value = "";
                    clipGuidancePreset.disabled = true;
                    break;
                case 'upscale':
                    imageResolution.disabled = true;
                    clipGuidancePreset.value = "";
                    clipGuidancePreset.disabled = true
                    break;
                case 'multi-prompt':
                    negativePrompt.disabled = true;
                    break;
            }
        }

        function handleAddPrompt() {
            const mulPromptsContainer = document.querySelector('.multi-prompts')
            const promptTemplate = document.querySelector('#prompt-template').content.cloneNode(true)
            const removeBtn = promptTemplate.querySelector('[data-toggle="remove-parent"]')
            removeBtn.addEventListener('click', (e) => {
                event.preventDefault();
                e.currentTarget.parentElement.remove();
            })
            mulPromptsContainer.append(promptTemplate)
        }

        function dropHandler(ev, id) {
            // Prevent default behavior (Prevent file from being opened)
            ev.preventDefault();
            $('#' + id)[0].files = ev.dataTransfer.files;
            $('#' + id).prev().find(".file-name").text(ev.dataTransfer.files[0].name);
        }

        function dragOverHandler(ev) {
            // Prevent default behavior (Prevent file from being opened)
            ev.preventDefault();
        }

        function handleFileSelect(id) {
            $('#' + id).prev().find(".file-name").text($('#' + id)[0].files[0].name);
        }

        function resizeImage(e) {
            var file;
            if (stablediffusionType == 'image-to-image') {
                file = $("#img2img_src")[0].files[0];
            } else if (stablediffusionType == 'upscale') {
                file = $("#upscale_src")[0].files[0];
            }
            if (file == undefined) return;
            var reader = new FileReader();
            reader.onload = function(event) {
                var img = new Image();
                img.onload = function() {
                    var canvas = document.createElement('canvas');
                    var ctx = canvas.getContext("2d");
                    const img_size = $("#image_resolution").val();
                    let w = Number(img_size.split("x")[0]);
                    let h = Number(img_size.split("x")[1]);
                    if (stablediffusionType == 'upscale') {
                        if (this.width % 64 != 0) {
                            w = Math.floor(this.width / 64) * 64 + 64;
                        } else {
                            w = this.width;
                        }
                        if (this.height % 64 != 0) {
                            h = Math.floor(this.height / 64) * 64 + 64;
                        } else {
                            h = this.height;
                        }
                        if (w * h >= 1024 * 1024) {
                            let s = Math.min(w, h);
                            let b = Math.max(w, h);
                            let a = b / s;
                            let x = Math.sqrt(1024 * 1024 / a);
                            if (s == w) {
                                w = Math.floor(x / 64) * 64;
                                h = Math.floor(x * a / 64) * 64;
                            }
                        }
                    }
                    canvas.width = w;
                    canvas.height = h;
                    var ctx = canvas.getContext("2d");
                    ctx.drawImage(img, 0, 0, w, h);
                    var dataurl = canvas.toDataURL("image/png");
                    var byteString = atob(dataurl.split(',')[1]);
                    var mimeString = dataurl.split(',')[0].split(':')[1].split(';')[0];
                    var ab = new ArrayBuffer(byteString.length);
                    var ia = new Uint8Array(ab);
                    for (var i = 0; i < byteString.length; i++) {
                        ia[i] = byteString.charCodeAt(i);
                    }
                    var blob = new Blob([ab], {
                        type: mimeString
                    });
                    resizedImage = new File([blob], file.name);
                }
                img.src = event.target.result;
            }
            reader.readAsDataURL(file);
        }

        document.getElementById("img2img_src")?.addEventListener('change', resizeImage);
        document.getElementById("upscale_src")?.addEventListener('change', resizeImage);
        document.getElementById("image_resolution")?.addEventListener('change', resizeImage);
        // document.getElementById("image_model").addEventListener('change', dallEModelChange);

        (() => {
            "use strict";

            const itemsPerPage = {{ $items_per_page }};
            let offset = itemsPerPage; // Declare offset globally
            let totalItems = {{ $total_items }};
            let nextCount = Math.min(totalItems - itemsPerPage, itemsPerPage);
            let loadingQueue = [];

            const imageContainer = document.querySelector('.image-results');
            const loadMoreTrigger = document.querySelector('.lqd-load-more-trigger');
            const imageResultTemplate = document.querySelector('#image_result');
            const loadMoreObserver = new IntersectionObserver(([entry], observer) => {
                if (entry.isIntersecting) {
                    if (loadMoreTrigger.classList.contains('lqd-is-loading')) return;
                    createSkeleton(imageResultTemplate, nextCount);
                    lazyLoadImages()
                }
            }, {
                threshold: [1]
            });

            loadMoreTrigger && loadMoreObserver.observe(loadMoreTrigger);

            function createSkeleton(template, limit = 5) {
                const skeletonTemplates = [];
                for (let i = 0; i < limit; i++) {
                    const skeleton = template.content.cloneNode(true);
                    skeletonTemplates.push(skeleton);
                    imageContainer.append(skeleton);
                    loadingQueue.push(imageContainer.lastElementChild);
                }

                return skeletonTemplates;
            }

            function limitText(text, limit = 30, end = '...') {
                if (typeof text !== 'string') return '';
                return text.length > limit ? text.slice(0, limit) + end : text;
            }


            function lazyLoadImages() {
                loadMoreTrigger.classList.add('lqd-is-loading');

                fetch(`{{ route('dashboard.user.openai.lazyloadimage') }}?offset=${offset}&post_type={{ $openai->slug }}`)
                    .then(response => response.json())
                    .then(data => {
                        const images = data.images;
                        const currenturl = window.location.href;
                        const server = currenturl.split('/')[0];

                        nextCount = Math.min(data.count_remaining, itemsPerPage);

                        images.forEach((image, index) => {
                            const imageResultTemplate = loadingQueue[index];
                            const delete_url = `${server}/dashboard/user/openai/documents/delete/image/${image.slug}`;

                            imageResultTemplate.setAttribute('data-id', image.id);
                            imageResultTemplate.setAttribute('data-generator', image.response == "SD" ? "sd" : "de");
                            imageResultTemplate.querySelector('.lqd-image-result-img').setAttribute('src', image.thumbnail);
                            imageResultTemplate.querySelector('.lqd-image-result-type').innerHTML = image.response == "SD" ? "SD" : "DE";
                            imageResultTemplate.querySelector('.lqd-image-result-view').setAttribute('data-payload', JSON.stringify(image));

                            imageResultTemplate.querySelector('.lqd-image-result-delete').setAttribute('href', delete_url);
                            const downloadBtn = imageResultTemplate.querySelector('.lqd-image-result-download');
                            if (downloadBtn) {
                                // Prioritize output_url (cloud storage) over output (local path)
                                const imageUrl = image.output_url || image.output || '';
                                downloadBtn.setAttribute('data-image-url', imageUrl);
                                downloadBtn.setAttribute('data-image-slug', image.slug || 'image');
                                downloadBtn.onclick = function(e) {
                                    e.preventDefault();
                                    const url = this.getAttribute('data-image-url');
                                    const slug = this.getAttribute('data-image-slug');
                                    if (url && typeof downloadImage === 'function') {
                                        downloadImage(url, slug);
                                    }
                                };
                            }
                            imageResultTemplate.querySelector('.lqd-image-result-title').setAttribute('title', image.input);
                            imageResultTemplate.querySelector('.lqd-image-result-title').innerText = limitText(image.input, 30, '...');

                            imageResultTemplate.classList.remove('lqd-is-loading');
                        });

                        loadingQueue = [];

                        // Update the offset for the next lazy loading request
                        offset += images.length;
                        // Refresh lightbox, check if there are more images
                        refreshFsLightbox();

                        loadMoreTrigger.classList.remove('lqd-is-loading');

                        if (data.count_remaining <= 0) {
                            loadMoreTrigger.setAttribute('data-all-loaded', 'true');
                            loadMoreObserver.disconnect();
                        } else {
                            // check if loadMoreTrigger is in view. if it is load more images
                            if (loadMoreTrigger.getBoundingClientRect().top <= window.innerHeight) {
                                createSkeleton(imageResultTemplate, nextCount);
                                lazyLoadImages();
                            }
                        }

                    });
            }
        })();

        // Handle per page change
        function changePerPage(value) {
            const url = new URL(window.location.href);
            url.searchParams.set('per_page', value);
            url.searchParams.delete('page'); // Reset to first page when changing per page
            window.location.href = url.toString();
        }

        // Download image function - handles both same-origin and cross-origin URLs (including cloud storage)
        function downloadImage(url, filename) {
            if (!url) {
                console.error('No URL provided for download');
                toastr.error('Unable to download image: URL is missing');
                return;
            }

            // Ensure filename has proper extension
            let downloadFilename = filename || 'image';
            if (!downloadFilename.match(/\.(jpg|jpeg|png|gif|webp|svg)$/i)) {
                // Try to get extension from URL
                const urlPath = url.split('?')[0].split('#')[0]; // Remove query params and hash
                const urlExtension = urlPath.split('.').pop()?.toLowerCase();
                if (urlExtension && ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(urlExtension)) {
                    downloadFilename += '.' + urlExtension;
                } else {
                    // Default to png if extension cannot be determined
                    downloadFilename += '.png';
                }
            }

            // Convert relative URLs to absolute (cloud storage URLs are already absolute)
            let absoluteUrl = url;
            if (!url.startsWith('http://') && !url.startsWith('https://') && !url.startsWith('//')) {
                if (url.startsWith('/')) {
                    absoluteUrl = window.location.origin + url;
                } else {
                    absoluteUrl = window.location.origin + '/' + url;
                }
            }

            // For cloud storage URLs (S3, R2, etc.) or cross-origin URLs, always use fetch
            // This ensures CORS headers are properly handled
            const isCloudStorage = absoluteUrl.includes('amazonaws.com') || 
                                   absoluteUrl.includes('cloudfront.net') ||
                                   absoluteUrl.includes('r2.cloudflarestorage.com') ||
                                   absoluteUrl.includes('storage.pyxa.ai') ||
                                   absoluteUrl.includes('s3.') ||
                                   !absoluteUrl.startsWith(window.location.origin);

            if (isCloudStorage) {
                // For cloud storage, always use fetch to handle CORS properly
                fetch(absoluteUrl, {
                    mode: 'cors',
                    cache: 'no-cache'
                })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }
                        return response.blob();
                    })
                    .then(blob => {
                        const blobUrl = window.URL.createObjectURL(blob);
                        const link = document.createElement('a');
                        link.href = blobUrl;
                        link.download = downloadFilename;
                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);
                        // Clean up the blob URL after a short delay
                        setTimeout(() => {
                            window.URL.revokeObjectURL(blobUrl);
                        }, 100);
                    })
                    .catch(error => {
                        console.error('Download failed:', error);
                        toastr.error('Failed to download image. Opening in new tab...');
                        // Fallback: open in new tab
                        window.open(absoluteUrl, '_blank');
                    });
                return;
            }

            // For same-origin URLs, try native download first
            try {
                const urlObj = new URL(absoluteUrl);
                if (urlObj.origin === window.location.origin) {
                    const link = document.createElement('a');
                    link.href = absoluteUrl;
                    link.download = downloadFilename;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    return;
                }
            } catch (e) {
                // URL parsing failed, continue with fetch method
            }

            // Fallback: use fetch for any other cases
            fetch(absoluteUrl)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.blob();
                })
                .then(blob => {
                    const blobUrl = window.URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = blobUrl;
                    link.download = downloadFilename;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    setTimeout(() => {
                        window.URL.revokeObjectURL(blobUrl);
                    }, 100);
                })
                .catch(error => {
                    console.error('Download failed:', error);
                    toastr.error('Failed to download image. Opening in new tab...');
                    window.open(absoluteUrl, '_blank');
                });
        }
    </script>
    @includeIf('midjourney::midjourney-script')
    @includeFirst(['flux-pro::flux-pro-script', 'panel.user.openai.includes.flux-pro-script', 'vendor.empty'])
    @includeFirst(['ideogram::ideogram-script', 'panel.user.openai.includes.ideogram-script', 'vendor.empty'])
	@includeIf('nano-banana::nano-banana-script')
	@includeIf('nano-banana::nano-banana-pro-script')
	@includeIf('nano-banana::nano-banana-2-script')
    @include('pyxal::z-image-script')
    @include('panel.user.openai.components.generator_image_gpt_image_15_script')
    @include('panel.user.openai.components.generator_image_gpt_image_15_t2i_script')
    @include('panel.user.openai.components.generator_image_ideogram_v3_script')
    @include('panel.user.openai.components.generator_image_ideogram_character_script')
	@include('panel.user.openai.components.generator_image_imagen4_script')
	@include('panel.user.openai.components.generator_image_imagen4_fast_script')
	@includeIf('see-dream-v4::see-dream-v4-script')
@endpush
