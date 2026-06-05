<button
    class="lqd-chat-generate-image-btn group"
    id="generate_image_button"
    :class="{ 'active': hasToolSelected('generate_image') }"
    type="button"
    title="{{ __('Generate Image') }}"
    @click.prevent="toggleToolSelection('generate_image'); toastr[hasToolSelected('generate_image') ? 'success' : 'info'](hasToolSelected('generate_image') ? 'Image generation enabled' : 'Image generation disabled')"
>
    <x-tabler-photo-up class="size-4.5 shrink-0 opacity-75" />
    <span class="truncate">{{ __('Generate Image') }}</span>
    <x-tabler-check class="invisible ms-auto size-4.5 shrink-0 group-[&.active]:visible" />
</button>

	
@push('script')
<script>
document.addEventListener('alpine:init', () => {
    window.imageModeEnabled = false;
});
</script>
@endpush