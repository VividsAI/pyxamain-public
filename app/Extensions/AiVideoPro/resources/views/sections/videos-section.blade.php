<div class="lqd-ai-videos-wrap" id="lqd-ai-videos-wrap">
	<h3 class="my-8 mb-4 flex items-center gap-2 text-lg font-semibold text-heading-foreground">
		<x-tabler-video class="size-5 text-primary" />
		@lang('My Videos')
	</h3>

	<svg width="0" height="0" class="absolute -left-[9999px]">
		<defs>
			<linearGradient
				id="loader-spinner-gradient"
				x1="0.667969"
				y1="6.10667"
				x2="23.0413"
				y2="25.84"
				gradientUnits="userSpaceOnUse"
			>
				<stop stop-color="#82E2F4" />
				<stop offset="0.502" stop-color="#8A8AED" />
				<stop offset="1" stop-color="#6977DE" />
			</linearGradient>
		</defs>
	</svg>

	@if (filled($list) && $list->count() > 0)
		<div id="videos-container">
			@include('ai-video-pro::partials.videos-list', ['list' => $list])
		</div>
	@else
		<div class="flex flex-col items-center justify-center py-16 text-center">
			<x-tabler-video class="mb-4 size-14 text-foreground/30" />
			<h2 class="mb-2 text-lg font-medium text-heading-foreground">@lang('No videos found.')</h2>
			<p class="m-0 text-sm text-foreground/60">@lang('Your generated videos will appear here.')</p>
		</div>
	@endif

	@if (filled($list) && ($list->hasPages() || $list->total() > 0))
		<div class="mt-8 border-t border-foreground/10 pt-6">
			<div class="flex flex-wrap items-center justify-between gap-4">
				@if ($list->hasPages())
					{{ $list->links('vendor.pagination.bootstrap-5-with-perpage', ['showPerPage' => true, 'itemType' => 'videos']) }}
				@else
					<p class="m-0 text-sm text-foreground/70">
						{{ __('Total') }}: <span class="font-medium">{{ $list->total() }}</span> {{ __('videos') }}
					</p>
					<div class="flex items-center gap-2">
						<label for="per_page_select" class="whitespace-nowrap text-sm text-foreground/70">
							{{ __('Per page') }}:
						</label>
						<select
							id="per_page_select"
							name="per_page"
							class="h-8 min-w-[70px] rounded-md border border-foreground/20 bg-background px-2.5 py-1 text-sm text-foreground transition-colors hover:border-foreground/30 focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
							onchange="changePerPage(this.value)"
							style="width:60px"
						>
							<option value="10" {{ $list->perPage() == 10 ? 'selected' : '' }}>10</option>
							<option value="20" {{ $list->perPage() == 20 ? 'selected' : '' }}>20</option>
							<option value="30" {{ $list->perPage() == 30 ? 'selected' : '' }}>30</option>
						</select>
					</div>
				@endif
			</div>
		</div>
	@endif
</div>
