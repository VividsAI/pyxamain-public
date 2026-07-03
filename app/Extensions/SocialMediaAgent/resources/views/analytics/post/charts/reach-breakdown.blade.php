@php
    $labels = $chart['labels'] ?? [];
    $values = $chart['values'] ?? [];
@endphp

<x-card class:body="px-6 pb-6">
    <x-slot:head class="border-0 px-6 pt-6">
        <h4 class="m-0 text-sm font-medium">@lang('Reach & Clicks')</h4>
    </x-slot:head>

    <div class="min-h-56" id="sma-post-reach-chart"></div>
</x-card>

@push('script')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('#sma-post-reach-chart');
    if (!el || typeof ApexCharts === 'undefined') return;

    new ApexCharts(el, {
        series: [{ name: @json(__('Metrics')), data: @json($values) }],
        colors: ['#6366f1', '#8b5cf6', '#a855f7', '#d946ef'],
        chart: { type: 'bar', height: 260, toolbar: { show: false } },
        plotOptions: { bar: { distributed: true, borderRadius: 5, columnWidth: '65%' } },
        dataLabels: { enabled: false },
        xaxis: {
            categories: @json($labels),
            labels: { style: { colors: 'hsl(var(--foreground) / 40%)', fontSize: '11px' } },
        },
        yaxis: { labels: { style: { colors: 'hsl(var(--foreground) / 40%)' } } },
        grid: { borderColor: 'hsl(var(--border))' },
        legend: { show: false },
    }).render();
});
</script>
@endpush
