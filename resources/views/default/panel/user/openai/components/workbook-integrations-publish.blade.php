@if (!empty($integrations) && $checkIntegration && ($wordpressExist ?? true))
    <x-dropdown.dropdown
        class="doc-integrate-publish-dropdown {{ $class ?? '' }}"
        class:dropdown-dropdown="max-lg:end-auto max-lg:start-0"
        anchor="end"
        offsetY="20px"
    >
        <x-slot:trigger
            variant="{{ $triggerVariant ?? 'success' }}"
        >
            {{ $triggerLabel ?? __('Publish') }}
        </x-slot:trigger>
        <x-slot:dropdown
            class="min-w-48 text-xs"
        >
            <p class="border-b px-3 py-3 text-foreground/70">
                @lang('Integrations')
            </p>
            <div class="pb-2">
                @foreach ($integrations as $integration)
                    <x-button
                        class="w-full justify-start rounded-none px-3 py-2 text-start hover:bg-heading-foreground/5"
                        variant="link"
                        href="{{ route('dashboard.user.integration.share.workbook', [$integration->id, $workbook->id]) }}"
                    >
                        {{ $integration?->integration?->app }}
                    </x-button>
                @endforeach
            </div>
        </x-slot:dropdown>
    </x-dropdown.dropdown>
@endif
