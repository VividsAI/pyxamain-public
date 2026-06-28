@php
	use App\Extensions\AiVideoPro\System\Support\VideoGenerationUserMessages;

	$dataIndex = isset($loop) ? $loop->index : random_int(10000, 90000);
	$entryId = is_array($entry) ? ($entry['id'] ?? null) : ($entry->id ?? null);
	$entryModel = is_array($entry) ? ($entry['model'] ?? null) : ($entry->model ?? null);
	$entryStatus = strtolower((string) (is_array($entry) ? ($entry['status'] ?? '') : ($entry->status ?? '')));
	$entryVideoUrl = is_array($entry) ? ($entry['video_url'] ?? '') : ($entry->video_url ?? '');
	$entryPrompt = is_array($entry) ? ($entry['prompt'] ?? '') : ($entry->prompt ?? '');
	$entryCreatedAt = is_array($entry) ? ($entry['created_at'] ?? now()) : ($entry->created_at ?? now());
	$failMsgRaw = (string) (is_array($entry) ? ($entry['fail_msg'] ?? '') : ($entry->fail_msg ?? ''));
	$creditsRestoredAt = is_array($entry) ? ($entry['video_credits_restored_at'] ?? null) : ($entry->video_credits_restored_at ?? null);
	$failUrl = null;

	if ($failMsgRaw !== '' && preg_match('~https?://\S+~i', $failMsgRaw, $m)) {
		$failUrl = $m[0];
	}

	$failMsgText = $failUrl ? trim(str_replace($failUrl, '', $failMsgRaw)) : $failMsgRaw;
	$failMsgMapped = VideoGenerationUserMessages::map($failMsgText !== '' ? $failMsgText : $failMsgRaw);
	$showCreditsBadge = ! empty($creditsRestoredAt) || VideoGenerationUserMessages::messageMentionsCreditsRefunded($failMsgMapped);
	$failMsgBody = $failMsgMapped;

	if (VideoGenerationUserMessages::messageMentionsCreditsRefunded($failMsgMapped)) {
		$failMsgBody = trim((string) preg_replace('/\s*No credits deducted\.?\s*$/i', '', $failMsgMapped));
	}

	if ($failMsgBody === '') {
		$failMsgBody = $failMsgRaw !== ''
			? trim($failMsgText !== '' ? $failMsgText : $failMsgRaw)
			: __('Generation failed. Please try again.');
	}
@endphp

<x-card
	class="image-result group flex text-center shadow-[0_2px_2px_hsla(0,0%,0%,0.07)]"
	class:body="flex flex-col grow p-9"
	id="video-{{ $entryId }}"
	data-index="{{ $dataIndex }}"
	data-video-src="{{ $entryVideoUrl }}"
	data-status="{{ $entryStatus }}"
	x-ref="image-result-{{ $dataIndex }}"
