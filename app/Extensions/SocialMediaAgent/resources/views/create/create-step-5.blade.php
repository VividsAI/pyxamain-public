@php
    use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;

    $languagesConfig = config('openai_languages', []);
    $fallbackLanguages = [
		'en-GB' => 'English (UK)',
        'ar-AE' => 'Arabic',
        'az-AZ' => 'Azerbaijani (Azerbaijan)',
        'cmn-CN' => 'Chinese (Mandarin)',
        'hr-HR' => 'Croatian (Croatia)',
        'cs-CZ' => 'Czech (Czech Republic)',
        'da-DK' => 'Danish (Denmark)',
        'nl-NL' => 'Dutch (Netherlands)',
        'en-US' => 'English (USA)',
        'et-EE' => 'Estonian (Estonia)',
        'fi-FI' => 'Finnish (Finland)',
        'fr-FR' => 'French (France)',
        'de-DE' => 'German (Germany)',
        'el-GR' => 'Greek (Greece)',
        'he-IL' => 'Hebrew (Israel)',
        'hi-IN' => 'Hindi (India)',
        'hu-HU' => 'Hungarian (Hungary)',
        'is-IS' => 'Icelandic (Iceland)',
        'id-ID' => 'Indonesian (Indonesia)',
        'it-IT' => 'Italian (Italy)',
        'ja-JP' => 'Japanese (Japan)',
        'kk-KZ' => 'Kazakh (Kazakhstan)',
        'ko-KR' => 'Korean (South Korea)',
        'lt-LT' => 'Lithuanian (Lithuania)',
        'ms-MY' => 'Malay (Malaysia)',
        'mk-MK' => 'Macedonian (North Macedonia)',
        'nb-NO' => 'Norwegian (Norway)',
        'fa_IR' => 'Persian',
        'pl-PL' => 'Polish (Poland)',
        'pt-BR' => 'Portuguese (Brazil)',
        'pt-PT' => 'Portuguese (Portugal)',
        'ro-RO' => 'Romanian (Romania)',
        'ru-RU' => 'Russian (Russia)',
        'sk-SK' => 'Slovak (Slovakia)',
        'sl-SI' => 'Slovenian (Slovenia)',
        'es-ES' => 'Spanish (Spain)',
        'es-MX' => 'Spanish (Mexico)',
        'sw-KE' => 'Swahili (Kenya)',
        'sv-SE' => 'Swedish (Sweden)',
        'tr-TR' => 'Turkish (Turkey)',
        'th-TH' => 'Thai (Thailand)',
        'vi-VN' => 'Vietnamese (Vietnam)',
        'uk-UA' => 'Ukrainian (Ukraine)',
    ];

    $languages = collect(! empty($languagesConfig) ? $languagesConfig : $fallbackLanguages)
        ->mapWithKeys(fn ($label, $code) => [$code => __($label)])
        ->toArray();
    $tones = [
        'professional' => __('Professional'),
        'friendly' => __('Friendly'),
        'casual' => __('Casual'),
        'formal' => __('Formal'),
        'humorous' => __('Humorous'),
    ];

    $publishing_types = collect(\App\Extensions\SocialMedia\System\Enums\PostTypeEnum::cases())
        ->mapWithKeys(fn ($type) => [
            $type->value => $type->labelForPlatform(),
        ])
        ->all();

    $plan_label = __('Weekly');

@endphp

<div
    class="col-start-1 col-end-1 row-start-1 row-end-1 w-full transition duration-300"
    x-show="currentStep === 4"
    x-transition:enter-start="opacity-0 translate-x-3 blur-sm"
    x-transition:enter-end="opacity-100 translate-x-0 blur-0"
    x-transition:leave-start="opacity-100 translate-x-0 blur-0"
    x-transition:leave-end="opacity-0 -translate-x-3 blur-sm"
    x-cloak
