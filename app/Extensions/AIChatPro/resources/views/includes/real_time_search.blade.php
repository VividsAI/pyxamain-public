<div class="pointer-events-auto">
    <x-button
        class="lqd-chat-temp-btn flex shrink-0 items-center justify-center border-heading-foreground/5 text-heading-foreground
               max-md:bg-transparent
               md:min-w-28 md:border 
               lg:min-w-32 [&.active]:border-primary [&.active]:bg-primary [&.active]:text-primary-foreground"
        style="height: 40px;"
        id="real_search_button"
        variant="none"
        x-data="realSearchToggle({ enabled: false })"
        ::class="{ 'active': enabled }"
        title="Real time search"
        @click.prevent="toggle"
        size="none"
        tag="button"
    >
        <span class="text-2xs font-medium">
            {{ __('Real time search') }}
        </span>
    </x-button>
</div>
@push('script')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('realSearchToggle', (options = { enabled: false }) => ({
        enabled: options.enabled,

        toggle() {
            this.enabled = !this.enabled;

            // GLOBAL FLAG (used later when submitting prompt)
            window.realSearchEnabled = this.enabled;
            if (this.enabled) {
                toastr.success('Real time search enabled');
            } else {
                toastr.info('Real time search disabled');
            }
        }
    }));
});
</script>
@endpush