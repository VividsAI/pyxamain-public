{{-- generator-form.blade --}}
<div class="z-3 mx-auto w-full lg:sticky lg:bottom-0 lg:z-[90] lg:w-[min(100%,700px)] lg:px-5 lg:pb-8">
    <form
        class="relative border border-transparent bg-background transition dark:border-border max-lg:border-0 max-lg:border-t lg:rounded-[20px] lg:shadow-2xl lg:shadow-black/15"
        id="chatImageProForm"
        enctype="multipart/form-data"
        x-data="aiImageProChatGeneratorForm"
    >
        @csrf

        {{-- Main Prompt Textarea --}}
        <x-forms.input
            class:container="w-full"
            class="w-full resize-none rounded-none border-none bg-transparent bg-none px-[22px] pt-4 placeholder:text-foreground focus:!border-transparent focus:!ring-0 focus-visible:outline-none focus-visible:ring-0 sm:text-sm md:px-7"
            id="prompt"
            name="prompt"
            type="textarea"
            required
            rows="2"
            x-ref="prompt"
            placeholder="{{ __('Describe the image you want to generate...') }}"
        />

        <div class="flex flex-col gap-2 px-2 pb-4 md:px-5">
            <div class="flex items-center gap-2 max-sm:overflow-hidden">
                <div class="flex min-w-0 grow items-center gap-1.5 p-1 max-sm:overflow-x-auto max-sm:overflow-y-hidden md:gap-2">
                <template
                    x-for="(input, index) in currentInputs"
                    :key="'primary-' + index"
                >
                    <div
                        class="inline-flex shrink-0"
                        x-show="isPrimaryToolbarInput(input)"
                    >
                        {{-- Textarea Input --}}
                        <template x-if="input.type === 'textarea' && input.name !== 'prompt'">
                            <div>
                                <label
                                    class="lqd-input-label mb-3 flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label"
                                    :for="input.name"
                                >
                                    <span
                                        class="lqd-input-label-txt"
                                        x-text="input.label"
                                    ></span>
                                </label>
                                <x-forms.input
                                    ::id="input.name"
                                    ::name="input.name"
                                    type="textarea"
                                    size="lg"
                                    ::rows="input.rows || 4"
                                    ::placeholder="input.placeholder"
                                    ::required="input.required"
                                    x-model="formValues[input.name]"
                                    label=""
                                />
                            </div>
                        </template>

                        {{-- Text Input --}}
                        <template x-if="input.type === 'text'">
                            <div>
                                <label
                                    class="lqd-input-label mb-3 flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label"
                                    :for="input.name"
                                >
                                    <span
                                        class="lqd-input-label-txt"
                                        x-text="input.label"
                                    ></span>
                                </label>
                                <x-forms.input
                                    ::id="input.name"
                                    ::name="input.name"
                                    type="text"
                                    size="lg"
                                    ::placeholder="input.placeholder"
                                    ::required="input.required"
                                    x-model="formValues[input.name]"
                                    label=""
                                />
                            </div>
                        </template>

                        {{-- Image Input --}}
                        <template x-if="input.type === 'image'">
                            @include('ai-image-pro::home.image-input-helper')
                        </template>

                        {{-- File Input --}}
                        <template x-if="input.type === 'file'">
                            <div class="flex w-full flex-col gap-2">
                                <label class="text-xs font-medium text-label">
                                    <span x-text="input.label"></span>
                                    <template x-if="input.tooltip">
                                        <span
                                            class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100"
                                        >
                                            <span class="lqd-tooltip-icon opacity-40">
                                                <x-tabler-info-circle-filled class="size-4" />
                                            </span>
                                            <span
                                                class="lqd-tooltip-content invisible absolute bottom-full start-1/2 z-50 mb-3 min-w-64 -translate-x-1/2 translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:-top-3 before:h-3"
                                                x-text="input.tooltip"
                                            ></span>
                                        </span>
                                    </template>
                                </label>
                                <label
                                    class="lqd-filepicker-label min-h-34 flex w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
                                    :for="input.name.replace(/[\[\]]/g, '_')"
                                    @drop="dropHandler($event, input.name.replace(/[\[\]]/g, '_'))"
                                    @dragover.prevent
                                >
                                    <div class="flex flex-col items-center justify-center py-6">
                                        <x-tabler-cloud-upload
                                            class="mb-4 size-11"
                                            stroke-width="1.5"
                                        />
                                        <p class="mb-1 text-sm font-semibold">
                                            {{ __('Drop your file here or browse.') }}
                                        </p>
                                        <p class="file-name mb-0 text-2xs">
                                            <template x-if="input.multiple">
                                                <span>{{ __('(Upload 1-3 images)') }}</span>
                                            </template>
                                            <template x-if="!input.multiple && input.accept && input.accept.includes('image')">
                                                <span>{{ __('(Only jpg, png accepted)') }}</span>
                                            </template>
                                            <template x-if="!input.multiple && input.accept && input.accept.includes('video')">
                                                <span>{{ __('(Video files accepted)') }}</span>
                                            </template>
                                        </p>
                                    </div>
                                    <input
                                        class="hidden"
                                        :id="input.name.replace(/[\[\]]/g, '_')"
                                        :name="input.name + (input.multiple ? '[]' : '')"
                                        type="file"
                                        :accept="input.accept"
                                        :multiple="input.multiple"
                                        :required="input.required"
                                        @if (!auth()->check()) data-exclude-media-manager="true" @endif
                                        @change="handleFileSelect(input.name.replace(/[\[\]]/g, '_'))"
                                    />
                                </label>
                                {{-- Show selected files count for multiple uploads --}}
                                <div
                                    class="mt-1 text-xs text-foreground/60"
                                    x-show="input.multiple"
                                    x-data="{ fileCount: 0 }"
                                >
                                    <span x-text="fileCount > 0 ? fileCount + ' file(s) selected' : ''"></span>
                                </div>
                            </div>
                        </template>

                        {{-- Select Input --}}
                        <template x-if="input.type === 'select'">
                            <div class="inline-flex">
                                <x-dropdown.dropdown
                                    class:dropdown-dropdown="backdrop-blur-lg rounded-dropdown"
                                    anchor="start"
                                    offsetY="8px"
                                >
                                    <x-slot:trigger
                                        class="min-h-[38px] min-w-[38px] px-4 text-center text-2xs font-medium outline-2 outline-foreground/5 group-[&.lqd-is-active]/dropdown:bg-primary group-[&.lqd-is-active]/dropdown:text-primary-foreground group-[&.lqd-is-active]/dropdown:outline-primary max-sm:whitespace-nowrap"
                                        variant="outline"
                                    >
                                        <span
                                            x-text="(input.options || [])
										.find(opt => opt.value === (formValues[input.name] ?? input.default))
										?.label || ''"></span>
                                    </x-slot:trigger>

                                    <x-slot:dropdown
                                        class="max-h-60 min-w-[min(240px,100vw)] space-y-1 overflow-y-auto rounded-lg border-none bg-background/50 p-2 shadow-xl shadow-black/10"
                                    >
                                        <span
                                            class="block px-4 py-1.5 text-2xs font-medium opacity-50"
                                            x-show="input.label"
                                            x-text="input.label"
                                        ></span>
                                        <template
                                            x-for="option in input.options"
                                            :key="option.value"
                                        >
                                            <button
                                                class="flex w-full items-center justify-between gap-2 rounded-lg px-4 py-3 text-start text-xs transition hover:bg-foreground/5 [&.selected]:bg-foreground/5"
                                                type="button"
                                                @click="formValues[input.name] = option.value; toggle('collapse')"
                                                :class="{ 'selected': formValues[input.name] === option.value }"
                                            >
                                                <span class="flex min-w-0 flex-col gap-0.5">
                                                    <span x-text="option.label"></span>
                                                    <span
                                                        class="text-2xs font-medium text-foreground/50"
                                                        x-text="creditLabelForParam(input.name, option.value)"
                                                        x-show="creditLabelForParam(input.name, option.value)"
                                                    ></span>
                                                </span>
                                                <template x-if="formValues[input.name] === option.value">
                                                    <x-tabler-check class="size-5 shrink-0" />
                                                </template>
                                            </button>
                                        </template>
                                    </x-slot:dropdown>
                                </x-dropdown.dropdown>

                                {{-- Hidden input for form submission --}}
                                <input
                                    type="hidden"
                                    ::name="input.name"
                                    x-model="formValues[input.name]"
                                >
                            </div>
                        </template>

                        {{-- Modal Input (for Style Selection) --}}
                        <template x-if="input.type === 'modal'">
                            @include('ai-image-pro::home.image-style-modal')
                        </template>

                        {{-- Number Input --}}
                        <template x-if="input.type === 'number'">
                            <x-forms.input
                                class="inline-flex w-24 rounded-lg border border-border px-4 py-2 text-xs font-medium transition-colors hover:bg-background/50"
                                ::id="input.name"
                                ::name="input.name"
                                type="number"
                                size="sm"
                                ::min="input.min"
                                ::max="input.max"
                                ::step="input.step"
                                ::placeholder="input.label"
                                ::required="input.required"
                                x-model="formValues[input.name]"
                                label=""
                            />
                        </template>

                        {{-- Checkbox Input --}}
                        <template x-if="input.type === 'checkbox'">
                            <label
                                class="inline-flex max-w-[200px] cursor-pointer items-center gap-2 rounded-full border border-border bg-background/50 px-3 py-1.5 text-2xs font-medium transition-colors hover:bg-background/80 max-sm:max-w-[160px]"
                            >
                                <span class="truncate" x-text="input.short_label || input.label"></span>
                                <x-forms.input
                                    class="bg-foreground/30 checked:bg-primary"
                                    type="checkbox"
                                    ::name="input.name"
                                    switcher
                                    ::checked="input.default"
                                    x-model="formValues[input.name]"
                                />
                            </label>
                        </template>

                        {{-- Range Input --}}
                        <template x-if="input.type === 'range'">
                            <div>
                                <label class="mb-2 block text-sm font-medium">
                                    <span x-text="input.label"></span>
                                    <span
                                        class="text-foreground/60"
                                        x-text="': ' + (formValues[input.name] || input.default)"
                                    ></span>
                                </label>
                                <input
                                    class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-foreground/10"
                                    type="range"
                                    :id="input.name"
                                    :name="input.name"
                                    :min="input.min"
                                    :max="input.max"
                                    :step="input.step"
                                    :required="input.required"
                                    x-model="formValues[input.name]"
                                />
                                <div class="mt-1 flex justify-between text-xs text-foreground/60">
                                    <span x-text="input.min"></span>
                                    <span x-text="input.max"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Ideogram: style, size, MagicPrompt in Options menu --}}
                <div
                    class="inline-flex shrink-0"
                    x-cloak
                    x-show="hasSecondaryOptions()"
                >
                    <x-dropdown.dropdown
                        class:dropdown-dropdown="backdrop-blur-lg rounded-dropdown"
                        anchor="start"
                        offsetY="8px"
                    >
                        <x-slot:trigger
                            class="min-h-[38px] gap-1.5 px-4 text-2xs font-medium outline-2 outline-foreground/5 group-[&.lqd-is-active]/dropdown:bg-primary group-[&.lqd-is-active]/dropdown:text-primary-foreground group-[&.lqd-is-active]/dropdown:outline-primary"
                            variant="outline"
                        >
                            <x-tabler-adjustments class="size-4 shrink-0" />
                            <span>{{ __('Options') }}</span>
                        </x-slot:trigger>

                        <x-slot:dropdown
                            class="max-h-[min(70vh,420px)] min-w-[min(280px,100vw)] space-y-3 overflow-y-auto rounded-lg border-none bg-background/95 p-3 shadow-xl shadow-black/10"
                        >
                            <template
                                x-for="(input, index) in currentInputs"
                                :key="'secondary-' + index"
                            >
                                <div
                                    class="w-full"
                                    x-show="isSecondaryOptionsInput(input)"
                                >
                                    <template x-if="input.type === 'select'">
                                        <div class="space-y-1.5">
                                            <span
                                                class="block px-1 text-2xs font-medium text-foreground/50"
                                                x-text="input.label"
                                            ></span>
                                            <div class="flex flex-col gap-1">
                                                <template
                                                    x-for="option in input.options"
                                                    :key="option.value"
                                                >
                                                    <button
                                                        class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-start text-xs transition hover:bg-foreground/5 [&.selected]:bg-foreground/5"
                                                        type="button"
                                                        @click="formValues[input.name] = option.value"
                                                        :class="{ 'selected': formValues[input.name] === option.value }"
                                                    >
                                                        <span class="flex min-w-0 flex-col gap-0.5">
                                                            <span x-text="option.label"></span>
                                                            <span
                                                                class="text-2xs font-medium text-foreground/50"
                                                                x-text="creditLabelForParam(input.name, option.value)"
                                                                x-show="creditLabelForParam(input.name, option.value)"
                                                            ></span>
                                                        </span>
                                                        <template x-if="formValues[input.name] === option.value">
                                                            <x-tabler-check class="size-4 shrink-0" />
                                                        </template>
                                                    </button>
                                                </template>
                                            </div>
                                            <input
                                                type="hidden"
                                                ::name="input.name"
                                                x-model="formValues[input.name]"
                                            >
                                        </div>
                                    </template>

                                    <template x-if="input.type === 'checkbox'">
                                        <label
                                            class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-border/60 bg-background/50 px-3 py-2.5 text-xs font-medium"
                                        >
                                            <span x-text="input.label"></span>
                                            <x-forms.input
                                                class="bg-foreground/30 checked:bg-primary"
                                                type="checkbox"
                                                ::name="input.name"
                                                switcher
                                                ::checked="input.default"
                                                x-model="formValues[input.name]"
                                            />
                                        </label>
                                    </template>
                                </div>
                            </template>
                        </x-slot:dropdown>
                    </x-dropdown.dropdown>
                </div>
                </div>
            </div>

            {{-- Row 2: credits, advanced, send --}}
            <div class="flex items-center justify-end gap-2 px-1 sm:gap-3">
                @auth
                    <div
                        class="me-auto flex items-center gap-2 rounded-full border border-foreground/10 bg-background/50 px-3 py-1.5 text-2xs font-medium"
                        x-show="selectedModel"
                    >
                        <template x-if="isModelUnlimited">
                            <span class="inline-flex items-center gap-1 text-green-600">
                                <x-tabler-infinity class="size-4" />
                                <span>{{ __('Unlimited') }}</span>
                            </span>
                        </template>
                        <template x-if="!isModelUnlimited">
                            <span class="text-foreground/70">
                                <span x-text="'{{ __('Cost') }}: ' + (selectedModelCredit || 0)"></span>
                                <span class="mx-1 opacity-40">•</span>
                                <span x-text="'{{ __('Credits') }}: ' + (userImageCredits || 0)"></span>
                            </span>
                        </template>
                    </div>
                @endauth

                <button
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-foreground/10 bg-background/50 px-3 py-1.5 text-2xs font-medium text-foreground/70 transition hover:bg-foreground/5"
                    type="button"
                    x-cloak
                    x-show="hasAdvancedInputs()"
                    @click="advancedSettingsShow = !advancedSettingsShow"
                >
                    <x-tabler-settings class="size-4" />
                    <span class="max-sm:hidden">{{ __('Advanced') }}</span>
                </button>

                <button
                    class="group !inline-grid size-11 shrink-0 place-items-center rounded-full bg-heading-foreground text-heading-background transition before:!content-none hover:scale-105 hover:shadow-lg hover:shadow-black/15 disabled:pointer-events-none disabled:opacity-50"
                    id="send_message_button"
                    type="submit"
                    title="{{ __('Generate Image') }}"
                >
                    <svg
                        class="group-[&.submitting]:hidden"
                        width="15"
                        height="12"
                        viewBox="0 0 15 12"
                        fill="currentColor"
                        xmlns="http://www.w3.org/2000/svg"
                    >
                        <path d="M0 12V7.5L6 6L0 4.5V0L14.25 6L0 12Z" />
                    </svg>
                    <x-tabler-loader-2 class="hidden size-5 animate-spin group-[&.submitting]:block" />
                </button>
            </div>

            <template
                x-for="(input, index) in (currentModel?.inputs || []).filter(inp => inp.name !== 'style' && inp.name !== 'prompt' && inp.type !== 'image')"
                :key="'hidden-' + input.name"
            >
                <input
                    type="hidden"
                    :name="input.name"
                    :value="formValues[input.name] || input.default || ''"
                >
            </template>

            <input
                id="chat_id"
                type="hidden"
                name="chat_id"
                value="{{ isset($chat) ? $chat->id : '' }}"
            >
            <input
                id="chatDownloadImageUrl"
                type="hidden"
                value="{{ route('dashboard.user.openai.chat.download-image') }}"
            >
            <input
                id="chatType"
                type="hidden"
                name="chatType"
                value="chatPro-image"
            >
            <input
                type="hidden"
                name="model"
                :value="$store.chatsV2?.selectedModel || ''"
            >
            <input
                type="hidden"
                name="engine"
                :value="$store.chatsV2?.currentModel?.engine || ''"
            >
            <input
                type="hidden"
                name="slug"
                :value="$store.chatsV2?.currentModel?.slug || ''"
            >
            <input
                id="reimagine_image_url"
                type="hidden"
                name="reimagine_image_url"
                value=""
            >
            <input
                id="reimagine_prompt"
                type="hidden"
                name="reimagine_prompt"
                value=""
            >

            <div
                class="px-4 pb-2 md:px-5"
                x-show="advancedSettingsShow && hasAdvancedInputs()"
                x-collapse
                x-cloak
            >
                <div class="rounded-2xl border border-border/60 bg-background/50 p-4">
                    <div class="grid gap-4 md:grid-cols-2">
                        <template
                            x-for="(input, index) in advancedInputs"
                            :key="'adv-' + index"
                        >
                            <div x-show="shouldShowInput(input)">
                                <template x-if="input.type === 'textarea'">
                                    <div>
                                        <label
                                            class="mb-2 block text-2xs font-medium text-label"
                                            :for="input.name"
                                        >
                                            <span x-text="input.label"></span>
                                        </label>
                                        <textarea
                                            class="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                                            :id="input.name"
                                            :name="input.name"
                                            :rows="input.rows || 2"
                                            :placeholder="input.placeholder"
                                            x-model="formValues[input.name]"
                                        ></textarea>
                                    </div>
                                </template>
                                <template x-if="input.type === 'number'">
                                    <div>
                                        <label
                                            class="mb-2 block text-2xs font-medium text-label"
                                            :for="input.name"
                                        >
                                            <span x-text="input.label"></span>
                                        </label>
                                        <input
                                            class="w-full rounded-lg border border-border bg-background px-3 py-2 text-sm"
                                            type="number"
                                            :id="input.name"
                                            :name="input.name"
                                            :min="input.min"
                                            :max="input.max"
                                            :step="input.step"
                                            x-model="formValues[input.name]"
                                        >
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@push('script')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('aiImageProChatGeneratorForm', () => ({
                formValues: {},
                advancedSettingsShow: false,
                editImageUrl: '',
                userImageCredits: {{ (int) ($userImageCredits ?? 0) }},
                imageModelCredits: @json($imageModelCreditsMap ?? []),
                imageModelUnlimited: @json($imageModelUnlimitedMap ?? []),
                get currentModel() {
                    return Alpine.store('chatsV2')?.currentModel || null;
                },
                get selectedModel() {
                    return Alpine.store('chatsV2')?.selectedModel || '';
                },
                get selectedModelCreditKey() {
                    if (!this.selectedModel) {
                        return null;
                    }

                    if (this.selectedModel === 'nano-banana-pro') {
                        const res = (this.formValues?.resolution || '1K').toString().toLowerCase();
                        return 'nano-banana-pro/' + (['1k', '2k', '4k'].includes(res) ? res : '1k');
                    }

                    if (this.selectedModel === 'nano-banana-2') {
                        const res = (this.formValues?.resolution || '1K').toString().toLowerCase();
                        return 'nano-banana-2/' + (['1k', '2k', '4k'].includes(res) ? res : '1k');
                    }

                    if (this.selectedModel === 'gpt-image') {
                        const q = (this.formValues?.quality || 'medium').toString().toLowerCase();
                        return 'gpt-image-1.5/' + (q === 'high' ? 'high' : 'medium');
                    }

                    if (this.selectedModel === 'gpt-image-t2i') {
                        const q = (this.formValues?.quality || 'medium').toString().toLowerCase();
                        return 'gpt-image-1.5-text-to-image/' + (q === 'high' ? 'high' : 'medium');
                    }

                    if (this.selectedModel === 'ideogram-v3') {
                        const speed = (this.formValues?.rendering_speed || 'BALANCED').toString().toUpperCase();
                        const normalized = ['TURBO', 'BALANCED', 'QUALITY'].includes(speed) ? speed : 'BALANCED';
                        return 'ideogram/v3-text-to-image/' + normalized;
                    }

                    if (this.selectedModel === 'ideogram-character') {
                        const speed = (this.formValues?.rendering_speed || 'BALANCED').toString().toLowerCase();
                        const normalized = ['turbo', 'balanced', 'quality'].includes(speed) ? speed : 'balanced';
                        const n = (this.formValues?.num_images || '1').toString();
                        const normalizedN = ['1', '2', '3', '4'].includes(n) ? n : '1';
                        return 'ideogram/character/' + normalized + '/' + normalizedN;
                    }

                    if (this.selectedModel === 'imagen-4-fast') {
                        const n = (this.formValues?.num_images || '1').toString();
                        const normalizedN = ['1', '2', '3', '4'].includes(n) ? n : '1';
                        return 'google/imagen4-fast/' + normalizedN;
                    }

                    return this.selectedModel;
                },
                get selectedModelCredit() {
                    if (!this.selectedModelCreditKey) {
                        return 0;
                    }

                    const key = this.selectedModelCreditKey;

                    return this.imageModelCredits[key] !== undefined ? this.imageModelCredits[key] : 0;
                },
                get isModelUnlimited() {
                    if (!this.selectedModelCreditKey) {
                        return false;
                    }

                    return this.imageModelUnlimited[this.selectedModelCreditKey] === true;
                },
                get currentInputs() {
                    if (!this.currentModel?.inputs) return [];
                    return this.currentModel.inputs.filter(input => !input.advanced);
                },
                get advancedInputs() {
                    if (!this.currentModel?.inputs) return [];
                    return this.currentModel.inputs.filter(input => input.advanced);
                },
                hasAdvancedInputs() {
                    return this.advancedInputs.length > 0;
                },
                pendingImageData: null,
                resolveCreditKey(inputName, optionValue) {
                    const model = this.selectedModel;
                    if (!model) {
                        return null;
                    }

                    if (model === 'nano-banana-pro' && inputName === 'resolution') {
                        const res = (optionValue || '1K').toString().toLowerCase();
                        return 'nano-banana-pro/' + (['1k', '2k', '4k'].includes(res) ? res : '1k');
                    }

                    if (model === 'nano-banana-2' && inputName === 'resolution') {
                        const res = (optionValue || '1K').toString().toLowerCase();
                        return 'nano-banana-2/' + (['1k', '2k', '4k'].includes(res) ? res : '1k');
                    }

                    if (model === 'gpt-image' && inputName === 'quality') {
                        const q = (optionValue || 'medium').toString().toLowerCase();
                        return 'gpt-image-1.5/' + (q === 'high' ? 'high' : 'medium');
                    }

                    if (model === 'gpt-image-t2i' && inputName === 'quality') {
                        const q = (optionValue || 'medium').toString().toLowerCase();
                        return 'gpt-image-1.5-text-to-image/' + (q === 'high' ? 'high' : 'medium');
                    }

                    if (model === 'ideogram-v3' && inputName === 'rendering_speed') {
                        const speed = (optionValue || 'BALANCED').toString().toUpperCase();
                        const normalized = ['TURBO', 'BALANCED', 'QUALITY'].includes(speed) ? speed : 'BALANCED';
                        return 'ideogram/v3-text-to-image/' + normalized;
                    }

                    if (model === 'ideogram-character' && inputName === 'rendering_speed') {
                        const speed = (optionValue || 'BALANCED').toString().toLowerCase();
                        const normalized = ['turbo', 'balanced', 'quality'].includes(speed) ? speed : 'balanced';
                        const n = (this.formValues?.num_images || '1').toString();
                        const normalizedN = ['1', '2', '3', '4'].includes(n) ? n : '1';
                        return 'ideogram/character/' + normalized + '/' + normalizedN;
                    }

                    if (model === 'imagen-4-fast' && inputName === 'num_images') {
                        const n = (optionValue || '1').toString();
                        const normalizedN = ['1', '2', '3', '4'].includes(n) ? n : '1';
                        return 'google/imagen4-fast/' + normalizedN;
                    }

                    return null;
                },
                creditLabelForParam(inputName, optionValue) {
                    const key = this.resolveCreditKey(inputName, optionValue);
                    if (!key) {
                        return '';
                    }

                    if (this.imageModelUnlimited[key] === true) {
                        return @json(__('Unlimited'));
                    }

                    const cost = this.imageModelCredits[key] !== undefined ? this.imageModelCredits[key] : 0;

                    if (cost > 0) {
                        return cost + ' {{ __('credits') }}';
                    }

                    return @json(__('Free'));
                },
                hasEnoughCredits() {
                    if (this.isModelUnlimited) {
                        return true;
                    }

                    return (this.userImageCredits || 0) >= (this.selectedModelCredit || 0);
                },
                applyOptimisticCreditDeduction() {
                    if (this.isModelUnlimited) {
                        return;
                    }

                    const cost = Number(this.selectedModelCredit || 0);
                    if (cost <= 0) {
                        return;
                    }

                    this.userImageCredits = Math.max(0, (this.userImageCredits || 0) - cost);
                    window.dispatchEvent(new CustomEvent('ai-image-credits-updated', {
                        detail: { credits: this.userImageCredits },
                    }));
                },
                init() {
                    // Check for pending image from AI Image Pro "Edit with Assistant"
                    this.checkPendingImage();

                    this.$nextTick(() => this.initializeFormValues());

                    this.$watch(() => this.selectedModel, () => {
                        this.advancedSettingsShow = false;
                        this.initializeFormValues();
                    });

                    window.addEventListener('ai-image-credits-updated', (event) => {
                        const credits = event?.detail?.credits;
                        if (typeof credits === 'number') {
                            this.userImageCredits = credits;
                        }
                    });

                    // Watch for currentModel changes to load image when ready
                    this.$watch('currentModel', (newModel) => {
                        if (newModel && this.pendingImageData) {
                            this.$nextTick(() => {
                                // Give the template time to render the image input
                                setTimeout(() => this.loadPendingImage(), 100);
                            });
                        }
                    });
                },
                checkPendingImage() {
                    try {
                        const pendingData = sessionStorage.getItem('pendingImageForChatAssistant');
                        if (!pendingData) return;

                        this.pendingImageData = JSON.parse(pendingData);
                        sessionStorage.removeItem('pendingImageForChatAssistant');

                        // If currentModel is already set, load immediately
                        if (this.currentModel) {
                            this.$nextTick(() => {
                                setTimeout(() => this.loadPendingImage(), 100);
                            });
                        }
                    } catch (error) {
                        console.error('Failed to check pending image:', error);
                    }
                },
                loadPendingImage() {
                    if (!this.pendingImageData) return;

                    const imageData = this.pendingImageData;
                    this.pendingImageData = null; // Clear after loading

                    // Set the prompt
                    if (imageData.prompt) {
                        const promptInput = this.getPromptInput();
                        if (promptInput) {
                            this.formValues[promptInput.name] = imageData.prompt;
                        } else if (this.formValues.hasOwnProperty('prompt')) {
                            this.formValues['prompt'] = imageData.prompt;
                        }
                    }

                    // Load the image into the image input helper
                    if (imageData.url) {
                        window.dispatchEvent(new CustomEvent('load-image-from-url', {
                            detail: {
                                url: imageData.url,
                                name: imageData.name || 'image.png'
                            }
                        }));
                    }

                    if (window.toastr) {
                        window.toastr.success('{{ __('Image and prompt loaded! You can now edit and regenerate.') }}');
                    }
                },
                initializeFormValues() {
                    this.formValues = {};
                    const allInputs = this.currentModel?.inputs || [];
                    allInputs.forEach(input => {
                        if (input.default !== undefined) {
                            this.formValues[input.name] = input.default;
                        } else {
                            this.formValues[input.name] = '';
                        }
                    });
                    if (this.currentModel) {
                        this.formValues.model = this.selectedModel;
                        this.formValues.engine = this.currentModel.engine;
                        this.formValues.slug = this.currentModel.slug;
                    }

                    if (this.selectedModel === 'ideogram-character') {
                        this.formValues.num_images = '1';
                    }
                },
                shouldShowInput(input) {
                    if (this.selectedModel === 'ideogram-character' && input.name === 'num_images') {
                        return false;
                    }

                    if (!input.show_if) return true;
                    return this.formValues[input.show_if] === true;
                },
                isSecondaryOptionsInput(input) {
                    if (!this.shouldShowInput(input) || input.name === 'prompt') {
                        return false;
                    }

                    if (this.selectedModel === 'ideogram-character') {
                        return ['style', 'image_size', 'expand_prompt'].includes(input.name);
                    }

                    if (this.selectedModel === 'ideogram-v3') {
                        return ['style', 'expand_prompt'].includes(input.name);
                    }

                    return false;
                },
                hasSecondaryOptions() {
                    return (this.currentInputs || []).some(input => this.isSecondaryOptionsInput(input));
                },
                isPrimaryToolbarInput(input) {
                    if (!this.shouldShowInput(input) || input.name === 'prompt') {
                        return false;
                    }

                    if (this.isSecondaryOptionsInput(input)) {
                        return false;
                    }

                    if (input.type === 'image' || input.type === 'file') {
                        return true;
                    }

                    if (this.selectedModel === 'ideogram-character') {
                        return input.name === 'rendering_speed';
                    }

                    if (this.selectedModel === 'ideogram-v3') {
                        return ['rendering_speed', 'image_size'].includes(input.name);
                    }

                    return ['select', 'checkbox', 'number', 'text', 'textarea', 'modal'].includes(input.type);
                },
                getPromptInput() {
                    return this.currentInputs.find(input => input.name === 'prompt');
                }
            }))
        });
    </script>
@endpush