>
    <h2 class="mb-9 text-center text-[24px] font-medium leading-[1.2em]">
        <span class="block text-[0.875em] opacity-50">
            @lang('Let’s fine tune your strategy.')
        </span>
        @lang('Let’s personalize your experience.')
    </h2>

    <div class="flex flex-col gap-5 rounded-[20px] border px-5 py-7">
        <div class="space-y-1">
            <label class="flex cursor-pointer select-none items-center justify-between gap-4">
                <span class="inline-flex min-w-0 items-center gap-1.5 text-xs font-medium text-heading-foreground">
                    {{ __('Include Images') }}
                    <x-info-tooltip
                        class="shrink-0"
                        text="{{ __('Generate AI images for feed posts, stories, and carousels. Images and video cannot be enabled at the same time.') }}"
                    />
                </span>
                <input
                    type="checkbox"
                    class="lqd-input peer h-[18px] w-[34px] shrink-0 cursor-pointer appearance-none border-2 border-input-border bg-left bg-no-repeat transition-all [background-size:1.3rem] [--input-rounded-multiplier:5] checked:border-heading-foreground checked:bg-right checked:bg-heading-foreground focus:ring focus:ring-secondary disabled:cursor-not-allowed disabled:opacity-50 lqd-input-sm lqd-input-switcher lqd-input-switcher-fill dark:checked:border-label dark:checked:bg-label dark:focus:ring-foreground/10"
                    x-model="formData.has_image"
                    ::disabled="formData.has_video || ['reel', 'spotlight', 'video', 'shorts'].includes(formData.publishing_type)"
                    @change="if (formData.has_image) { formData.has_video = false; } pruneInvalidPlatforms();"
                />
            </label>
            <p
                class="mb-0 text-2xs leading-relaxed text-foreground/50"
                x-show="['reel', 'spotlight', 'video', 'shorts'].includes(formData.publishing_type)"
                x-cloak
            >
                @lang('Unavailable for this post type.')
            </p>
        </div>

        <div class="space-y-1">
            <label class="flex cursor-pointer select-none items-center justify-between gap-4">
                <span class="inline-flex min-w-0 items-center gap-1.5 text-xs font-medium text-heading-foreground">
                    {{ __('Include Video') }}
                    <x-info-tooltip
                        class="shrink-0"
                        text="{{ __('Generate AI videos for posts. Required for Reels, Spotlight, and YouTube. Images and video cannot be enabled at the same time.') }}"
                    />
                </span>
                <input
                    type="checkbox"
                    class="lqd-input peer h-[18px] w-[34px] shrink-0 cursor-pointer appearance-none border-2 border-input-border bg-left bg-no-repeat transition-all [background-size:1.3rem] [--input-rounded-multiplier:5] checked:border-heading-foreground checked:bg-right checked:bg-heading-foreground focus:ring focus:ring-secondary disabled:cursor-not-allowed disabled:opacity-50 lqd-input-sm lqd-input-switcher lqd-input-switcher-fill dark:checked:border-label dark:checked:bg-label dark:focus:ring-foreground/10"
                    x-model="formData.has_video"
                    ::disabled="formData.has_image || ['reel', 'spotlight', 'video', 'shorts'].includes(formData.publishing_type)"
                    @change="if (formData.has_video) { formData.has_image = false; } pruneInvalidPlatforms();"
                />
            </label>
            <p
                class="mb-0 text-2xs leading-relaxed text-foreground/50"
                x-show="['reel', 'spotlight', 'video', 'shorts'].includes(formData.publishing_type)"
                x-cloak
            >
                @lang('Required for this post type.')
            </p>
        </div>

        <div class="space-y-3">
            <x-forms.input
                class:label="flex-row-reverse justify-between text-heading-foreground text-xs font-medium select-none"
                type="checkbox"
                label="{!! __('Include Hashtags & Emoji') !!}"
                size="sm"
                switcher
                switcherFill
                ::checked="formData.include_hashtags || formData.include_emoji"
                @change="formData.include_hashtags = formData.include_emoji = $el.checked"
            />

            <div>
                <label
                    class="flex items-center justify-between gap-1 text-xs font-medium text-heading-foreground"
                    x-show="formData.include_hashtags"
                    x-collapse
                >
                    @lang('Number of Hashtags')

                    <input
                        class="lqd-input-stepper h-8 w-14 shrink-0 rounded-md border text-center"
                        type="number"
                        min="0"
                        max="30"
                        x-model.number="formData.hashtag_count"
                    />
                </label>
            </div>

        </div>

        <div
            class="relative"
            @click.outside="dropdownOpen = false"
            x-data='{
                languages: @json($languages),
                dropdownOpen: false,
                searchStr: ""
            }'
        >
            <div
                class="relative flex cursor-pointer select-none flex-col gap-2 rounded-[10px] border border-transparent bg-foreground/5 px-6 py-2 backdrop-blur-xl transition-all"
                :class="{ 'rounded-b-none border-foreground/5': dropdownOpen }"
                @click.prevent="dropdownOpen = !dropdownOpen"
            >
                <p class="mb-0 text-2xs font-medium text-foreground/50">
                    @lang('Languages')
                </p>
                <p
                    class="mb-0 text-xs font-medium text-heading-foreground"
                    x-text="languages[formData.language]"
                ></p>
                <x-tabler-chevron-down class="absolute end-4 top-1/2 size-4 -translate-y-1/2" />
            </div>

            <div
                class="absolute inset-x-0 top-full z-5 flex origin-top max-h-80 flex-col gap-1 overflow-y-auto rounded-b-[10px] border border-t-0 border-foreground/5 bg-background/50 p-4 backdrop-blur-xl transition"
                x-show="dropdownOpen"
                x-transition:enter-start="opacity-0 scale-95 blur-sm"
                x-transition:enter-end="opacity-100 scale-100 blur-0"
                x-transition:leave-start="opacity-100 scale-100 blur-0"
                x-transition:leave-end="opacity-0 scale-95 blur-sm"
                x-trap="dropdownOpen"
                style="overscroll-behavior: contain;"
            >
                <x-forms.input
                    class:container="mb-2 w-full"
                    type="search"
                    x-model="searchStr"
                    placeholder="{{ __('Search for languages') }}"
                />
                @foreach ($languages as $key => $label)
                    <button
                        class="w-full rounded-lg border border-foreground/5 bg-background/90 px-4 py-2 text-start text-heading-foreground backdrop-blur-sm transition hover:z-1 hover:scale-[1.02] hover:shadow-lg hover:shadow-black/5 focus-visible:z-1 focus-visible:scale-[1.02] focus-visible:shadow-lg focus-visible:shadow-black/5"
                        data-key="{{ $key }}"
                        data-label="{{ $label }}"
                        type="button"
                        x-show="searchStr === '' || $el.dataset.key.toLowerCase().includes(searchStr.toLowerCase()) || $el.dataset.label.toLowerCase().includes(searchStr.toLowerCase())"
                        @click.prevent="formData.language = '{{ $key }}'; dropdownOpen = false;"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="relative flex select-none flex-col gap-2 rounded-[10px] border border-transparent bg-foreground/5 px-6 py-2 backdrop-blur-xl">
            <p class="mb-0 text-2xs font-medium text-foreground/50">
                @lang('Plan')
            </p>
            <p class="mb-0 text-xs font-medium text-heading-foreground">
                {{ $plan_label }}
            </p>
        </div>

        <div
            class="relative"
            @click.outside="dropdownOpen = false"
            x-data='{
                tones: @json($tones),
                dropdownOpen: false,
                searchStr: ""
            }'
        >
            <div
                class="relative flex cursor-pointer select-none flex-col gap-2 rounded-[10px] border border-transparent bg-foreground/5 px-6 py-2 backdrop-blur-xl transition-all"
                :class="{ 'rounded-t-none border-foreground/5': dropdownOpen }"
                @click.prevent="dropdownOpen = !dropdownOpen"
            >
                <p class="mb-0 text-2xs font-medium text-foreground/50">
                    @lang('Tone')
                </p>
                <p
                    class="mb-0 text-xs font-medium text-heading-foreground"
                    x-text="tones[formData.tone]"
                ></p>
                <x-tabler-chevron-down class="absolute end-4 top-1/2 size-4 -translate-y-1/2" />
            </div>

            <div
                class="absolute inset-x-0 bottom-full z-5 flex origin-bottom flex-wrap gap-px rounded-t-[10px] border border-t-0 border-foreground/5 bg-background/50 p-4 backdrop-blur-xl transition"
                x-show="dropdownOpen"
                x-transition:enter-start="opacity-0 scale-95 blur-sm"
                x-transition:enter-end="opacity-100 scale-100 blur-0"
                x-transition:leave-start="opacity-100 scale-100 blur-0"
                x-transition:leave-end="opacity-0 scale-95 blur-sm"
                x-trap="dropdownOpen"
            >
                <x-forms.input
                    class:container="mb-2 w-full"
                    type="search"
                    x-model="searchStr"
                    placeholder="{{ __('Search for tones') }}"
                />
                @foreach ($tones as $key => $label)
                    <button
                        class="w-full rounded-lg border border-foreground/5 bg-background/90 px-4 py-2 text-start text-heading-foreground backdrop-blur-sm transition hover:z-1 hover:scale-[1.02] hover:shadow-lg hover:shadow-black/5 focus-visible:z-1 focus-visible:scale-[1.02] focus-visible:shadow-lg focus-visible:shadow-black/5"
                        data-key="{{ $key }}"
                        data-label="{{ $label }}"
                        type="button"
                        x-show="searchStr === '' || $el.dataset.key.toLowerCase().includes(searchStr.toLowerCase()) || $el.dataset.label.toLowerCase().includes(searchStr.toLowerCase())"
                        @click.prevent="formData.tone = '{{ $key }}'; dropdownOpen = false;"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div
            class="relative"
            @click.outside="dropdownOpen = false"
            x-data='{
                publishingTypes: @json($publishing_types),
                dropdownOpen: false
            }'
        >
            <div
                class="relative flex cursor-pointer select-none flex-col gap-2 rounded-[10px] border border-transparent bg-foreground/5 px-6 py-2 backdrop-blur-xl transition-all"
                :class="{ 'rounded-b-none border-foreground/5': dropdownOpen }"
                @click.prevent="dropdownOpen = !dropdownOpen"
            >
                <p class="mb-0 text-2xs font-medium text-foreground/50">
                    @lang('Post Type')
                </p>
                <p
                    class="mb-0 text-xs font-medium text-heading-foreground"
                    x-text="publishingTypes[formData.publishing_type]"
                ></p>
                <x-tabler-chevron-down class="absolute end-4 top-1/2 size-4 -translate-y-1/2" />
            </div>

            <div
                class="absolute inset-x-0 top-full z-5 flex origin-top flex-wrap gap-px rounded-b-[10px] border border-t-0 border-foreground/5 bg-background/50 p-4 backdrop-blur-xl transition"
                x-show="dropdownOpen"
                x-transition:enter-start="opacity-0 scale-95 blur-sm"
                x-transition:enter-end="opacity-100 scale-100 blur-0"
                x-transition:leave-start="opacity-100 scale-100 blur-0"
                x-transition:leave-end="opacity-0 scale-95 blur-sm"
                x-trap="dropdownOpen"
            >
                @foreach ($publishing_types as $key => $label)
                    <button
                        class="w-full rounded-lg border border-foreground/5 bg-background/90 px-4 py-2 text-start text-heading-foreground backdrop-blur-sm transition hover:z-1 hover:scale-[1.02] hover:shadow-lg hover:shadow-black/5 focus-visible:z-1 focus-visible:scale-[1.02] focus-visible:shadow-lg focus-visible:shadow-black/5 disabled:cursor-not-allowed disabled:opacity-40"
                        type="button"
                        :disabled="!anyPlatformSupportsPublishingType('{{ $key }}')"
                        @click.prevent="formData.publishing_type = '{{ $key }}'; if (['reel', 'spotlight', 'video', 'shorts'].includes('{{ $key }}')) { formData.has_video = true; formData.has_image = false; } if ('{{ $key }}' === 'story' && !formData.has_image && !formData.has_video) { formData.has_image = true; } dropdownOpen = false; pruneInvalidPlatforms();"
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div class="mt-2">
        @include('social-media-agent::create.step-error', ['step' => 4])
    </div>

    <x-button
        class="mt-5 w-full bg-gradient-to-r from-gradient-from via-gradient-via to-gradient-to py-[18px] text-xs font-medium leading-none text-primary-foreground disabled:from-foreground/5 disabled:via-foreground/5 disabled:to-foreground/5"
        type="button"
        @click.prevent="nextStep()"
    >
        @lang('Continue')
        <x-tabler-arrow-right class="size-4" />
    </x-button>
</div>
