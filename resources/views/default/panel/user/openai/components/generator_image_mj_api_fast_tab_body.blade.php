<div
    class="lqd-image-generator-tabs-content lqd-image-generator-mj-api-fast"
    :class="{ 'hidden': activeGenerator !== 'mj-api-fast' }"
>
    <form
        class="lqd-image-generator-mj-api-fast-form flex flex-col items-start gap-4"
        id="openai_generator_form_mj_api_fast"
        onsubmit="return sendMjApiFastGeneratorForm();"
    >
        <h3
            class="flex w-full flex-wrap items-center gap-2"
            :class="{ 'hidden': activeGenerator !== 'mj-api-fast' }"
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
            @if (setting('user_ai_image_prompt_library') == null || setting('user_ai_image_prompt_library'))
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

        <div class="lqd-image-generator-inputs-wrap relative mt-5 w-full">
            <x-forms.input
                class="lqd-image-generator-prompt h-14 resize-none overflow-hidden rounded-full bg-background px-6 py-4 text-heading-foreground shadow-sm placeholder:text-foreground/50 max-md:min-h-32 max-md:rounded-md"
                id="mj_api_fast_prompt"
                type="textarea"
                name="description"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
            />
            <x-button
                class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                id="mj_api_fast_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5" />
            </x-button>
        </div>

    <div class="mt-4 grid w-full gap-4 md:grid-cols-3">
        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_aspect_ratio" class="text-sm font-medium text-heading-foreground">
                {{ __('Aspect Ratio') }}
            </label>
            <select
                id="mj_api_fast_aspect_ratio"
                name="mj_api_fast_aspect_ratio"
                class="form-select w-full"
            >
                <option value="1:2">1:2</option>
                <option value="9:16">9:16</option>
                <option value="2:3">2:3</option>
                <option value="3:4">3:4</option>
                <option value="5:6">5:6</option>
                <option value="6:5">6:5</option>
                <option value="4:3">4:3</option>
                <option value="3:2">3:2</option>
                <option value="1:1" selected>1:1</option>
                <option value="16:9">16:9</option>
                <option value="2:1">2:1</option>
            </select>
        </div>

        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_version" class="text-sm font-medium text-heading-foreground">
                {{ __('Version') }}
            </label>
            <select
                id="mj_api_fast_version"
                name="mj_api_fast_version"
                class="form-select w-full"
            >
                <option value="7">Version 7</option>
                <option value="6.1">Version 6.1</option>
                <option value="6">Version 6</option>
                <option value="5.2">Version 5.2</option>
                <option value="5.1">Version 5.1</option>
                <option value="niji6">Niji 6</option>
                <option value="niji7">Niji 7</option>
            </select>
        </div>

        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_stylization" class="text-sm font-medium text-heading-foreground">
                {{ __('Stylization') }} (0–1000)
            </label>
            <input
                id="mj_api_fast_stylization"
                name="mj_api_fast_stylization"
                type="number"
                min="0"
                max="1000"
                step="1"
                class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                value="100"
            />
        </div>
    </div>

    <div class="mt-4 grid w-full gap-4 md:grid-cols-3">
        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_weirdness" class="text-sm font-medium text-heading-foreground">
                {{ __('Weirdness') }} (0–3000)
            </label>
            <input
                id="mj_api_fast_weirdness"
                name="mj_api_fast_weirdness"
                type="number"
                min="0"
                max="3000"
                step="1"
                class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                value="0"
            />
        </div>

        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_variety" class="text-sm font-medium text-heading-foreground">
                {{ __('Variety') }} (0–100)
            </label>
            <input
                id="mj_api_fast_variety"
                name="mj_api_fast_variety"
                type="number"
                min="0"
                max="100"
                step="1"
                class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                value="0"
            />
        </div>

        <div class="flex flex-col gap-2">
            <label for="mj_api_fast_enable_translation" class="text-sm font-medium text-heading-foreground">
                {{ __('Enable Translation') }}
            </label>
            <select
                id="mj_api_fast_enable_translation"
                name="mj_api_fast_enable_translation"
                class="form-select w-full"
            >
                <option value="0">{{ __('Disabled') }}</option>
                <option value="1">{{ __('Enabled') }}</option>
            </select>
        </div>
    </div>

    <div class="mt-4 flex w-full flex-col gap-2">
        <label for="mj_api_fast_watermark" class="text-sm font-medium text-heading-foreground">
            {{ __('Watermark') }}
        </label>
        <input
            id="mj_api_fast_watermark"
            name="mj_api_fast_watermark"
            type="text"
            class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
            placeholder="{{ __('my watermark') }}"
        />
    </div>
    </form>
</div>

