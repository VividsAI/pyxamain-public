<div
    class="lqd-image-generator-tabs-content lqd-image-generator-imagen4-fast"
    :class="{ 'hidden': activeGenerator !== 'imagen4-fast' }"
>
    <form
        class="lqd-image-generator-dalle-form flex flex-col items-start gap-4"
        id="openai_generator_form_imagen4_fast"
        onsubmit="return sendImagen4FastGeneratorForm();"
        x-data="{ imagen4FastAspectRatio: '1:1', imagen4FastSeed: '' }"
    >
        <h3 class="flex w-full flex-wrap items-center gap-2" :class="{ 'hidden': activeGenerator !== 'imagen4-fast' }">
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
                    <x-tabler-article class="size-6" stroke-width="1.5" />
                    <span class="md:hidden">{{ __('Browse prompt library') }}</span>
                </button>
            @endif
        </h3>

        <div class="lqd-image-generator-inputs-wrap relative w-full">
            <x-forms.input
                class="lqd-image-generator-prompt max-md:min-h-32 h-14 resize-none overflow-hidden rounded-full bg-background px-6 py-4 text-heading-foreground shadow-sm placeholder:text-foreground/50 max-md:rounded-md"
                id="description_imagen4_fast"
                type="textarea"
                name="description"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
                maxlength="5000"
            />
            <x-button
                class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                id="imagen4_fast_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5"/>
            </x-button>
        </div>
        <p class="text-xs text-foreground/60">{{ __('Max length: 5000 characters') }}</p>

        <div class="mt-4 flex flex-col gap-3 w-full">
            <label for="imagen4_fast_negative_prompt" class="text-sm font-medium text-heading-foreground">
                {{ __('Negative prompt') }} <span class="text-foreground/60">({{ __('optional') }})</span>
            </label>
            <textarea
                id="imagen4_fast_negative_prompt"
                name="imagen4_fast_negative_prompt"
                class="w-full min-h-20 rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground placeholder:text-foreground/50 focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                maxlength="5000"
                placeholder="{{ __('Describe what you want to exclude from the image...') }}"
                rows="2"
            ></textarea>
            <p class="text-xs text-foreground/60">{{ __('Max length: 5000 characters') }}</p>
        </div>

        <div class="mt-4 grid w-full gap-4 md:grid-cols-3">
            <div class="flex flex-col gap-2">
                <label for="imagen4_fast_aspect_ratio" class="text-sm font-medium text-heading-foreground">
                    {{ __('Aspect Ratio') }}
                </label>
                <select
                    id="imagen4_fast_aspect_ratio"
                    name="imagen4_fast_aspect_ratio"
                    x-model="imagen4FastAspectRatio"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="1:1">{{ __('1:1 (Square)') }}</option>
                    <option value="16:9">{{ __('16:9 (Widescreen)') }}</option>
                    <option value="9:16">{{ __('9:16 (Vertical)') }}</option>
                    <option value="3:4">{{ __('3:4 (Portrait)') }}</option>
                    <option value="4:3">{{ __('4:3 (Landscape)') }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-2">
                <label for="imagen4_fast_num_images" class="text-sm font-medium text-heading-foreground">
                    {{ __('Number of images') }}
                </label>
                <select
                    id="imagen4_fast_num_images"
                    name="imagen4_fast_num_images"
                    x-model="googleImagen4FastNumImages"
                    @change="$dispatch('active-generator-changed', 'google/imagen4-fast/' + ($event.target.value || '1'))"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                </select>
                <p class="text-xs text-foreground/60">{{ __('Images to generate per request.') }}</p>
            </div>
            <div class="flex flex-col gap-2">
                <label for="imagen4_fast_seed" class="text-sm font-medium text-heading-foreground">
                    {{ __('Seed') }} <span class="text-foreground/60">({{ __('optional') }})</span>
                </label>
                <input
                    type="number"
                    id="imagen4_fast_seed"
                    name="imagen4_fast_seed"
                    x-model="imagen4FastSeed"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                    placeholder="{{ __('Enter number...') }}"
                    min="0"
                    step="1"
                />
            </div>
        </div>
    </form>
</div>

