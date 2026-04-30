<div
    class="lqd-image-generator-tabs-content lqd-image-generator-gpt-image-15"
    :class="{ 'hidden': activeGenerator !== 'gpt-image-1.5' }"
>
    <form
        class="lqd-image-generator-dalle-form flex flex-col items-start gap-4"
        id="openai_generator_form_gpt_image_15"
        onsubmit="return sendGptImage15GeneratorForm();"
        x-data="{ gptImage15AspectRatio: '1:1' }"
    >
        <h3 class="flex w-full flex-wrap items-center gap-2" :class="{ 'hidden': activeGenerator !== 'gpt-image-1.5' }">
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
                id="description_gpt_image_15"
                type="textarea"
                name="description"
                x-data="{}"
                ::value="prompt"
                ::placeholder="generateRandomPrompt()"
                maxlength="1000"
            />
            <x-button
                class="absolute end-4 top-1/2 -translate-y-1/2 hover:-translate-y-1/2 hover:scale-110 max-lg:relative max-lg:right-auto max-lg:top-auto max-lg:mt-2 max-lg:w-full max-lg:translate-y-0"
                id="gpt_image_15_generator_button"
                tag="button"
                type="submit"
            >
                {{ __('Generate') }}
                <x-tabler-arrow-right class="size-5"/>
            </x-button>
        </div>
        <p class="text-xs text-foreground/60">{{ __('Max length: 1000 characters') }}</p>

        <div class="w-full mt-4">
            <label class="w-full cursor-pointer text-lg font-semibold text-heading-foreground" for="gpt_image_15_img_src">
                {{ __('Upload Image') }} <span class="text-sm font-normal text-amber-600">({{ __('Required') }})</span>
            </label>
            <div
                class="flex w-full items-center justify-center mt-2"
                ondrop="dropHandler(event, 'gpt_image_15_img_src');"
                ondragover="dragOverHandler(event);"
            >
                <label
                    class="lqd-filepicker-label flex min-h-32 w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
                    for="gpt_image_15_img_src"
                >
                    <div class="flex flex-col items-center justify-center py-4">
                        <x-tabler-cloud-upload class="mb-2 size-8" stroke-width="1.5" />
                        <p class="mb-1 text-sm font-semibold">{{ __('Drop your images here or browse') }}</p>
                    </div>
                    <input
                        class="hidden"
                        id="gpt_image_15_img_src"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        onchange="handleGptImage15FileSelect('gpt_image_15_img_src')"
                    />
                </label>
            </div>
            <div id="gpt_image_15_img_src_selected_files" class="mt-2 text-sm text-foreground/60"></div>
        </div>

        <div class="mt-4 grid w-full gap-4 md:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="gpt_image_15_quality" class="text-sm font-medium text-heading-foreground">
                    {{ __('Quality') }}
                </label>
                <select
                    id="gpt_image_15_quality"
                    name="gpt_image_15_quality"
                    x-model="gptImage15Quality"
                    @change="$dispatch('active-generator-changed', 'gpt-image-1__5/' + $event.target.value)"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="medium">{{ __('Medium') }} </option>
                    <option value="high">{{ __('High') }}</option>
                </select>
            </div>
            <div class="flex flex-col gap-2">
                <label for="gpt_image_15_aspect_ratio" class="text-sm font-medium text-heading-foreground">
                    {{ __('Aspect Ratio') }}
                </label>
                <select
                    id="gpt_image_15_aspect_ratio"
                    name="gpt_image_15_aspect_ratio"
                    x-model="gptImage15AspectRatio"
                    class="w-full rounded-md border border-foreground/20 bg-background px-3 py-2.5 text-sm text-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                >
                    <option value="1:1">{{ __('1:1 (Square)') }}</option>
                    <option value="3:2">3:2</option>
                    <option value="2:3">2:3</option>
                </select>
            </div>
        </div>
    </form>
</div>
