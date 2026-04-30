<button
    class="lqd-chat-generate-image-btn group"
    id="generate_image_button"
    x-data="imageToggle({ enabled: false })"
    :class="{ 'active': enabled }"
    type="button"
    title="{{ __('Generate Image') }}"
    @click.prevent="toggle"
>
    <x-tabler-photo-up class="size-4.5 shrink-0 opacity-75" />
    <span class="truncate">{{ __('Generate Image') }}</span>
    <x-tabler-check class="invisible ms-auto size-4.5 shrink-0 group-[&.active]:visible" />
</button>

	
@push('script')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('imageToggle', (options = { enabled: false }) => ({
        enabled: options.enabled,

        toggle() {
            this.enabled = !this.enabled;
            // GLOBAL FLAG (accessible anywhere)
            window.imageModeEnabled = this.enabled;
            // TOASTERS
            if (this.enabled) {
                toastr.success('Image generation enabled');
            } else {
                toastr.info('Image generation disabled');
            }
        }

    }));
});
</script>
@endpush