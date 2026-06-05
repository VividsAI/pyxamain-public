<div class="lqd-adv-img-editor-form-wrap pb-6 pt-16">
    <h1 class="mb-11 text-center">
        @lang('Create exceptional <span class="opacity-50">on-brand assets</span>')
    </h1>

    <div class="flex justify-center">
        <x-button
            class="group relative inline-flex items-center gap-3 rounded-full bg-gradient-to-r from-gradient-from via-gradient-via to-gradient-to px-8 py-4 text-base font-semibold text-white shadow-lg shadow-primary/25 transition-all duration-300 hover:scale-105 hover:shadow-xl hover:shadow-primary/40"
            @click.prevent="switchView('editor')"
        >
            <span class="relative z-10 flex items-center gap-3">
                <svg
                    class="size-5"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    viewBox="0 0 24 24"
                    xmlns="http://www.w3.org/2000/svg"
                    aria-hidden="true"
                >
                    <path
                        d="M12 4v16m8-8H4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
                <span x-text="!nodes.length ? '{{ __('Start Blank Canvas') }}' : '{{ __('Continue Editing') }}'">
                    {{ __('Start Blank Canvas') }}
                </span>
            </span>
        </x-button>
    </div>
</div>
