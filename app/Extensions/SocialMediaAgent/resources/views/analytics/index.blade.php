@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Reports and Analytics'))
@section('titlebar_pretitle', '')
@section('titlebar_subtitle', __('View post performance metrics from your connected accounts.'))
@section('titlebar_actions')
    @include('social-media-agent::components.titlebar-actions')
@endsection

@push('script')
    <script src="/themes/default/assets/libs/apexcharts/dist/apexcharts.min.js"></script>
@endpush

@section('content')
    @php
        $success = (bool) ($dashboard['success'] ?? false);
        $overview = $dashboard['overview'] ?? [];
        $charts = $dashboard['charts'] ?? [];
        $topPosts = $dashboard['top_posts'] ?? [];
        $platformBreakdown = $dashboard['platform_breakdown'] ?? [];
    @endphp

    <div class="px-3 py-5 sm:px-4">
        @include('social-media-agent::analytics.filters', [
            'filters' => $dashboard['filters'] ?? $filters,
        ])

        @if (! $success)
            <div class="mb-6 rounded-2xl border border-red-300/80 bg-red-50 px-5 py-4 text-sm text-red-900 dark:border-red-600/30 dark:bg-red-600/10 dark:text-red-200">
                {{ $dashboard['message'] ?? __('Failed to load analytics.') }}
                @if (! empty($dashboard['addon_required']))
                    <p class="mb-0 mt-2 text-xs opacity-80">@lang('Enable the Analytics add-on on your Late / Zernio account to use this dashboard.')</p>
                @endif
            </div>
        @else
            @if (! empty($dashboard['warnings']))
                <div class="mb-6 rounded-2xl border border-amber-300/80 bg-amber-50 px-5 py-4 text-sm text-amber-900 dark:border-amber-600/30 dark:bg-amber-600/10 dark:text-amber-200">
                    @foreach ($dashboard['warnings'] as $warning)
                        <p class="mb-0">{{ $warning }}</p>
                    @endforeach
                </div>
            @endif

            @include('social-media-agent::analytics.overview-stats', ['overview' => $overview, 'bestPost' => $dashboard['best_post'] ?? null])
            @include('social-media-agent::analytics.dashboard-charts', ['charts' => $charts])
            @include('social-media-agent::analytics.platform-breakdown-table', ['rows' => $platformBreakdown])
            @include('social-media-agent::analytics.top-posts-table', ['topPosts' => $topPosts])
        @endif
    </div>
@endsection
