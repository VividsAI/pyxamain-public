
@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Dashboard'))
@section('titlebar_title')
    {{ __('Welcome') }}, {{ $userName }} 👋🏻
@endsection
@section('titlebar_after')
<style>
    .user-dash h3,h2,h4{
        color: black !important;
    }
    .lqd-table span{
                color: black !important;

    }
    .text-heading-foreground{
                        color: black !important;

    }
</style>
    <ul
        class="lqd-filter-list mt-1 flex list-none flex-wrap items-center gap-x-3 gap-y-2 text-heading-foreground max-sm:gap-3"
        x-data="{}"
    >
        @foreach ($sleekTitlebarLinks as $link)
            <li>
                <x-button
                    @class([
                        'lqd-filter-btn inline-flex px-2.5 py-0.5 text-2xs leading-tight transition-colors hover:translate-y-0 hover:bg-foreground/5 [&.active]:bg-foreground/5',
                        'active' => $loop->first,
                    ])
                    variant="ghost"
                    href="{{ $link['link'] }}"
                    x-data="{}"
                >
                    @lang($link['label'])
                </x-button>
            </li>
        @endforeach
        
    </ul>
@endsection

@push('css')
    <style>
        .qs-card { background:#eef0f5; border-radius:16px; padding:20px; width:100%; max-width:none; height:100%; }
        .qs-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:6px; }
        .qs-header-left { display:flex; align-items:center; gap:10px; }
        .qs-icon-wrap { width:36px; height:36px; background:#dff4f6; border-radius:9px; display:flex; align-items:center; justify-content:center; }
        .qs-icon-wrap svg { width:18px; height:18px; }
        .qs-title { font-size:18px; font-weight:700; color:#111827; }
        .qs-subtitle { font-size:12.5px; color:#6b7280; margin-bottom:16px; }
        .qs-subtitle span { color:#1a9db0; font-weight:600; }
        .qs-grid { display:grid; grid-template-columns:repeat(3, 1fr); gap:12px; }
        .qs-btn { border-radius:14px; cursor:pointer; display:flex; flex-direction:column; overflow:hidden; text-decoration:none; border:1.5px solid transparent; transition:transform .18s, border-color .18s, box-shadow .18s; position:relative; }
        .qs-btn:hover { transform:translateY(-3px); box-shadow:0 8px 24px rgba(0,0,0,.10); }
        .qs-btn:active { transform:translateY(0); }
        .qs-btn.chat:hover { border-color:#3ab5c6; }
        .qs-btn.image:hover { border-color:#5b8fd9; }
        .qs-btn.video:hover { border-color:#f97316; }
        .qs-banner { height:150px; display:flex; align-items:center; justify-content:center; position:relative; overflow:hidden; }
        .qs-banner.chat { background:linear-gradient(135deg,#0fa8bc 0%,#3ab5c6 50%,#5bcfe0 100%); }
        .qs-banner.image { background:linear-gradient(135deg,#3a6fd9 0%,#5b8fd9 50%,#7eaaee 100%); }
        .qs-banner.video { background:linear-gradient(135deg,#e05a0a 0%,#f97316 50%,#ffaa5e 100%); }
        .qs-bubble { position:absolute; border-radius:50%; background:rgba(255,255,255,.12); }
        .qs-b1 { width:70px; height:70px; top:-20px; right:-15px; }
        .qs-b2 { width:40px; height:40px; bottom:-10px; left:10px; }
        .qs-b3 { width:20px; height:20px; top:10px; left:30px; background:rgba(255,255,255,.08); }
        .qs-banner-icon { position:relative; z-index:1; }
        .qs-banner-icon svg { width:42px; height:42px; filter:drop-shadow(0 2px 6px rgba(0,0,0,.18)); }
        .qs-info { background:#fff; min-height:68px; padding:16px 14px; display:flex; align-items:center; justify-content:space-between; transition:background .15s; }
        .qs-btn:hover .qs-info { background:#f7feff; }
        .qs-label { font-size:13px; font-weight:700; color:#111827; }
        .qs-desc { font-size:10.5px; color:#6b7280; margin-top:2px; }
        .qs-arrow { font-size:16px; font-weight:700; line-height:1; flex-shrink:0; }
        .qs-arrow.chat { color:#1a9db0; }
        .qs-arrow.image { color:#4a7fd4; }
        .qs-arrow.video { color:#e8620e; }
        @media (max-width: 767px) {
            .qs-grid { grid-template-columns:1fr; }
        }
    </style>
@endpush

@section('content')
    <div class="flex flex-wrap justify-between gap-y-8 pt-10 user-dash">
        <div
            class="grid w-full grid-cols-1 gap-10"
            id="all"
        >
            @if ($announcementActive && !$dashNotifySeen)
                <div
                    class="lqd-announcement"
                    x-data="{ show: !localStorage.getItem('lqd-announcement-dismissed') }"
                    x-ref="announcement"
                >
                    <script>
                        const announcementDismissed = localStorage.getItem('lqd-announcement-dismissed');
                        if (announcementDismissed) {
                            document.querySelector('.lqd-announcement').style.display = 'none';
                        }
                    </script>

                    <x-card
                        class="lqd-announcement-card relative bg-cover bg-center"
                        size="lg"
                        x-ref="announcementCard"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <h3 class="mb-3">
                                    @lang($announcementTitle)
                                </h3>
                                <p class="mb-4">
                                    @lang($announcementDescription)
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <x-button
                                        class="font-medium"
                                        href="{{ $announcementUrl }}"
                                    >
                                        <x-tabler-plus class="size-4" />
                                        {{ $announcementButtonText }}
                                    </x-button>
                                    <x-button
                                        class="font-medium"
                                        href="javascript:void(0)"
                                        variant="ghost-shadow"
                                        hover-variant="danger"
                                        @click.prevent="dismiss()"
                                    >
                                        @lang('Dismiss')
                                    </x-button>
                                </div>
                            </div>
                            @if ($announcementImageDark)
                                <img
                                    class="announcement-img announcement-img-dark peer hidden w-28 shrink-0 dark:block"
                                    src="{{ $announcementImageDark }}"
                                    alt="@lang($announcementTitle)"
                                >
                            @endif
                            <img
                                class="announcement-img announcement-img-light w-28 shrink-0 dark:peer-[&.announcement-img-dark]:hidden"
                                src="{{ $announcementImage }}"
                                alt="@lang($announcementTitle)"
                            >
                        </div>
                    </x-card>
                </div>
            @endif
            <x-card size="lg">
                <h3 class="mb-6 flex items-center gap-3">
                    {{-- blade-formatter-disable --}}
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" > <path fill-rule="evenodd" clip-rule="evenodd" d="M18.7588 7.85618L17.1437 8.18336V8.18568C16.3659 8.34353 15.6517 8.72701 15.0905 9.28825C14.5292 9.8495 14.1458 10.5636 13.9879 11.3415L13.6607 12.9565C13.6262 13.1155 13.5383 13.2578 13.4117 13.3599C13.285 13.462 13.1273 13.5177 12.9646 13.5177C12.8019 13.5177 12.6442 13.462 12.5175 13.3599C12.3909 13.2578 12.303 13.1155 12.2685 12.9565L11.9413 11.3415C11.7837 10.5635 11.4003 9.84922 10.839 9.28793C10.2777 8.72663 9.56345 8.34324 8.78546 8.18568L7.17042 7.8585C7.00937 7.82552 6.86464 7.73795 6.76071 7.61058C6.65678 7.48321 6.60001 7.32386 6.60001 7.15946C6.60001 6.99507 6.65678 6.83572 6.76071 6.70835C6.86464 6.58098 7.00937 6.4934 7.17042 6.46043L8.78546 6.13324C9.56339 5.97554 10.2776 5.5921 10.8389 5.03084C11.4001 4.46957 11.7836 3.75536 11.9413 2.97743L12.2685 1.36239C12.303 1.20344 12.3909 1.06109 12.5175 0.959015C12.6442 0.856935 12.8019 0.80127 12.9646 0.80127C13.1273 0.80127 13.285 0.856935 13.4117 0.959015C13.5383 1.06109 13.6262 1.20344 13.6607 1.36239L13.9879 2.97743C14.1458 3.75529 14.5292 4.46943 15.0905 5.03067C15.6517 5.59192 16.3659 5.9754 17.1437 6.13324L18.7588 6.45811C18.9198 6.49108 19.0645 6.57866 19.1685 6.70603C19.2724 6.8334 19.3292 6.99275 19.3292 7.15714C19.3292 7.32154 19.2724 7.48089 19.1685 7.60826C19.0645 7.73563 18.9198 7.8232 18.7588 7.85618ZM6.94895 16.0393L6.51038 16.1286C5.96946 16.2383 5.47282 16.5037 5.08244 16.8939C4.69206 17.2841 4.42523 17.7806 4.31524 18.3214L4.2259 18.76C4.202 18.8835 4.13584 18.9949 4.03877 19.075C3.9417 19.1551 3.81978 19.1989 3.69394 19.1989C3.56809 19.1989 3.44617 19.1551 3.3491 19.075C3.25204 18.9949 3.18587 18.8835 3.16197 18.76L3.07263 18.3214C2.96278 17.7805 2.69599 17.2839 2.30559 16.8937C1.91518 16.5035 1.41847 16.237 0.877485 16.1274L0.43892 16.0381C0.315366 16.0142 0.203985 15.948 0.123895 15.851C0.0438042 15.7539 0 15.632 0 15.5061C0 15.3803 0.0438042 15.2584 0.123895 15.1613C0.203985 15.0642 0.315366 14.9981 0.43892 14.9742L0.877485 14.8848C1.41862 14.7752 1.91545 14.5085 2.30587 14.1181C2.69629 13.7276 2.96299 13.2308 3.07263 12.6897L3.16197 12.2511C3.18587 12.1276 3.25204 12.0162 3.3491 11.9361C3.44617 11.856 3.56809 11.8122 3.69394 11.8122C3.81978 11.8122 3.9417 11.856 4.03877 11.9361C4.13584 12.0162 4.202 12.1276 4.2259 12.2511L4.31524 12.6897C4.42482 13.231 4.69148 13.728 5.08189 14.1186C5.4723 14.5092 5.96915 14.7761 6.51038 14.886L6.94895 14.9753C7.0725 14.9992 7.18388 15.0654 7.26397 15.1625C7.34407 15.2595 7.38787 15.3814 7.38787 15.5073C7.38787 15.6331 7.34407 15.7551 7.26397 15.8521C7.18388 15.9492 7.0725 16.0154 6.94895 16.0393Z" fill="url(#paint0_linear_213_525)" /> <defs> <linearGradient id="paint0_linear_213_525" x1="1.1976e-07" y1="4.55439" x2="15.5124" y2="18.9291" gradientUnits="userSpaceOnUse" > <stop stop-color="#82E2F4" /> <stop offset="0.502" stop-color="#8A8AED" /> <stop offset="1" stop-color="#6977DE" /> </linearGradient> </defs> </svg>
					{{-- blade-formatter-enable --}}
                    @lang('Hey, How can I help you?')
                </h3>
                <x-header-search
                    class="mb-5 w-full"
                    class:input="bg-background border-none h-12 text-heading-foreground shadow-[0_4px_8px_rgba(0,0,0,0.05)] placeholder:text-heading-foreground"
                    size="lg"
                    in-content
                />
                <x-button
                    class="group text-[12px] font-medium text-heading-foreground"
                    variant="link"
                    href="{{ $createBlankDocumentHrefSleek }}"
                >
                    @lang('Create a Blank Document')
                    <span
                        class="inline-flex size-9 items-center justify-center rounded-button bg-background shadow transition-all group-hover:scale-110 group-hover:bg-heading-foreground group-hover:text-header-background"
                    >
                        <x-tabler-plus class="size-4" />
                    </span>
                </x-button>
            </x-card>
        </div>

        @if ($ongoingPayments != null)
            <div class="w-full">
                @include('panel.user.finance.ongoingPayments')
            </div>
        @endif

        <div class="flex w-full flex-col gap-8 xl:flex-row xl:items-stretch">
            <div
                class="flex w-full xl:w-[48%] 2xl:w-[48%]"
                id="plan"
            >
                @include('panel.user.finance.subscriptionStatus')
            </div>

            <div
                id="overview"
                class="flex w-full xl:w-[52%] 2xl:w-[52%]"
            >
                <div class="qs-card">
                    <div class="qs-header">
                        <div class="qs-header-left">
                            <div class="qs-icon-wrap">
                                <svg viewBox="0 0 20 20" fill="none">
                                    <circle cx="10" cy="10" r="3" fill="#3ab5c6" />
                                    <circle cx="10" cy="4" r="1.5" fill="#3ab5c6" opacity=".5" />
                                    <circle cx="10" cy="16" r="1.5" fill="#3ab5c6" opacity=".5" />
                                    <circle cx="4" cy="10" r="1.5" fill="#3ab5c6" opacity=".5" />
                                    <circle cx="16" cy="10" r="1.5" fill="#3ab5c6" opacity=".5" />
                                </svg>
                            </div>
                            <span class="qs-title">{{ __('What would you create today?') }}</span>
                        </div>
                    </div>

                    <p class="qs-subtitle">{{ __('Pick a tool and start generating') }} - <span>{{ __('it only takes seconds.') }}</span></p>

                    <div class="qs-grid">
                        <a class="qs-btn chat" href="{{ url('/dashboard/user/openai/chat/ai-chat') }}">
                            <div class="qs-banner chat">
                                <span class="qs-bubble qs-b1"></span>
                                <span class="qs-bubble qs-b2"></span>
                                <span class="qs-bubble qs-b3"></span>
                                <div class="qs-banner-icon">
                                    <svg viewBox="0 0 34 34" fill="none">
                                        <rect width="34" height="34" rx="10" fill="rgba(255,255,255,0.18)" />
                                        <path d="M24 7H10a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h4l3 4 3-4h4a3 3 0 0 0 3-3V10a3 3 0 0 0-3-3Z" fill="white" opacity=".9" />
                                        <path d="M11 14h12M11 18h7" stroke="#3ab5c6" stroke-width="1.8" stroke-linecap="round" />
                                    </svg>
                                </div>
                            </div>
                            <div class="qs-info">
                                <div>
                                    <div class="qs-label">{{ __('AI Chat') }}</div>
                                    <div class="qs-desc">{{ __('Write, ask & brainstorm') }}</div>
                                </div>
                                <span class="qs-arrow chat">→</span>
                            </div>
                        </a>

                        <a class="qs-btn image" href="{{ url('/dashboard/user/openai/generator/ai_image_generator') }}">
                            <div class="qs-banner image">
                                <span class="qs-bubble qs-b1"></span>
                                <span class="qs-bubble qs-b2"></span>
                                <span class="qs-bubble qs-b3"></span>
                                <div class="qs-banner-icon">
                                    <svg viewBox="0 0 34 34" fill="none">
                                        <rect width="34" height="34" rx="10" fill="rgba(255,255,255,0.18)" />
                                        <rect x="6" y="6" width="22" height="22" rx="4" fill="white" opacity=".9" />
                                        <circle cx="12" cy="12" r="2.5" fill="#5b8fd9" />
                                        <path d="M6 22l6-6 4 4 3-3 9 9" stroke="#5b8fd9" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </div>
                            </div>
                            <div class="qs-info">
                                <div>
                                    <div class="qs-label">{{ __('AI Image') }}</div>
                                    <div class="qs-desc">{{ __('Generate visuals fast') }}</div>
                                </div>
                                <span class="qs-arrow image">→</span>
                            </div>
                        </a>

                        <a class="qs-btn video" href="{{ url('/dashboard/user/ai-video-pro') }}">
                            <div class="qs-banner video">
                                <span class="qs-bubble qs-b1"></span>
                                <span class="qs-bubble qs-b2"></span>
                                <span class="qs-bubble qs-b3"></span>
                                <div class="qs-banner-icon">
                                    <svg viewBox="0 0 34 34" fill="none">
                                        <rect width="34" height="34" rx="10" fill="rgba(255,255,255,0.18)" />
                                        <rect x="4" y="8" width="18" height="18" rx="4" fill="white" opacity=".9" />
                                        <path d="M22 13l8-4v16l-8-4V13Z" fill="white" opacity=".9" />
                                        <path d="M11 13l6 4-6 4v-8Z" fill="#f97316" />
                                    </svg>
                                </div>
                            </div>
                            <div class="qs-info">
                                <div>
                                    <div class="qs-label">{{ __('AI Video') }}</div>
                                    <div class="qs-desc">{{ __('Bring ideas to life') }}</div>
                                </div>
                                <span class="qs-arrow video">→</span>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div
            class="w-full"
            id="recents"
        >
            <x-card
                class="flex min-h-full flex-col text-xs"
                class:head="pt-8 px-0 mx-8 border-border"
                class:body="flex flex-wrap px-8 pt-2 pb-8 grow"
                size="lg"
            >
                <x-slot:head
                    class="flex items-center justify-between gap-2"
                >
                    <h2 class="m-0 flex items-center gap-4">
                        {{-- blade-formatter-disable --}}
						<svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
							<rect width="40" height="40" rx="8" fill="#6FB3C9" fill-opacity="0.12"/>
							<path d="M25.8213 27.0825C25.3171 28.375 24.0888 29.2092 22.7046 29.2092H17.2963C15.9029 29.2092 14.6838 28.375 14.1796 27.0825C13.6754 25.7809 14.0238 24.3417 15.0504 23.4067L18.763 20.0425H21.2471L24.9505 23.4067C25.9771 24.3417 26.3163 25.7809 25.8213 27.0825Z" fill="#B6D8E5"/>
							<path d="M21.6683 25.6283H18.3317C17.9833 25.6283 17.7083 25.3442 17.7083 25.005C17.7083 24.6567 17.9925 24.3817 18.3317 24.3817H21.6683C22.0167 24.3817 22.2917 24.6658 22.2917 25.005C22.2917 25.3442 22.0075 25.6283 21.6683 25.6283Z" fill="#6FB3C9"/>
							<path d="M25.8206 12.96C25.3164 11.6675 24.0881 10.8333 22.7039 10.8333H17.2955C15.9114 10.8333 14.683 11.6675 14.1789 12.96C13.6839 14.2617 14.023 15.7008 15.0589 16.6358L18.7622 20H21.2464L24.9497 16.6358C25.9764 15.7008 26.3156 14.2617 25.8206 12.96ZM21.6681 15.6275H18.3314C17.983 15.6275 17.708 15.3433 17.708 15.0042C17.708 14.665 17.9922 14.3808 18.3314 14.3808H21.6681C22.0164 14.3808 22.2914 14.665 22.2914 15.0042C22.2914 15.3433 22.0072 15.6275 21.6681 15.6275Z" fill="#6FB3C9"/>
						</svg>
						{{-- blade-formatter-enable --}}
                        {{ __('Recently Launched Documents') }}
                    </h2>

                    <a
                        class="text-2xs underline max-md:hidden"
                        href="{{ route('dashboard.user.openai.documents.all') }}"
                    >
                        @lang('See All Documents')
                    </a>
                </x-slot:head>

                <x-table
                    class="text-xs"
                    variant="none"
                >
                    <x-slot:head
                        class="text-xs font-normal normal-case tracking-normal text-foreground [&_th]:font-normal [&_th]:first:ps-0 [&_th]:last:pe-0"
                    >
                        <th>
                            @lang('Templates Information')
                        </th>
                        <th>
                            @lang('Category')
                        </th>
                        <th>
                            @lang('In')
                        </th>
                        <th>
                            @lang('Date')
                        </th>
                    </x-slot:head>
                    <x-slot:body
                        class="[&_td]:px-0"
                    >
                        @foreach ($recentDocs as $entry)
                            @if ($entry->generator != null)
                                <tr class="relative transition-colors hover:bg-foreground/5">
                                    <td>
                                        <a
                                            class="flex items-center gap-2"
                                            href="{{ route('dashboard.user.openai.documents.single', $entry->slug) }}"
                                        >
                                            <x-lqd-icon
                                                size="sm"
                                                style="background: {{ $entry->generator->color }}"
                                            >
                                                <span class="flex size-3.5">
                                                    @if ($entry->generator->image !== 'none')
                                                        {!! html_entity_decode($entry->generator->image) !!}
                                                    @endif
                                                </span>
                                            </x-lqd-icon>
                                            <span class="block text-xs text-heading-foreground">
                                                {{ __($entry->generator->title) }}
                                            </span>
                                        </a>
                                    </td>
                                    <td>
                                        {{ @ucfirst($entry->generator->type) }}
                                    </td>
                                    <td class="text-heading-foreground">
                                        @lang('In Workbook')
                                    </td>
                                    <td>
                                        <span class="opacity-80">
                                            {{ $entry->created_at->format('M d, Y') }}
                                        </span>
                                    </td>
                                    <td
                                        class="w-0 p-0"
                                        colspan="0"
                                    >
                                        <a
                                            class="absolute inset-0 max-sm:hidden"
                                            href="{{ route('dashboard.user.openai.documents.single', $entry->slug) }}"
                                        >
                                            <span class="sr-only ">
                                                {{ __('View') }}
                                            </span>
                                        </a>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </x-slot:body>
                </x-table>
            </x-card>
        </div>
    </div>
@endsection

@push('script')
    @includeFirst(['onboarding::include.introduction', 'panel.admin.onboarding.include.introduction', 'vendor.empty'])
    @includeFirst(['onboarding-pro::include.introduction', 'panel.admin.onboarding-pro.include.introduction', 'vendor.empty'])
    <script>
        function dismiss() {
            // localStorage.setItem('lqd-announcement-dismissed', true);
            document.querySelector('.lqd-announcement').style.display = 'none';
            $.ajax({
                url: '{{ route('dashboard.user.dash_notify_seen') }}',
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    /* console.log(response); */
                }
            });
        }
    </script>
@endpush
