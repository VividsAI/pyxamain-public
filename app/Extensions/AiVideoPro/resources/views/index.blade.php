@extends('panel.layout.app')
@section('title', __('AI Video Pro'))
@section('titlebar_subtitle', '')
@section('titlebar_actions', __(''))

@section('content')
	<div class="py-10">
		<div class="space-y-6">
			<div
				class="rounded-xl border border-yellow-200 bg-gradient-to-r from-yellow-50 to-amber-50 p-4 shadow-sm dark:border-yellow-800/30 dark:from-yellow-900/20 dark:to-amber-900/20"
				x-data="{ dismissed: false }"
				x-show="!dismissed"
				x-transition
			>
				<div class="flex items-start gap-4">
					<div class="flex shrink-0 items-center justify-center">
						<div class="inline-flex size-10 items-center justify-center rounded-full bg-yellow-100 dark:bg-yellow-900/40">
							<x-tabler-alert-circle-filled class="size-5 text-yellow-600 dark:text-yellow-400" />
						</div>
					</div>
					<div class="grow">
						<h4 class="mb-1.5 text-sm font-semibold text-yellow-900 dark:text-yellow-200">
							{{ __('Video Retention Policy') }}
						</h4>
						<p class="mb-0 text-sm leading-relaxed text-yellow-800 dark:text-yellow-300">
							{{ __('Your generated videos are available for 10 days. To avoid losing access, please download your videos within this time frame. Videos not downloaded will be automatically deleted.') }}
						</p>
					</div>
					<button
						class="shrink-0 text-yellow-600 transition-colors hover:text-yellow-800 dark:text-yellow-400 dark:hover:text-yellow-200"
						@click="dismissed = true"
						type="button"
						aria-label="{{ __('Dismiss') }}"
					>
						<x-tabler-x class="size-5" />
					</button>
				</div>
			</div>

			@include('ai-video-pro::sections.input-section')
		</div>

		<div class="mt-10 border-t border-foreground/10 pt-8">
			@include('ai-video-pro::sections.videos-section')
		</div>
	</div>
@endsection

@push('script')
	@include('ai-video-pro::scripts.check-video-status')
	@include('ai-video-pro::scripts.image-handler')

	<script>
		function changePerPage(value) {
			const url = new URL(window.location.href);
			url.searchParams.set('per_page', value);
			url.searchParams.delete('page');
			window.location.href = url.toString();
		}
	</script>
@endpush
