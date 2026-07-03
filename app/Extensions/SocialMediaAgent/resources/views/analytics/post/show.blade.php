@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Post Analytics'))
@section('titlebar_pretitle', '')
@section('titlebar_subtitle', '')
@section('titlebar_actions')
    @include('social-media-agent::components.titlebar-actions')
@endsection

@php
    use Illuminate\Support\Str;
@endphp

@push('script')
    <script src="/themes/default/assets/libs/apexcharts/dist/apexcharts.min.js"></script>
@endpush

@section('content')
    <div class="py-10">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a
                    href="{{ route('dashboard.user.social-media.agent.analytics') }}"
                    class="mb-2 inline-flex items-center gap-1 text-sm text-heading-foreground/60 transition hover:text-primary"
                >
                    <x-tabler-arrow-left class="size-4" />
                    @lang('Back to analytics')
                </a>
                <h1 class="m-0 text-xl font-semibold text-heading-foreground">@lang('Post Analytics')</h1>
                <p class="mb-0 mt-1 max-w-2xl text-sm text-heading-foreground/60">
                    {{ Str::limit(trim(strip_tags((string) ($postSummary['content'] ?? ''))), 140) }}
                </p>
            </div>

            <a
                href="{{ route('dashboard.user.social-media.agent.posts.analytics', $postSummary['id']) }}"
                class="inline-flex items-center gap-2 rounded-full border px-4 py-2 text-xs font-semibold transition hover:bg-primary hover:text-primary-foreground"
            >
                <x-tabler-refresh class="size-4" />
                @lang('Refresh')
            </a>
        </div>

        @if (! empty($error))
            <div class="mb-6 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-600/30 dark:bg-red-600/10 dark:text-red-200">
                {{ $error }}
            </div>
        @endif

        @if (! empty($syncNotice))
            <div class="mb-6 rounded-xl border border-blue-300 bg-blue-50 px-4 py-3 text-sm text-blue-900 dark:border-blue-600/30 dark:bg-blue-600/10 dark:text-blue-200">
                {{ $syncNotice }}
            </div>
        @endif

        @include('social-media-agent::analytics.post.stats-boxes', ['summary' => $charts['summary'] ?? []])

        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            @include('social-media-agent::analytics.post.charts.impressions-trend', ['chart' => $charts['impressions_trend'] ?? []])
            @include('social-media-agent::analytics.post.charts.engagement-trend', ['chart' => $charts['engagement_trend'] ?? []])
            @include('social-media-agent::analytics.post.charts.engagement-breakdown', ['chart' => $charts['engagement_breakdown'] ?? []])
            @include('social-media-agent::analytics.post.charts.reach-breakdown', ['chart' => $charts['reach_breakdown'] ?? []])
        </div>

        @if (! empty($fetchedAt))
            <p class="mt-6 text-xs text-heading-foreground/50">
                @lang('Fetched at'): {{ $fetchedAt }}
            </p>
        @endif
    </div>
@endsection
