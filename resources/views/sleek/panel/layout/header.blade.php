<x-header layout-wide="{{ isset($layout_wide) ? $layout_wide : '' }}">
    @php
        $currentUser = auth()->user();
        $toBool = static function ($value): bool {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        };

        $hasUnlimitedGpt4o = $toBool(data_get($currentUser?->entity_credits, 'openai.gpt-4o.isUnlimited', false));
        $hasUnlimitedFluxSchnell = $toBool($currentUser?->entity_credits['fal_ai']['flux/schnell']['isUnlimited'] ?? false);
        $showUpgradeButton = !($hasUnlimitedGpt4o || $hasUnlimitedFluxSchnell);
    @endphp
    <x-slot:title>
        @if (view()->hasSection('titlebar_title'))
            @yield('titlebar_title')
        @elseif (view()->hasSection('title'))
            @yield('title')
        @endif
    </x-slot:title>
    <x-slot:actions>
        @if ($showUpgradeButton)
            <div class="flex items-center max-lg:hidden">
                <x-button
                    target="_blank"
                    class="inline-flex items-center rounded-md border border-emerald-500 bg-emerald-500 px-5 py-2 text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-600 hover:shadow-sm dark:border-emerald-400 dark:bg-emerald-500 dark:hover:bg-emerald-400"
                    href="https://pyxa.ai/standalone-words-images-chatbot"
                    variant="none"
                >
                    {{ __('Upgrade To Unlimited Plan') }}
                </x-button>
            </div>
        @endif
    </x-slot:actions>
</x-header>
