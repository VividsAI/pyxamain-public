@extends('panel.layout.app')
@section('title', 'Support Request #' . $ticket->ticket_id)
@section('titlebar_actions', '')

@section('content')
    <div class="py-10">
        <x-card size="none">
            <div class="flex h-[75vh] overflow-hidden max-md:h-auto max-md:flex-col">
                <div class="w-full">
                    <div class="conversation-area flex grow flex-col justify-between max-md:max-h-[100vh] lg:h-full">
                        <div class="overflow-hidden">
                            @if ($messages->hasPages())
                                <div class="border-b px-4 py-3 flex flex-wrap items-center justify-between gap-3 bg-muted/30">
                                    <span class="text-sm text-muted-foreground">
                                        {{ __('Showing latest') }} {{ $messages->count() }} {{ __('of') }} {{ $messages->total() }} {{ __('messages') }}
                                    </span>
                                    <nav class="flex items-center gap-1" aria-label="{{ is_string($paginationLabel = __('Pagination')) ? $paginationLabel : 'Pagination' }}">
                                        @if ($messages->onFirstPage())
                                            <span class="flex w-8 h-8 items-center justify-center rounded-full bg-muted text-muted-foreground opacity-60 cursor-not-allowed" aria-disabled="true">
                                                <x-tabler-chevron-left class="size-4" />
                                            </span>
                                        @else
                                            <a href="{{ $messages->previousPageUrl() }}" class="flex w-8 h-8 items-center justify-center rounded-full bg-background border border-border text-foreground transition-all hover:bg-primary/10 hover:border-primary/20" rel="prev" aria-label="{{ is_string($prev = __('Previous')) ? $prev : 'Previous' }}">
                                                <x-tabler-chevron-left class="size-4" />
                                            </a>
                                        @endif
                                        @if ($messages->hasMorePages())
                                            <a href="{{ $messages->nextPageUrl() }}" class="flex w-8 h-8 items-center justify-center rounded-full bg-background border border-border text-foreground transition-all hover:bg-primary/10 hover:border-primary/20" rel="next" aria-label="{{ is_string($next = __('Next')) ? $next : 'Next' }}">
                                                <x-tabler-chevron-right class="size-4" />
                                            </a>
                                        @else
                                            <span class="flex w-8 h-8 items-center justify-center rounded-full bg-muted text-muted-foreground opacity-60 cursor-not-allowed" aria-disabled="true">
                                                <x-tabler-chevron-right class="size-4" />
                                            </span>
                                        @endif
                                    </nav>
                                </div>
                            @endif
                            <div class="chats-container h-full overflow-auto p-8 pb-12 max-md:max-h-[60vh] max-md:p-4 max-md:pb-12">
                                @foreach ($messages->sortBy('id') as $message)
                                    <div @class([
                                        'mb-2 flex flex-wrap lg:max-w-[50%]',
                                        'lg:ms-auto text-end justify-end' => $message->sender == 'user',
                                        'lg:me-auto' => $message->sender != 'user',
                                    ])>
                                        <strong class="mb-1 block w-full text-heading-foreground">
                                            @if ($message->sender == 'user')
                                                {{ $ticket->user?->fullName() }}
                                            @else
                                                {{ __('Administrator') }}
                                            @endif
                                        </strong>
                                        <div @class([
                                            'mb-2 rounded-3xl',
                                            'bg-secondary text-secondary-foreground' => $message->sender == 'user',
                                            'bg-clay text-heading-foreground' => $message->sender != 'user',
                                        ])>
                                            <p class="px-6 py-3">
                                                {{ is_string($message->message) ? $message->message : json_encode($message->message) }}
                                            </p>
                                        </div>
                                        <p class="w-full text-3xs font-normal opacity-50">
                                            {{ $message->created_at }}
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <form
                            class="flex items-end gap-3 px-3 pb-3 pt-4"
                            id="support_form"
                            onsubmit="return sendMessage('{{ $ticket->ticket_id }}');"
                        >
                            <x-forms.input
                                class="h-[52px] rounded-3xl pt-3.5"
                                id="message"
                                size="none"
                                container-class="w-full"
                                name="message"
                                type="textarea"
                                rows="1"
                                placeholder="{{ __('Your Message') }}"
                            />
                            <x-button
                                class="h-[52px] w-[52px] shrink-0 rounded-full"
                                id="send_message_button"
                                size="none"
                                type="submit"
                            >
                                <svg
                                    class="rtl:-scale-x-100"
                                    width="16"
                                    height="14"
                                    viewBox="0 0 16 14"
                                    fill="currentColor"
                                    xmlns="http://www.w3.org/2000/svg"
                                >
                                    <path d="M0.125 14V8.76172L11.375 7.25L0.125 5.73828V0.5L15.875 7.25L0.125 14Z" />
                                </svg>
                            </x-button>
                        </form>
                    </div>
                </div>

                <div class="flex w-1/4 shrink-0 grow-0 flex-col border-s font-medium text-heading-foreground max-md:w-full">
                    <p class="m-0 flex flex-wrap items-center gap-2 border-b px-5 py-4">
                        <x-tabler-ticket class="size-5" />
                        #{{ $ticket->ticket_id }}
                    </p>
                    <p class="m-0 flex flex-wrap items-center gap-2 border-b px-5 py-4">
                        <x-tabler-pencil-minus class="size-5" />
                        {{ is_string($ticket->subject) ? $ticket->subject : '' }}
                    </p>
                    <p class="m-0 flex flex-wrap items-center gap-2 border-b px-5 py-4">
                        <x-tabler-layout-2 class="size-5" />
                        {{ __(is_string($ticket->category) ? $ticket->category : '') }}
                    </p>
                    <p class="m-0 flex flex-wrap items-center gap-2 border-b px-5 py-4">
                        <x-tabler-chart-bubble class="size-5" />
                        {{ __(is_string($ticket->status) ? $ticket->status : '') }}
                    </p>
                </div>
            </div>
        </x-card>
    </div>
@endsection

@push('script')
    <script src="{{ custom_theme_url('/assets/js/panel/support.js') }}"></script>
    <script>
        (function () {
            var container = document.querySelector('.chats-container');
            if (!container) return;
            function scrollToBottom() {
                container.scrollTop = container.scrollHeight;
            }
            scrollToBottom();
            document.addEventListener('DOMContentLoaded', scrollToBottom);
            window.addEventListener('load', scrollToBottom);
        })();
    </script>
@endpush
