<div
    class="lqd-image-generator-tabs-content lqd-image-generator-ideogram-v3"
    :class="{ 'hidden': activeGenerator !== 'ideogram-v3' }"
>
    <form
        class="lqd-image-generator-dalle-form flex flex-col items-start gap-4"
        id="openai_generator_form_ideogram_v3"
        onsubmit="return sendIdeogramV3GeneratorForm();"
        x-data="{ ideogramV3ImageSize: 'square', ideogramV3Style: 'AUTO', ideogramV3ExpandPrompt: true, ideogramV3Seed: '' }"
    >
        <h3 class="flex w-full flex-wrap items-center gap-2" :class="{ 'hidden': activeGenerator !== 'ideogram-v3' }">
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
                id="description_ideogram_v3"
                type="textarea"
                name="description"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
                maxlength="5000"
            />
            <x-button
                class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                id="ideogram_v3_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5"/>
            </x-button>
        </div>
        <p class="text-xs text-foreground/60">{{ __('Max length: 5000 characters') }}</p>

        <div class="mt-4 flex flex-col gap-3 w-full">
            <label for="ideogram_v3_negative_prompt" class="text-sm font-medium text-heading-foreground">
                {{ __('Negative prompt') }} <span class="text-foreground/60">({{ __('optional') }})</span>
            </label>
            <textarea
                id="ideogram_v3_negative_prompt"
                name="ideogram_v3_negative_prompt"
                class="w-full min-h-20 rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground placeholder:text-foreground/50 focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                maxlength="5000"
                placeholder="{{ __('Describe what you want to exclude from the image...') }}"
                rows="2"
            ></textarea>
            <p class="text-xs text-foreground/60">{{ __('Max length: 5000 characters') }}</p>
        </div>

        <div class="mt-4 grid w-full gap-4 md:grid-cols-3">
            <div class="flex flex-col gap-2">
                <label for="ideogram_v3_rendering_speed" class="text-sm font-medium text-heading-foreground">
                    {{ __('Rendering speed') }}
                </label>
                <select
                    id="ideogram_v3_rendering_speed"
                    name="ideogram_v3_rendering_speed"
                    x-model="ideogramV3RenderingSpeed"
                    @change="$dispatch('active-generator-changed', 'ideogram/v3-text-to-image/' + $event.target.value)"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="TURBO">{{ __('Turbo') }}</option>
                    <option value="BALANCED">{{ __('Balanced') }}</option>
                    <option value="QUALITY">{{ __('Quality') }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-2">
                <label for="ideogram_v3_style" class="text-sm font-medium text-heading-foreground">
                    {{ __('Style') }}
                </label>
                <select
                    id="ideogram_v3_style"
                    name="ideogram_v3_style"
                    x-model="ideogramV3Style"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="AUTO">{{ __('Auto') }}</option>
                    <option value="GENERAL">{{ __('General') }}</option>
                    <option value="REALISTIC">{{ __('Realistic') }}</option>
                    <option value="DESIGN">{{ __('Design') }}</option>
                </select>
                <p class="text-xs text-foreground/60">{{ __('The style type to generate with.') }}</p>
            </div>
            <div class="flex flex-col gap-2">
                <label for="ideogram_v3_image_size" class="text-sm font-medium text-heading-foreground">
                    {{ __('Image size') }}
                </label>
                <select
                    id="ideogram_v3_image_size"
                    name="ideogram_v3_image_size"
                    x-model="ideogramV3ImageSize"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="square">{{ __('Square') }}</option>
                    <option value="square_hd">{{ __('Square HD') }}</option>
                    <option value="portrait_4_3">{{ __('Portrait 3:4') }}</option>
                    <option value="portrait_16_9">{{ __('Portrait 9:16') }}</option>
                    <option value="landscape_4_3">{{ __('Landscape 4:3') }}</option>
                    <option value="landscape_16_9">{{ __('Landscape 16:9') }}</option>
                </select>
                <p class="text-xs text-foreground/60">{{ __('The resolution of the generated image.') }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4 mt-4 w-full">
            <div class="flex flex-col gap-2 md:w-48">
                <label for="ideogram_v3_seed" class="text-sm font-medium text-heading-foreground">
                    {{ __('Seed') }} <span class="text-foreground/60">({{ __('optional') }})</span>
                </label>
                <input
                    type="number"
                    id="ideogram_v3_seed"
                    name="ideogram_v3_seed"
                    x-model="ideogramV3Seed"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                    placeholder="{{ __('e.g. 3') }}"
                    min="0"
                    step="1"
                />
                <p class="text-xs text-foreground/60">{{ __('Seed for the random number generator.') }}</p>
            </div>
            <div class="flex flex-col gap-2">
                <label class="flex cursor-pointer items-center gap-2 text-sm font-medium text-heading-foreground">
                    <input
                        type="checkbox"
                        id="ideogram_v3_expand_prompt"
                        name="ideogram_v3_expand_prompt"
                        x-model="ideogramV3ExpandPrompt"
                        value="1"
                        class="rounded border-foreground/20 text-primary focus:ring-primary"
                    />
                    {{ __('Expand prompt (MagicPrompt)') }}
                </label>
                <p class="text-xs text-foreground/60">{{ __('Use MagicPrompt to enhance the request.') }}</p>
            </div>
        </div>
    </form>
</div>
