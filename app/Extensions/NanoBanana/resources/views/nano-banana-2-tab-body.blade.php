<div
    class="lqd-image-generator-tabs-content lqd-image-generator-flux-pro"
    :class="{ 'hidden': activeGenerator !== 'nano-banana-2' }"
>

    <form
        class="lqd-image-generator-flux-pro-form flex flex-col items-start gap-4"
        id="openai_generator_form_nano_banana_2"
        onsubmit="return sendNanoBanana2GeneratorForm();"
    >
        <h3
            class="flex w-full flex-wrap items-center gap-2"
            :class="{ 'hidden': activeGenerator !== 'nano-banana-2' }"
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

        <div class="lqd-image-generator-inputs-wrap relative w-full mt-5">
            <x-forms.input
                class="lqd-image-generator-prompt h-14 resize-none overflow-hidden rounded-full bg-background px-6 py-4 text-heading-foreground shadow-sm placeholder:text-foreground/50 max-md:min-h-32 max-md:rounded-md"
                id="description_nano_banana_2"
                type="textarea"
                name="description"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
            />
            <x-button
                class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                id="nano_banana_2_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5" />
            </x-button>
        </div>

        {{-- Optional Image Upload  --}}
        <div class="w-full mt-4">
            <label
                class="w-full cursor-pointer text-lg font-semibold text-heading-foreground"
                for="nano_banana_2_img2img_src"
            >
                {{ __('Upload Image') }} <span class="text-sm font-normal text-foreground/60">({{ __('Optional') }})</span>
            </label>

            <div
                class="flex w-full items-center justify-center mt-2"
                ondrop="dropHandler(event, 'nano_banana_2_img2img_src');"
                ondragover="dragOverHandler(event);"
            >
                <label
                    class="lqd-filepicker-label flex min-h-32 w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
                    for="nano_banana_2_img2img_src"
                >
                    <div class="flex flex-col items-center justify-center py-4">
                        <x-tabler-cloud-upload
                            class="mb-2 size-8"
                            stroke-width="1.5"
                        />

                        <p class="mb-1 text-sm font-semibold">
                            {{ __('Drop your images here or browse') }}
                        </p>
                    </div>

                    <input
                        class="hidden"
                        id="nano_banana_2_img2img_src"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        onchange="handleFileSelectMultiple('nano_banana_2_img2img_src')"
                    />
                </label>
            </div>
            <div id="nano_banana_2_selected_files" class="mt-2 text-sm text-foreground/60"></div>
        </div>

        {{-- Parameters --}}
        <div class="mt-4 grid w-full gap-4 md:grid-cols-4">
            <div class="flex flex-col gap-2">
                <label for="nano_banana_2_aspect_ratio" class="text-sm font-medium text-heading-foreground">
                    {{ __('Aspect Ratio') }}
                </label>
                <select
                    id="nano_banana_2_aspect_ratio"
                    name="aspect_ratio"
                    class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="auto">{{ __('Auto') }}</option>
                    <option value="1:1">1:1 (Square)</option>
                    <option value="1:4">1:4</option>
                    <option value="1:8">1:8</option>
                    <option value="2:3">2:3</option>
                    <option value="3:2">3:2</option>
                    <option value="3:4">3:4</option>
                    <option value="4:1">4:1</option>
                    <option value="4:3">4:3</option>
                    <option value="4:5">4:5</option>
                    <option value="5:4">5:4</option>
                    <option value="8:1">8:1</option>
                    <option value="9:16">9:16 (Portrait)</option>
                    <option value="16:9">16:9 (Landscape)</option>
                    <option value="21:9">21:9 (Ultra Wide)</option>
                </select>
            </div>

            <div class="flex flex-col gap-2">
                <label for="nano_banana_2_resolution" class="text-sm font-medium text-heading-foreground">
                    {{ __('Resolution') }}
                </label>
                <select
                    id="nano_banana_2_resolution"
                    name="resolution"
                    x-model="nanoBanana2Resolution"
                    class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="1K">1K</option>
                    <option value="2K">2K</option>
                    <option value="4K">4K</option>
                </select>
            </div>

            <div class="flex flex-col gap-2">
                <label for="nano_banana_2_output_format" class="text-sm font-medium text-heading-foreground">
                    {{ __('Output Format') }}
                </label>
                <select
                    id="nano_banana_2_output_format"
                    name="output_format"
                    class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="png">PNG</option>
                    <option value="jpg">JPG</option>
                </select>
            </div>

            <div class="flex flex-col gap-2">
                <label for="nano_banana_2_google_search" class="text-sm font-medium text-heading-foreground">
                    {{ __('Use Google Search grounding') }}
                </label>
                <select
                    id="nano_banana_2_google_search"
                    name="google_search"
                    class="rounded-md border border-border bg-background px-3 py-2 text-sm text-heading-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="0">{{ __('Disabled') }}</option>
                    <option value="1">{{ __('Enabled') }}</option>
                </select>
            </div>
        </div>
    </form>
</div>

