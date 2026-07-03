@php
    $filterState = is_array($filters ?? null) ? $filters : [];
    $dayOptions = $filterState['day_options'] ?? \App\Extensions\SocialMediaAgent\System\Services\LateAnalyticsDashboardService::dayFilterOptions();
    $platforms = $filterState['platforms'] ?? [];
    $profiles = $filterState['profiles'] ?? [];
    $selectedDays = (int) ($filterState['days'] ?? request('days', 30));
    $selectedPlatform = (string) ($filterState['platform'] ?? request('platform', 'all'));
    $selectedProfile = (string) ($filterState['profile_id'] ?? ($profiles[0]['value'] ?? ''));

    $selectClass = 'h-11 w-full appearance-none rounded-xl border border-heading-foreground/10 bg-background/80 pe-9 ps-10 text-sm text-heading-foreground shadow-sm transition focus:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/15';
@endphp

<x-card class="mb-6 overflow-visible" class:body="p-3 sm:p-4">
    <form
        method="GET"
        action="{{ route('dashboard.user.social-media.agent.analytics') }}"
        class="grid w-full grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)_auto] xl:items-end"
    >
        <div class="relative min-w-0">
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-heading-foreground/50">
                @lang('Date range')
            </label>
            <x-tabler-calendar class="pointer-events-none absolute start-3 top-[calc(50%+10px)] size-4 -translate-y-1/2 text-heading-foreground/45" />
            <select name="days" class="{{ $selectClass }}">
                @foreach ($dayOptions as $option)
                    <option value="{{ $option['value'] }}" @selected($selectedDays === (int) $option['value'])>
                        {{ $option['label'] }}
                    </option>
                @endforeach
            </select>
        </div>

        @if (count($profiles) > 0)
            <div class="relative min-w-0">
                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-heading-foreground/50">
                    @lang('Profile')
                </label>
                <x-tabler-user-circle class="pointer-events-none absolute start-3 top-[calc(50%+10px)] size-4 -translate-y-1/2 text-heading-foreground/45" />
                <select name="profile_id" class="{{ $selectClass }}">
                    @foreach ($profiles as $profile)
                        <option value="{{ $profile['value'] }}" @selected($selectedProfile === $profile['value'])>
                            {{ $profile['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="relative min-w-0">
            <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-heading-foreground/50">
                @lang('Platform')
            </label>
            <x-tabler-brand-instagram class="pointer-events-none absolute start-3 top-[calc(50%+10px)] size-4 -translate-y-1/2 text-heading-foreground/45" />
            <select name="platform" class="{{ $selectClass }}">
                <option value="all" @selected($selectedPlatform === 'all')>@lang('All platforms')</option>
                @foreach ($platforms as $platform)
                    <option value="{{ $platform['value'] }}" @selected($selectedPlatform === $platform['value'])>
                        {{ $platform['label'] }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex flex-col gap-2 sm:col-span-2 sm:flex-row sm:items-center xl:col-span-1">
            <x-button class="h-11 w-full rounded-xl px-6 sm:flex-1 xl:w-auto" type="submit">
                @lang('Apply filters')
            </x-button>
            <a
                href="{{ route('dashboard.user.social-media.agent.analytics', array_merge(
                    request()->except('refresh'),
                    ['refresh' => 1]
                )) }}"
                class="inline-flex h-11 w-full shrink-0 items-center justify-center gap-2 rounded-xl border border-heading-foreground/10 bg-background px-4 text-sm font-medium text-heading-foreground shadow-sm transition hover:border-primary/30 hover:bg-primary/5 hover:text-primary sm:flex-1 xl:w-auto"
            >
                <x-tabler-refresh class="size-4" />
                @lang('Refresh data')
            </a>
        </div>
    </form>
</x-card>
