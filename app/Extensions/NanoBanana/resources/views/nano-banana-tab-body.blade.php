<div
    class="lqd-image-generator-tabs-content lqd-image-generator-flux-pro"
    :class="{ 'hidden': activeGenerator !== 'nano-banana' }"
>

    <form
        class="lqd-image-generator-flux-pro-form flex flex-col items-start gap-4"
        id="openai_generator_form"
        onsubmit="return sendNanoBananaGeneratorForm();"
    >
        <h3
            class="flex w-full flex-wrap items-center gap-2"
            :class="{ 'hidden': activeGenerator !== 'nano-banana' }"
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

        {{-- Image-to-Image --}}
        <div
            class="lqd-tabs-content mt-5 flex flex-col items-start gap-4 w-full"
        >
            <x-forms.input
                class="h-14 resize-none overflow-hidden rounded-full bg-background px-6 py-4 text-heading-foreground shadow-sm placeholder:text-foreground/50 max-md:min-h-32 max-md:rounded-md"
                id="nano_banana_img2img_description"
                container-class="w-full"
                name="description"
                type="textarea"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
            />

            {{-- Parameters --}}
            <div class="flex w-full flex-wrap gap-4 mt-4">
                <div class="flex flex-col gap-2">
                    <label for="nano_banana_img2img_output_format" class="text-sm font-medium text-heading-foreground">
                        {{ __('Output Format') }}
                    </label>
                    <select
                        id="nano_banana_img2img_output_format"
                        name="output_format"
                        class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                    >
                        <option value="png">PNG</option>
                        <option value="jpeg">JPEG</option>
                    </select>
                </div>

                <div class="flex flex-col gap-2">
                    <label for="nano_banana_img2img_image_size" class="text-sm font-medium text-heading-foreground">
                        {{ __('Image Size') }}
                    </label>
                    <select
                        id="nano_banana_img2img_image_size"
                        name="image_size"
                        class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                    >
                        <option value="auto">{{ __('Auto') }}</option>
                        <option value="1:1">1:1 (Square)</option>
                        <option value="9:16">9:16 (Portrait)</option>
                        <option value="16:9">16:9 (Landscape)</option>
                        <option value="3:4">3:4</option>
                        <option value="4:3">4:3</option>
                        <option value="3:2">3:2</option>
                        <option value="2:3">2:3</option>
                        <option value="5:4">5:4</option>
                        <option value="4:5">4:5</option>
                        <option value="21:9">21:9 (Ultra Wide)</option>
                    </select>
                </div>
            </div>

            <x-button
                class="w-full"
                id="nano_banana_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5" />
            </x-button>
        </div>
    </form>
</div>
