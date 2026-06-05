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
        <div class="flex items-center gap-2 max-xl:gap-2 xl:gap-3">
           
            @if ($showUpgradeButton)
                <x-button
                    target="_blank"
                    class="inline-flex items-center rounded-md border border-emerald-500 bg-emerald-500 px-5 py-2 text-white transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-600 hover:shadow-sm dark:border-emerald-400 dark:bg-emerald-500 dark:hover:bg-emerald-400 max-lg:hidden"
                    href="https://pyxa.ai/standalone-words-images-chatbot"
                    variant="none"
                >
                    {{ __('Upgrade To Unlimited Plan') }}
                </x-button>
            @endif
        </div>
    </x-slot:actions>
</x-header>