>
	@if ($entryStatus === 'complete')
		<video
			id="video_url"
			width="320"
			height="240"
			controls
		>
			<source
				src="{{ $entryVideoUrl }}"
				type="video/mp4"
			>
		</video>
		<h4 class="group relative mb-1.5 text-sm">
			<span>{{ Str::limit($entryPrompt, 25, '...') }}</span>
		</h4>
		@if (!empty($entryModel))
			<p class="mb-2.5 text-[11px] font-medium text-heading-foreground/70">
				@lang('Model'): <span class="font-semibold break-words">{{ $entryModel }}</span>
			</p>
		@endif
		<p class="text-2xs font-medium opacity-60">
			@lang('Created') {{ \Carbon\Carbon::parse($entryCreatedAt)->diffForHumans() }}
		</p>

		<div class="lqd-image-result-actions mt-auto flex w-full items-center justify-center gap-3">
			<x-button
				class="lqd-image-result-view gallery size-9 rounded-full bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
				variant="ghost-shadow"
				size="none"
				href="#"
				@click.prevent="setVideoSrc('{{ $entryVideoUrl }}'); setActiveIndex({ index: {{ $dataIndex }} })"
			>
				<x-tabler-player-play class="size-4"/>
			</x-button>

			<x-button
				class="lqd-image-result-download download size-9 rounded-full bg-background text-foreground hover:bg-background hover:bg-emerald-400 hover:text-white"
				variant="ghost-shadow"
				size="none"
				:href="route('dashboard.user.ai-video-pro.download', $entryId)"
				:disabled="!$entryVideoUrl"
			>
				<x-tabler-circle-chevron-down class="size-5"/>
			</x-button>

			<x-button
				class="lqd-image-result-delete delete size-9 rounded-full bg-background text-foreground hover:bg-background hover:bg-red-500 hover:text-white"
				variant="ghost-shadow"
				size="none"
				onclick="return confirm('{{ __('Are you sure? This action is permanent and will delete the Synthesia related document for the user.') }}')"
				:href="LaravelLocalization::localizeUrl(route('dashboard.user.ai-video-pro.delete', $entryId))"
			>
				<x-tabler-x class="size-4"/>
			</x-button>
		</div>
	@elseif (in_array($entryStatus, ['failed', 'error'], true))
		<div class="flex w-full flex-col text-center">
			{{-- Thumbnail-sized error panel — matches completed video card proportions --}}
			<div class="relative mx-auto mb-3 flex aspect-video w-full max-w-[320px] flex-col rounded-xl border border-red-500/20 bg-gradient-to-b from-red-500/[0.06] to-red-500/[0.02] px-4 py-4">
				<div class="shrink-0">
					<div class="mx-auto mb-2 flex size-10 items-center justify-center rounded-full bg-red-500/15 ring-4 ring-red-500/10">
						<x-tabler-alert-circle class="size-5 text-red-500" stroke-width="2" />
					</div>
					<span class="text-sm font-semibold tracking-tight text-red-600 dark:text-red-400">
						@lang('Failed')
					</span>
				</div>

				<div class="flex min-h-0 flex-1 items-center justify-center py-2">
					<p
						class="line-clamp-4 w-full text-center text-xs leading-relaxed text-heading-foreground/85"
						title="{{ $failMsgBody }}"
					>
						{{ $failMsgBody }}
					</p>
				</div>

				@if ($showCreditsBadge)
					<div class="shrink-0 pt-1">
						<span class="inline-flex items-center gap-1 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-2.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-400">
							<x-tabler-circle-check class="size-3 shrink-0" stroke-width="2.5" />
							{{ VideoGenerationUserMessages::creditsRefundedLabel() }}
						</span>
					</div>
				@endif
			</div>

			@if (!empty($entryPrompt))
				<h4 class="mb-1 w-full truncate px-1 text-sm text-heading-foreground/80" title="{{ $entryPrompt }}">
					{{ Str::limit($entryPrompt, 28, '...') }}
				</h4>
			@endif

			@if (!empty($entryModel))
				<p class="mb-1 text-[11px] font-medium text-heading-foreground/50" title="{{ $entryModel }}">
					@lang('Model'): <span class="font-semibold text-heading-foreground/65">{{ Str::limit($entryModel, 36) }}</span>
				</p>
			@endif

			@if (!empty($failUrl))
				<div class="mb-2 w-full rounded-lg border border-foreground/10 bg-foreground/[0.03] px-3 py-2 text-left">
					<p class="mb-1 text-[10px] font-semibold uppercase tracking-wide text-heading-foreground/50">@lang('Link')</p>
					<a
						class="block break-all text-[11px] font-medium text-primary underline underline-offset-2 hover:opacity-90"
						href="{{ $failUrl }}"
						target="_blank"
						rel="noopener noreferrer"
					>{{ $failUrl }}</a>
				</div>
			@endif

			<div class="lqd-image-result-actions mt-auto flex w-full items-center justify-center gap-3 pt-2">
				<x-button
					class="lqd-image-result-delete delete size-9 rounded-full bg-background text-foreground hover:bg-background hover:bg-red-500 hover:text-white"
					variant="ghost-shadow"
					size="none"
					title="{{ __('Remove') }}"
					onclick="return confirm('{{ __('Are you sure? This action is permanent and will delete the video entry.') }}')"
					:href="LaravelLocalization::localizeUrl(route('dashboard.user.ai-video-pro.delete', $entryId))"
				>
					<x-tabler-trash class="size-4" />
				</x-button>
			</div>
		</div>
	@else
		<div class="px-5 py-9">
			<svg
				class="mx-auto mb-3 size-7 animate-spin"
				width="28"
				height="28"
				viewBox="0 0 28 28"
				fill="none"
				xmlns="http://www.w3.org/2000/svg"
			>
				<path
					d="M14.0013 27.3333C6.65464 27.3333 0.667969 21.3467 0.667969 14C0.667969 11.5067 1.3613 9.08 2.66797 6.97333C3.05464 6.34667 3.8813 6.16 4.50797 6.54667C5.13464 6.93333 5.3213 7.75999 4.93464 8.38665C3.89464 10.0667 3.33464 12.0133 3.33464 14C3.33464 19.88 8.1213 24.6667 14.0013 24.6667C19.8813 24.6667 24.668 19.88 24.668 14C24.668 8.12 19.8813 3.33333 14.0013 3.33333C13.268 3.33333 12.668 2.73333 12.668 2C12.668 1.26667 13.268 0.666666 14.0013 0.666666C21.348 0.666666 27.3346 6.65333 27.3346 14C27.3346 21.3467 21.348 27.3333 14.0013 27.3333Z"
					fill="url(#loader-spinner-gradient)"
				/>
			</svg>
			<span class="inline-block bg-gradient-to-r from-gradient-from to-gradient-to bg-clip-text text-sm font-semibold text-transparent">
                @lang('In Progress')
            </span>
		</div>
	@endif
</x-card>
