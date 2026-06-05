@php
    $currentUrl = url()->current();
    $previousUrl = url()->previous();
    $canvas_enabled = \App\Helpers\Classes\MarketplaceHelper::isRegistered('canvas') && (bool) setting('ai_chat_pro_canvas', 1);
    $is_chat_pro =
        \App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro') &&
        (route('dashboard.user.openai.chat.pro.index') === $currentUrl ||
            route('chat.pro') === $currentUrl ||
            route('dashboard.user.openai.chat.pro.index') === $previousUrl ||
            route('chat.pro') === $previousUrl);
    $is_chat_pro_image = isset($website_url) && $website_url === 'chatpro-image' && \App\Helpers\Classes\MarketplaceHelper::isRegistered('ai-chat-pro-image-chat');

    $messages = $messages ?? collect();

    $eagerLoads = [];
    if ($canvas_enabled) {
        $eagerLoads[] = 'tiptapContent';
    }
    if ($is_chat_pro_image) {
        $eagerLoads[] = 'aiChatProImages';
    }
    if (
        $messages instanceof \Illuminate\Support\Collection &&
        method_exists($messages, 'loadMissing') &&
        $messages->isNotEmpty() &&
        $eagerLoads !== []
    ) {
        $messages->loadMissing($eagerLoads);
    }

    $multi_model_message_pairs = [];
    if ($is_chat_pro) {
        foreach ($messages as $message) {
            if (isset($message->shared_uuid) && !empty($message->shared_uuid)) {
                $multi_model_message_pairs[$message->shared_uuid][] = $message;
            }
        }
    }
@endphp

@foreach ($messages ?? [] as $message)
    @continue(isset($category) && ($category?->slug == 'ai_vision' || $category?->slug === 'ai_realtime_voice_chat') && count($chat?->messages) === 1)

    @php
        $is_multi_model_message = $is_chat_pro && isset($message->shared_uuid) && !empty($message->shared_uuid);
        // This batch is "older messages", not the last one.
        $isLastMessage = false;
    @endphp

    @include('panel.user.openai_chat.components.chat_user_message')

    @if ($is_chat_pro)
        @if (!$is_multi_model_message)
            @include('panel.user.openai_chat.components.chat_ai_message', [
                'website_url' => $website_url ?? null,
                'isLastMessage' => $isLastMessage
            ])
        @else
            <div class="multi-model-response-wrap grid grid-cols-1 gap-x-6 gap-y-5 lg:grid-cols-2">
                @php
                    $current_shared_uuid = $message->shared_uuid;
                    $paired_messages = $multi_model_message_pairs[$current_shared_uuid] ?? [];
                @endphp

                @foreach ($paired_messages as $pair_message)
                    @include('panel.user.openai_chat.components.chat_ai_message', [
                        'message' => $pair_message,
                        'website_url' => $website_url ?? null,
                        'isLastMessage' => false
                    ])
                @endforeach

                @php
                    unset($multi_model_message_pairs[$current_shared_uuid]);
                @endphp
            </div>
        @endif
    @else
        @include('panel.user.openai_chat.components.chat_ai_message', [
            'website_url' => $website_url ?? null,
            'isLastMessage' => $isLastMessage
        ])
    @endif
@endforeach

