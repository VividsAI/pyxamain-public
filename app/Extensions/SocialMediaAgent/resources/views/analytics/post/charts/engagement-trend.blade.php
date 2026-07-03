@php
    $labels = $chart['labels'] ?? [];
    $values = $chart['values'] ?? [];
    $current = (float) ($chart['current'] ?? 0);
@endphp

<x-card class:body="px-6 pb-6">
    <x-slot:head class="flex items-center justify-between border-0 px-6 pt-6">
        <h4 class="m-0 text-sm font-medium">@lang('Engagement Rate')</h4>
    </x-slot:head>

    <p class="mb-4 text-2xs font-medium text-heading-foreground">
        <span class="text-[24px] leading-none">{{ number_format($current, 2) }}%</span>
        @lang('Current')
    </p>

    <div class="min-h-56" id="sma-post-engagement-chart"></div>
</x-card>

@push('script')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('#sma-post-engagement-chart');
    if (!el || typeof ApexCharts === 'undefined') return;

    new ApexCharts(el, {
        series: [{ name: @json(__('Engagement Rate')), data: @json($values) }],
        colors: ['hsl(var(--primary))'],
        chart: { type: 'line', height: 260, toolbar: { show: false } },
        stroke: { curve: 'smooth', width: 3 },
        dataLabels: { enabled: false },
        xaxis: {
            categories: @json($labels),
            labels: { style: { colors: 'hsl(var(--foreground) / 40%)', fontSize: '11px' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: {
            labels: {
                formatter: (value) => `${value}%`,
                style: { colors: 'hsl(var(--foreground) / 40%)' },
            },
        },
        grid: { borderColor: 'hsl(var(--border))' },
        legend: { show: false },
    }).render();
});
</script>
@endpush
