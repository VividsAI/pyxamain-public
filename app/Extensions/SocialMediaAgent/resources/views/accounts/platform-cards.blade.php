@php
    use Illuminate\Support\Str;
@endphp

<div class="lqd-social-media-cards-grid mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5">
    @foreach ($platforms as $platform)
        @php
            $image = 'vendor/social-media/icons/' . $platform->value . '.svg';
            $image_dark_version = 'vendor/social-media/icons/' . $platform->value . '-mono-light.svg';
            $late_route_exists = \Illuminate\Support\Facades\Route::has('late.connect');
            $oauth_href = $late_route_exists
                ? route('late.connect', ['platform' => $platform->value, 'extension' => 'social-media-pro'])
                : '#';
        @endphp
        <x-card
            class="lqd-social-media-card flex flex-col text-heading-foreground transition-all hover:scale-105 hover:border-heading-foreground/10 hover:shadow-lg hover:shadow-black/5"
            class:body="flex flex-col"
        >
            <figure class="mb-8 w-8 transition-all group-hover/card:scale-125">
                <img
                    class="h-auto w-full dark:hidden"
                    src="{{ asset($image) }}"
                    alt="{{ $platform->label() }}"
                />
                <img
                    class="hidden h-auto w-full dark:block"
                    src="{{ asset($image_dark_version) }}"
                    alt="{{ $platform->label() }}"
                />
            </figure>
            <h4 class="mb-2 text-lg text-inherit">
                {{ $platform->label() }}
            </h4>
            <a
                @class([
                    'relative z-10 opacity-70',
                    'pointer-events-none opacity-40 saturate-0' => !$late_route_exists,
                ])
                target="_blank"
                href="{{ $oauth_href }}"
            >
                @lang('Add New Account')
            </a>
            <a
                @class([
                    'absolute inset-0 z-2 inline-block',
                    'pointer-events-none' => !$late_route_exists,
                ])
                target="_blank"
                href="{{ $oauth_href }}"
            ></a>
        </x-card>
    @endforeach
</div>
