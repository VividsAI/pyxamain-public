<x-table
    class="relative table-fixed"
    id="social-media-agent-posts-list"
    ::class="{ 'animate-pulse': currentTasks.has('fetchingPosts') }"
    x-ref="postsList"
>
    <x-slot:head>
        <th class="w-[28%] max-w-[240px]">@lang('Content')</th>
        <th class="min-w-28">@lang('Agent')</th>
        <th>@lang('Status')</th>
        <th class="min-w-36">@lang('Date')</th>
        <th>{{ __('Type') }}</th>
        <th>@lang('Platform')</th>
        <th class="text-end">@lang('Actions')</th>
    </x-slot:head>

    <x-slot:body>
        @include('social-media-agent::components.posts.list.post-items', ['posts' => $posts])
    </x-slot:body>
</x-table>
