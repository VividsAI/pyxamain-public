<div class="mb-6 grid grid-cols-1 gap-6 md:grid-cols-2">
	<x-card class:body="px-6">
		<x-slot:head class="flex items-center justify-between border-0 px-6 pb-0 pt-6">
			<h4 class="m-0 text-sm font-medium">@lang('Published Posts')</h4>
		</x-slot:head>
		<p class="flex items-center text-[24px] font-medium text-heading-foreground">
			<x-number-counter value="{{ number_format($stats['published_posts'] ?? 0) }}" />
		</p>
	</x-card>

	<x-card class:body="px-6">
		<x-slot:head class="flex items-center justify-between border-0 px-6 pb-0 pt-6">
			<h4 class="m-0 text-sm font-medium">@lang('Total Posts')</h4>
		</x-slot:head>
		<p class="flex items-center text-[24px] font-medium text-heading-foreground">
			<x-number-counter value="{{ number_format($stats['total_posts'] ?? 0) }}" :options="['delay' => 100]" />
		</p>
	</x-card>
</div>
