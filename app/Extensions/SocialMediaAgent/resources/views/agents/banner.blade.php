@php
    $banner_bg_light = asset('vendor/social-media-agent/images/img-6.jpg');
    $banner_bg_dark = asset('vendor/social-media-agent/images/img-6-dark.png');
@endphp

@push('css')
    <style>
        .social-media-agent-agents-banner {
            background-image: url({{ $banner_bg_light }});
        }

        .theme-dark .social-media-agent-agents-banner {
            background-image: url({{ $banner_bg_dark }});
        }
    </style>
@endpush

<div class="social-media-agent-agents-banner mb-10 overflow-hidden rounded-2xl bg-cover bg-center dark:bg-white/[3%]">
    <div class="flex flex-col lg:min-h-[300px] lg:flex-row lg:items-stretch">
        <div class="flex flex-1 flex-col justify-center px-6 py-10 sm:px-10 sm:py-12 lg:max-w-[58%] lg:px-12 lg:py-14">
            @if ($determineAgentOfMonth)
                <p class="mb-5 inline-flex w-fit items-center gap-2 rounded-full bg-background/70 px-3 py-1.5 text-xs font-medium text-heading-foreground shadow-sm backdrop-blur-sm dark:bg-white/10">
                    <x-tabler-star class="size-4 text-emerald-500" />
                    @lang('Agent of the month: :name', ['name' => $determineAgentOfMonth->name])
                </p>
            @endif

            <h2 class="mb-3 text-[28px] font-semibold leading-tight text-heading-foreground sm:text-[32px]">
                <span class="mb-1 block text-lg font-medium text-heading-foreground/60 sm:text-xl">
                    @lang('We’re your social media agents') 👋
                </span>
                @lang('We learn and improve over time.')
            </h2>

            <p class="mb-8 max-w-lg text-sm leading-relaxed text-heading-foreground/70">
                @lang('Create agents for each brand or channel. They generate posts, schedule content, and you can review per-post analytics when published.')
            </p>

            <div>
                <x-button
                    href="{{ route('dashboard.user.social-media.agent.create') }}"
                    size="lg"
                >
                    <x-tabler-plus class="size-4" />
                    @lang('Add Agent')
                </x-button>
            </div>
        </div>

        <div class="relative flex min-h-[200px] flex-1 items-end justify-center bg-gradient-to-t from-black/[0.03] to-transparent px-4 pb-0 pt-4 sm:min-h-[240px] lg:min-h-0 lg:justify-end lg:bg-none lg:px-8 lg:pt-0">
            <img
                class="relative z-[1] max-h-[220px] w-auto max-w-full object-contain sm:max-h-[260px] lg:absolute lg:bottom-0 lg:end-0 lg:max-h-[92%] lg:max-w-[min(100%,520px)] lg:object-contain lg:object-bottom"
                width="520"
                height="480"
                src="{{ asset('vendor/social-media-agent/images/img-8.png') }}"
                alt=""
                aria-hidden="true"
            >
        </div>
    </div>
</div>
