@php
    $labels = $chart['labels'] ?? [];
    $values = $chart['values'] ?? [];
    $total = (int) ($chart['total'] ?? 0);
@endphp

<x-card class:body="px-6 pb-6">
    <x-slot:head class="flex items-center justify-between border-0 px-6 pt-6">
        <h4 class="m-0 text-sm font-medium">@lang('Impressions')</h4>
    </x-slot:head>

    <p class="mb-4 text-2xs font-medium text-heading-foreground">
        <span class="text-[24px] leading-none">{{ number_format($total) }}</span>
        @lang('Total')
    </p>

    <div class="min-h-56" id="sma-post-impressions-chart"></div>
</x-card>

@push('script')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.querySelector('#sma-post-impressions-chart');
    if (!el || typeof ApexCharts === 'undefined') return;

    new ApexCharts(el, {
        series: [{ name: @json(__('Impressions')), data: @json($values) }],
        colors: ['hsl(var(--primary))'],
        chart: { type: 'bar', height: 260, toolbar: { show: false } },
        plotOptions: { bar: { borderRadius: 5, columnWidth: '70%' } },
        dataLabels: { enabled: false },
        xaxis: {
            categories: @json($labels),
            labels: { style: { colors: 'hsl(var(--foreground) / 40%)', fontSize: '11px' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: { labels: { style: { colors: 'hsl(var(--foreground) / 40%)' } } },
        grid: { borderColor: 'hsl(var(--border))' },
        legend: { show: false },
    }).render();
});
</script>
@endpush
