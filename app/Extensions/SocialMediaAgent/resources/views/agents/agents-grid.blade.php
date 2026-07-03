@php
    use Illuminate\Support\Str;
@endphp

<div class="pb-6">
    @if ($agents->isEmpty())
        <x-card class:body="px-8 py-12 text-center">
            <div class="mx-auto mb-5 inline-flex size-16 items-center justify-center rounded-full bg-primary/10 text-primary">
                <x-tabler-sparkles class="size-8" />
            </div>
            <h2 class="mb-2 text-lg font-semibold">@lang('No agents yet')</h2>
            <p class="mx-auto mb-6 max-w-md text-sm text-heading-foreground/60">
                @lang('Create your first AI social media agent to automate posting across multiple platforms.')
            </p>
            <x-button href="{{ route('dashboard.user.social-media.agent.create') }}" size="lg">
                <x-tabler-plus class="size-4" />
                @lang('Add Agent')
            </x-button>
        </x-card>
    @else
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h2 class="m-0 text-lg font-semibold">@lang('Social Media Agents')</h2>
            <span class="rounded-full bg-heading-foreground/5 px-3 py-1 text-xs font-medium text-heading-foreground/70">
                {{ $agents->count() }} @lang('agents')
            </span>
        </div>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($agents as $agent)
                @php
                    $isActive = $app_is_demo ? true : (bool) $agent->is_active;
                    $avgImpressions = $app_is_demo
                        ? number_format(rand(120, 690))
                        : (filled($agent->average_impressions) ? number_format((float) $agent->average_impressions) : '—');
                    $avgEngagement = $app_is_demo
                        ? number_format(rand(80, 150) / 10, 1) . '%'
                        : (filled($agent->average_engagement) ? number_format((float) $agent->average_engagement, 1) . '%' : '—');
                @endphp

                <x-card class="h-full" class:body="relative flex h-full flex-col p-6">
                    <div class="absolute end-4 top-4">
                        <x-dropdown.dropdown anchor="end" offsetY="15px">
                            <x-slot:trigger class="size-10 p-0" variant="outline" size="none">
                                <x-tabler-dots class="size-5" />
                            </x-slot:trigger>
                            <x-slot:dropdown class="min-w-48 p-2">
                                <x-button
                                    class="w-full justify-start !rounded px-2 py-2 text-start hover:bg-foreground/5"
                                    variant="link"
                                    href="{{ route('dashboard.user.social-media.agent.edit', $agent) }}"
                                >
                                    @lang('Edit')
                                </x-button>
                                @if (\App\Helpers\Classes\Helper::appIsDemo())
                                    <x-button
                                        class="w-full justify-start !rounded px-2 py-2 text-start"
                                        type="button"
                                        hover-variant="danger"
                                        variant="link"
                                        onclick="return toastr.info('{{ __('This feature is disabled in Demo version.') }}');"
                                    >
                                        @lang('Delete')
                                    </x-button>
                                @else
                                    <form
                                        action="{{ route('dashboard.user.social-media.agent.destroy', $agent) }}"
                                        method="POST"
                                        onsubmit="return confirm(@json(__('Are you sure you want to delete this agent? Generated posts will be kept.')))"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <x-button
                                            class="w-full justify-start !rounded px-2 py-2 text-start"
                                            type="submit"
                                            hover-variant="danger"
                                            variant="link"
                                        >
                                            @lang('Delete')
                                        </x-button>
                                    </form>
                                @endif
                            </x-slot:dropdown>
                        </x-dropdown.dropdown>
                    </div>

                    <div class="mb-5 flex flex-col items-center text-center">
                        <figure class="mb-4 inline-grid size-24 place-items-center overflow-hidden rounded-full bg-gradient-to-br from-heading-foreground/10 to-heading-foreground/40 text-white">
                            @if ($agent->image)
                                <img class="size-full object-cover" src="{{ $agent->image }}" alt="{{ $agent->name }}">
                            @else
                                <x-tabler-user class="size-10 text-heading-foreground/70" />
                            @endif
                        </figure>

                        <span @class([
                            'mb-3 inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide',
                            'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' => $isActive,
                            'bg-heading-foreground/10 text-heading-foreground/60' => ! $isActive,
                        ])>
                            <span @class([
                                'inline-flex size-1.5 rounded-full',
                                'bg-emerald-500' => $isActive,
                                'bg-heading-foreground/40' => ! $isActive,
                            ])></span>
                            {{ $isActive ? __('Active') : __('Inactive') }}
                        </span>

                        <h3 class="mb-1 text-base font-semibold text-heading-foreground">
                            {{ $agent->name }}
                        </h3>

                        @if ($agent->description)
                            <p class="mb-2 line-clamp-2 text-xs leading-relaxed text-heading-foreground/60">
                                {{ $agent->description }}
                            </p>
                        @endif

                        <p class="mb-0 text-[11px] text-heading-foreground/50">
                            @lang('Created') {{ $agent->created_at?->timezone(config('app.timezone'))->format('M j, Y') }}
                        </p>
                    </div>

                    @if (filled($agent->platform_ids))
                        <div class="mb-5 flex flex-wrap justify-center gap-2">
                            @foreach ($agent->platform_ids as $platform_id)
                                @php
                                    $platform = $platforms->firstWhere('id', $platform_id);
                                @endphp
                                @continue(! $platform)
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full border border-heading-foreground/10 bg-heading-foreground/[0.03] px-2.5 py-1 text-[11px] font-medium"
                                    title="{{ $platform->name }}"
                                >
                                    <img
                                        class="size-4 dark:hidden"
                                        src="{{ asset('vendor/social-media/icons/' . $platform->platform . '.svg') }}"
                                        alt=""
                                    >
                                    <img
                                        class="hidden size-4 dark:block"
                                        src="{{ asset('vendor/social-media/icons/' . $platform->platform . '-mono-light.svg') }}"
                                        alt=""
                                    >
                                    {{ Str::headline($platform->platform) }}
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-auto grid grid-cols-2 gap-3 border-t border-heading-foreground/10 pt-4">
                        <div class="rounded-xl bg-heading-foreground/[0.03] px-3 py-3">
                            <p class="mb-1 text-[10px] font-medium uppercase tracking-wide text-heading-foreground/50">
                                @lang('Avg. Impressions')
                            </p>
                            <p class="mb-0 text-sm font-semibold text-heading-foreground">{{ $avgImpressions }}</p>
                        </div>
                        <div class="rounded-xl bg-heading-foreground/[0.03] px-3 py-3">
                            <p class="mb-1 text-[10px] font-medium uppercase tracking-wide text-heading-foreground/50">
                                @lang('Avg. Engagement')
                            </p>
                            <p class="mb-0 text-sm font-semibold text-heading-foreground">{{ $avgEngagement }}</p>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <x-button
                            class="w-full"
                            variant="outline"
                            size="sm"
                            href="{{ route('dashboard.user.social-media.agent.edit', $agent) }}"
                        >
                            @lang('Manage')
                        </x-button>
                        <x-button
                            class="w-full"
                            size="sm"
                            href="{{ route('dashboard.user.social-media.agent.posts') }}"
                        >
                            @lang('Posts')
                        </x-button>
                    </div>
                </x-card>
            @endforeach
        </div>
    @endif
</div>
