<button
    class="lqd-chat-file-search-btn group"
    id="file_search_button"
    x-data="fileSearchToggle({ enabled: false })"
    :class="{ 'active': enabled }"
    type="button"
    title="{{ __('File Search') }}"
    @click.prevent="toggle"
>
    <x-tabler-file-search class="size-4.5 shrink-0 opacity-75" />
    <span class="truncate">{{ __('File Search') }}</span>
    <x-tabler-check class="invisible ms-auto size-4.5 shrink-0 group-[&.active]:visible" />
</button>
@push('script')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('fileSearchToggle', (options = { enabled: false }) => ({
        enabled: options.enabled,

        toggle() {
            this.enabled = !this.enabled;

            // GLOBAL FLAG (used later when submitting prompt)
            window.fileSearchEnabled = this.enabled;
            if (this.enabled) {
                toastr.success('File search enabled');
            } else {
                toastr.info('File search disabled');
            }
        }
    }));
});
</script>
@endpush