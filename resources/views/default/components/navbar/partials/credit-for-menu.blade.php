<x-navbar.item>
    <x-navbar.divider />
</x-navbar.item>

<x-navbar.item class="group-[&.navbar-shrinked]/body:hidden">
    <x-navbar.label>
        {{ __('Credits') }}
    </x-navbar.label>
</x-navbar.item>

<x-navbar.item class="px-2 py-2 group-[&.navbar-shrinked]/body:hidden">
    <x-credit-list
        modal-trigger-pos="block"
        expanded-modal-trigger
    />
</x-navbar.item>
