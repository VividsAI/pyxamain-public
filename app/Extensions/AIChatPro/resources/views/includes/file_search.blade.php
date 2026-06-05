<button
    class="lqd-chat-file-search-btn group"
    id="file_search_button"
    :class="{ 'active': hasToolSelected('file_search') }"
    type="button"
    title="{{ __('File Search') }}"
    @click.prevent="toggleToolSelection('file_search'); toastr[hasToolSelected('file_search') ? 'success' : 'info'](hasToolSelected('file_search') ? 'File search enabled' : 'File search disabled')"
>
    <x-tabler-file-search class="size-4.5 shrink-0 opacity-75" />
    <span class="truncate">{{ __('File Search') }}</span>
    <x-tabler-check class="invisible ms-auto size-4.5 shrink-0 group-[&.active]:visible" />
</button>
@push('script')
<script>
document.addEventListener('alpine:init', () => {
    window.fileSearchEnabled = false;
});
</script>
@endpush