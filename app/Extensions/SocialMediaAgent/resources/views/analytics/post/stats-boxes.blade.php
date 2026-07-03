@php
    $summary = $summary ?? [];
@endphp

<div class="grid grid-cols-2 gap-4 md:grid-cols-4">
    @foreach ([
        ['label' => __('Impressions'), 'value' => $summary['impressions'] ?? 0],
        ['label' => __('Views'), 'value' => $summary['views'] ?? 0],
        ['label' => __('Reach'), 'value' => $summary['reach'] ?? 0],
        ['label' => __('Engagement Rate'), 'value' => isset($summary['engagement_rate']) ? $summary['engagement_rate'] . '%' : '0%'],
    ] as $card)
        <x-card class:body="px-5 py-5">
            <p class="mb-2 text-xs font-medium uppercase tracking-wide text-heading-foreground/60">{{ $card['label'] }}</p>
            <p class="m-0 text-2xl font-semibold text-heading-foreground">{{ is_numeric($card['value']) ? number_format((float) $card['value']) : $card['value'] }}</p>
        </x-card>
    @endforeach
</div>
