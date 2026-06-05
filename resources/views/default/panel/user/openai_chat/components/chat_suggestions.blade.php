@php
    $suggestionsData = $suggestionsData ?? [];
    $suggestion_style = $suggestion_style ?? setting('ai_chat_pro_suggestion_style', 'pill');
    $theme = $theme ?? setting('dash_theme', 'default');
    $is_chat_pro = $is_chat_pro ?? false;
    $is_chat_pro_image = $is_chat_pro_image ?? false;
@endphp

@if (!empty($suggestionsData) && is_array($suggestionsData))
    <div @class([
        'lqd-chat-bubble-foot',
        'mt-5' => $is_chat_pro && empty($multi_model_shared),
        'multi-model-response-suggestions col-span-1 w-full lg:col-span-2' => !empty($multi_model_shared),
    ])>
        <div
            @class([
                'lqd-chat-bubble-suggestions',
                'lqd-chat-bubble-suggestions-charcoal' => $is_chat_pro_image,
                'flex flex-wrap gap-2' => $is_chat_pro_image || $suggestion_style === 'pill',
                'flex flex-col items-start gap-1' => $is_chat_pro && $suggestion_style === 'inline',
            ])
            x-data='{ suggestions: @json(array_values($suggestionsData)) }'
        >
            <template
                x-for="(suggestion, index) in suggestions"
                :key="index"
            >
                <x-button
                    @class([
                        'lqd-chat-suggestion-pill text-3xs font-semibold' => $is_chat_pro_image,
                        'text-3xs font-semibold' => ! $is_chat_pro_image && $suggestion_style === 'pill',
                        'bg-primary/5 text-primary hover:bg-primary hover:text-primary-foreground' =>
                            ! $is_chat_pro_image && $suggestion_style === 'pill',
                        'border bg-transparent hover:border-primary' =>
                            $is_chat_pro && ! $is_chat_pro_image && $suggestion_style === 'pill',
                        'dark:text-accent dark:hover:text-primary-foreground' =>
                            $theme === 'social-media-dashboard' && $suggestion_style === 'pill',
                        'px-0 py-1.5 text-start justify-start [font-weight:inherit]' =>
                            $is_chat_pro && $suggestion_style === 'inline',
                        'hover:text-primary' => $suggestion_style === 'inline',
                    ])
                    variant="none"
                    type="button"
                    ::data-prompt="suggestion"
                    @click.prevent="$store.chatsV2.onSuggestionClick($event)"
                >
                    @if ($is_chat_pro && $suggestion_style === 'inline')
                        <span class="-scale-x-100">↵</span>
                    @endif
                    <span x-text="suggestion"></span>
                </x-button>
            </template>
        </div>
    </div>
@endif
