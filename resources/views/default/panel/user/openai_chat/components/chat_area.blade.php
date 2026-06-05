@php
    $currentUrl = url()->current();
    $previousUrl = url()->previous();
    $canvas_enabled = (\App\Helpers\Classes\MarketplaceHelper::isRegistered('canvas') && (bool) setting('ai_chat_pro_canvas', 1))
        || (\App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro-deep-research') && (bool) setting('deep_research_auto_canvas', 1));
    $is_chat_pro =
        \App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro') &&
        (route('dashboard.user.openai.chat.pro.index') === $currentUrl ||
            route('chat.pro') === $currentUrl ||
            route('dashboard.user.openai.chat.pro.index') === $previousUrl ||
            route('chat.pro') === $previousUrl);
    $is_chat_pro_image = isset($website_url) && $website_url === 'chatpro-image' && \App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro-image-chat');
    $messages = $chat?->messages ?? [];

    // Eager load relationships based on chat type
    $eagerLoads = [];
    if ($canvas_enabled && $messages->isNotEmpty() && method_exists($messages, 'load')) {
        $eagerLoads[] = 'tiptapContent';
    }
    if ($is_chat_pro_image) {
        $eagerLoads[] = 'aiChatProImages';
    }
    if ($is_chat_pro && \App\Helpers\Classes\MarketplaceHelper::isRegistered('model-council')) {
        $eagerLoads[] = 'councilResponses';
    }
    if (\App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro-entity-highlight')) {
        $eagerLoads[] = 'chatEntityHighlights';
    }

    if (! empty($eagerLoads) && $messages instanceof \Illuminate\Support\Collection && $messages->isNotEmpty()) {
        if (method_exists($messages, 'loadMissing')) {
            $messages->loadMissing($eagerLoads);
        } elseif (method_exists($messages, 'load')) {
            $messages->load($eagerLoads);
        }
    }

	$multi_model_message_pairs = [];

	// Group messages by shared_uuid
	if ($is_chat_pro) {
		foreach ($messages as $message) {
			if (isset($message->shared_uuid) && !empty($message->shared_uuid)) {
				$multi_model_message_pairs[$message->shared_uuid][] = $message;
			}
		}
	}
@endphp

@if (!empty($chat?->id) && !empty($hasMoreMessages))
    <div
        class="chat-messages-load-more-wrap mb-3 flex justify-center"
        data-chat-id="{{ $chat->id }}"
        data-oldest-id="{{ $oldestMessageId ?? '' }}"
    >
        <button
            class="lqd-load-more-messages inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white px-4 py-2 text-xs font-medium text-heading-foreground transition hover:bg-gray-50"
            data-loading-text="{{ __('Loading...') }}"
            data-default-text="{{ __('Load more') }}"
            type="button"
        >
            <x-tabler-loader-2 class="lqd-load-more-messages-spinner hidden size-4 animate-spin" />
            <span class="lqd-load-more-messages-text">{{ __('Load more') }}</span>
        </button>
    </div>
@endif

@foreach ($messages ?? [] as $messageIndex => $message)
    {{-- to prevent showing first 'Hi, ...' message on ai vision chat --}}
    @continue(isset($category) && ($category?->slug == 'ai_vision' || $category?->slug === 'ai_realtime_voice_chat') && count($chat?->messages) === 1)

    @php
        $is_multi_model_message = $is_chat_pro && isset($message->shared_uuid) && !empty($message->shared_uuid);
        $isLastMessage = $loop->last;
    @endphp

	@include('panel.user.openai_chat.components.chat_user_message')

    @if ($is_chat_pro)
        @if (!$is_multi_model_message)
            @include('panel.user.openai_chat.components.chat_ai_message', ['website_url' => $website_url ?? null, 'isLastMessage' => $isLastMessage])
        @else
            <div class="multi-model-response-wrap grid grid-cols-1 gap-x-6 gap-y-5 lg:grid-cols-2">
                @php
                    $current_shared_uuid = $message->shared_uuid;
                    $paired_messages = $multi_model_message_pairs[$current_shared_uuid] ?? [];
                    $multi_model_suggestions = [];

                    if ($isLastMessage) {
                        foreach ($paired_messages as $pair_message) {
                            $pairSuggestions = $pair_message->suggestions_response;
                            if (is_array($pairSuggestions) && ! empty($pairSuggestions['suggestions'])) {
                                $multi_model_suggestions = $pairSuggestions['suggestions'];
                                break;
                            }
                        }
                    }
                @endphp

                @foreach ($paired_messages as $pair_message)
                    @include('panel.user.openai_chat.components.chat_ai_message', ['message' => $pair_message, 'website_url' => $website_url ?? null, 'isLastMessage' => $isLastMessage])
                @endforeach

                @if (! empty($multi_model_suggestions))
                    @include('panel.user.openai_chat.components.chat_suggestions', [
                        'suggestionsData' => $multi_model_suggestions,
                        'suggestion_style' => setting('ai_chat_pro_suggestion_style', 'pill'),
                        'theme' => setting('dash_theme', 'default'),
                        'is_chat_pro' => true,
                        'is_chat_pro_image' => false,
                        'multi_model_shared' => true,
                    ])
                @endif

                @php
                    unset($multi_model_message_pairs[$current_shared_uuid]);
                @endphp
            </div>
        @endif
    @else
        @include('panel.user.openai_chat.components.chat_ai_message', ['website_url' => $website_url ?? null, 'isLastMessage' => $isLastMessage])
    @endif
@endforeach

@if ($chat?->category?->slug !== 'ai_realtime_voice_chat' && count($chat?->messages ?? []) === 0)
	<div class="lqd-chat-ai-bubble mb-2.5 flex max-w-full content-start items-start gap-2 group-[&.lqd-chat-v2]/body:first:hidden">
		<div class="chat-content-container group relative max-w-[calc(100%-64px)] rounded-[2em] bg-clay text-heading-foreground dark:bg-white/[2%]">
			@php
				$output = __('You have no message... Please start typing.');
				$output = str_replace(array('<br>','<br/>','<br >','<br />','/http'), array("\n","\n","\n","\n",'http'), $output);
			@endphp
			<pre
				class="chat-content prose relative w-full max-w-none !whitespace-pre-wrap px-6 py-3.5 indent-0 font-[inherit] text-xs font-normal text-current [word-break:break-word] empty:hidden [&_*]:text-current">{{ $output }}</pre>
		</div>
	</div>
@endif

