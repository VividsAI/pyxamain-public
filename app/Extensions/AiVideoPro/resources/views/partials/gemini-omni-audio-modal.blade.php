{{-- Gemini Omni Audio modal — teleported to body to avoid layout/z-index issues --}}
<template x-teleport="body">
	<div
		x-show="geminiOmniAudioModalOpen"
		x-cloak
		x-transition:enter="transition ease-out duration-200"
		x-transition:enter-start="opacity-0"
		x-transition:enter-end="opacity-100"
		x-transition:leave="transition ease-in duration-150"
		x-transition:leave-start="opacity-100"
		x-transition:leave-end="opacity-0"
		class="lqd-modal-modal fixed start-0 top-0 z-[1000] flex h-screen w-screen items-center justify-center overflow-hidden overscroll-contain p-4 sm:p-6"
		role="dialog"
		aria-modal="true"
		aria-labelledby="gemini-omni-audio-modal-title"
		@keyup.escape.window="closeGeminiOmniAudioModal()"
	>
		<div
			class="lqd-modal-backdrop fixed inset-0 bg-black/50 backdrop-blur-sm"
			@click="closeGeminiOmniAudioModal()"
		></div>

		<div
			class="lqd-modal-content relative z-[100] flex max-h-[min(90vh,720px)] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-foreground/10 bg-background shadow-2xl shadow-black/10"
			@click.stop
			x-trap.inert="geminiOmniAudioModalOpen"
			x-transition:enter="transition ease-out duration-200"
			x-transition:enter-start="opacity-0 scale-95"
			x-transition:enter-end="opacity-100 scale-100"
			x-transition:leave="transition ease-in duration-150"
			x-transition:leave-start="opacity-100 scale-100"
			x-transition:leave-end="opacity-0 scale-95"
		>
			{{-- Header --}}
			<div class="flex shrink-0 items-center justify-between gap-3 border-b border-foreground/10 px-5 py-4">
				<div class="flex items-center gap-2.5 min-w-0">
					<span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
						<x-tabler-microphone class="size-5" />
					</span>
					<div class="min-w-0">
						<h3 id="gemini-omni-audio-modal-title" class="truncate text-sm font-semibold text-heading-foreground">
							{{ __('Gemini Omni Audio') }}
						</h3>
						<p class="text-[11px] text-foreground/55">{{ __('Create voices and pick up to 3 for your video') }}</p>
					</div>
				</div>
				<button
					type="button"
					class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-foreground/50 transition hover:bg-foreground/5 hover:text-foreground"
					@click="closeGeminiOmniAudioModal()"
					aria-label="{{ __('Close') }}"
				>
					<x-tabler-x class="size-5" />
				</button>
			</div>

			{{-- Tabs --}}
			<div class="shrink-0 border-b border-foreground/10 px-5 py-3">
				<div class="inline-flex w-full rounded-lg bg-foreground/[4%] p-1">
					<button
						type="button"
						class="flex-1 rounded-md px-3 py-2 text-2xs font-medium transition"
						:class="geminiOmniAudioTab === 'library' ? 'bg-background text-heading-foreground shadow-sm' : 'text-foreground/60 hover:text-heading-foreground'"
						@click="geminiOmniAudioTab = 'library'; geminiOmniVoiceDropdownOpen = false; stopGeminiOmniVoicePreview(); loadGeminiOmniAudioLibrary()"
					>
						{{ __('My Audio') }}
					</button>
					<button
						type="button"
						class="flex-1 rounded-md px-3 py-2 text-2xs font-medium transition"
						:class="geminiOmniAudioTab === 'create' ? 'bg-background text-heading-foreground shadow-sm' : 'text-foreground/60 hover:text-heading-foreground'"
						@click="geminiOmniAudioTab = 'create'; geminiOmniVoiceDropdownOpen = false"
					>
						{{ __('Generate New') }}
					</button>
				</div>
			</div>

			{{-- Body --}}
			<div class="min-h-[280px] flex-1 overflow-y-auto overscroll-contain px-5 py-4">
				{{-- Library --}}
				<div x-show="geminiOmniAudioTab === 'library'">
					<div class="mb-3 flex items-center justify-between gap-2">
						<p class="text-2xs text-foreground/65">
							{{ __('Selected') }}
							<span class="font-semibold text-heading-foreground" x-text="geminiOmniAudioSelectedIds.length + '/3'"></span>
						</p>
						<span
							x-show="geminiOmniAudioSelectedIds.length >= 3"
							class="text-[10px] font-medium text-amber-600 dark:text-amber-400"
						>{{ __('Maximum reached') }}</span>
					</div>

					<div x-show="geminiOmniAudioLoading" class="flex flex-col items-center justify-center gap-2 py-12 text-foreground/60">
						<svg class="size-6 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
							<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
							<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
						</svg>
						<span class="text-2xs">{{ __('Loading your audio...') }}</span>
					</div>

					<p x-show="!geminiOmniAudioLoading && geminiOmniAudioError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-2xs text-red-700 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-300" x-text="geminiOmniAudioError"></p>

					<div
						x-show="!geminiOmniAudioLoading && !geminiOmniAudioError && geminiOmniAudioList.length === 0"
						class="flex flex-col items-center justify-center rounded-xl border border-dashed border-foreground/15 bg-foreground/[2%] px-4 py-10 text-center"
					>
						<span class="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-foreground/5 text-foreground/40">
							<x-tabler-music class="size-6" />
						</span>
						<p class="text-2xs font-medium text-heading-foreground">{{ __('No saved audio yet') }}</p>
						<p class="mt-1 max-w-xs text-[11px] text-foreground/55">{{ __('Switch to Generate New to create a voice profile you can reuse.') }}</p>
						<button
							type="button"
							class="mt-4 rounded-lg bg-primary px-4 py-2 text-2xs font-medium text-primary-foreground transition hover:opacity-90"
							@click="geminiOmniAudioTab = 'create'; geminiOmniVoiceDropdownOpen = false"
						>
							{{ __('Generate New Voice') }}
						</button>
					</div>

					<ul x-show="!geminiOmniAudioLoading && geminiOmniAudioList.length > 0" class="space-y-2">
						<template x-for="item in geminiOmniAudioList" :key="item.id">
							<li>
								<div
									class="flex w-full items-start gap-3 rounded-xl border p-3 transition"
									:class="geminiOmniAudioSelectedIds.includes(item.kie_audio_id)
										? 'border-primary bg-primary/[5%] ring-1 ring-primary/20'
										: 'border-foreground/10 hover:border-foreground/20 hover:bg-foreground/[2%]'"
								>
									<button
										type="button"
										class="flex min-w-0 flex-1 items-start gap-3 text-start"
										@click="toggleGeminiOmniAudioSelection(item.kie_audio_id)"
										:disabled="!geminiOmniAudioSelectedIds.includes(item.kie_audio_id) && geminiOmniAudioSelectedIds.length >= 3"
									>
										<span
											class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border transition"
											:class="geminiOmniAudioSelectedIds.includes(item.kie_audio_id) ? 'border-primary bg-primary text-primary-foreground' : 'border-foreground/20 bg-background'"
										>
											<template x-if="geminiOmniAudioSelectedIds.includes(item.kie_audio_id)">
												<x-tabler-check class="size-3.5" />
											</template>
										</span>
										<span class="min-w-0 flex-1">
											<span class="block truncate text-2xs font-medium text-heading-foreground" x-text="item.name"></span>
											<span class="mt-0.5 flex flex-wrap items-center gap-1.5">
												<span class="inline-flex rounded-md bg-foreground/5 px-1.5 py-0.5 text-[10px] capitalize text-foreground/70" x-text="item.preset_voice"></span>
											</span>
											<span class="mt-1 block truncate font-mono text-[10px] text-foreground/45" x-text="item.kie_audio_id"></span>
										</span>
									</button>
									<button
										type="button"
										class="shrink-0 self-start rounded-md p-1 text-foreground/40 transition hover:bg-red-500/10 hover:text-red-600 dark:hover:text-red-400"
										@click="deleteGeminiOmniAudio(item.id)"
										:title="'{{ __('Remove') }}'"
									>
										<x-tabler-trash class="size-4" />
									</button>
								</div>
							</li>
						</template>
					</ul>
				</div>

				{{-- Create --}}
				<div x-show="geminiOmniAudioTab === 'create'" class="min-w-0 space-y-4" x-cloak>
					<div class="relative w-full min-w-0" @click.outside="geminiOmniVoiceDropdownOpen = false">
						<label class="mb-1.5 block text-2xs font-medium text-label">
							{{ __('Preset Voice') }} <span class="text-red-500">*</span>
						</label>
						<p class="mb-2 text-[10px] text-foreground/55">{{ __('Open the list, play a preview, then select a voice.') }}</p>
						<div class="flex items-stretch gap-2">
							<button
								type="button"
								class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-foreground/10 bg-background text-foreground/70 transition hover:border-primary/30 hover:text-primary disabled:cursor-not-allowed disabled:opacity-40"
								x-bind:class="isGeminiOmniVoicePreviewPlaying(geminiOmniAudioForm.preset_voice) ? 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20' : ''"
								:disabled="!getGeminiOmniSelectedPresetVoice()"
								@click.stop="getGeminiOmniSelectedPresetVoice() && toggleGeminiOmniVoicePreview(getGeminiOmniSelectedPresetVoice())"
								:title="isGeminiOmniVoicePreviewPlaying(geminiOmniAudioForm.preset_voice) ? '{{ __('Stop preview') }}' : (getGeminiOmniSelectedPresetVoice() ? '{{ __('Play selected voice preview') }}' : '{{ __('Select a voice first') }}')"
							>
								<span class="inline-flex items-center justify-center" x-show="!isGeminiOmniVoicePreviewPlaying(geminiOmniAudioForm.preset_voice)" x-cloak>
									<x-tabler-player-play class="size-4" />
								</span>
								<span class="inline-flex items-center justify-center" x-show="isGeminiOmniVoicePreviewPlaying(geminiOmniAudioForm.preset_voice)" x-cloak>
									<x-tabler-player-pause-filled class="size-4" />
								</span>
							</button>
							<button
								type="button"
								class="lqd-input flex min-w-0 flex-1 items-center justify-between gap-3 rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-start text-2xs transition hover:border-foreground/20"
								@click="toggleGeminiOmniVoiceDropdown()"
								:aria-expanded="geminiOmniVoiceDropdownOpen"
							>
								<span class="min-w-0">
									<template x-if="getGeminiOmniSelectedPresetVoice()">
										<span>
											<span class="block truncate font-medium text-heading-foreground" x-text="getGeminiOmniSelectedPresetVoice().label"></span>
											<span class="mt-0.5 block truncate text-[10px] capitalize text-foreground/55" x-text="getGeminiOmniSelectedPresetVoice().traits"></span>
										</span>
									</template>
									<template x-if="!getGeminiOmniSelectedPresetVoice()">
										<span class="text-foreground/55">{{ __('Select a preset voice') }}</span>
									</template>
								</span>
								<span class="inline-flex shrink-0 transition" x-bind:class="geminiOmniVoiceDropdownOpen ? 'rotate-180' : ''">
									<x-tabler-chevron-down class="size-4 text-foreground/45" />
								</span>
							</button>
						</div>
						<div
							x-show="geminiOmniVoiceDropdownOpen"
							x-cloak
							x-transition:enter="transition ease-out duration-150"
							x-transition:enter-start="opacity-0 -translate-y-1"
							x-transition:enter-end="opacity-100 translate-y-0"
							class="mt-1 w-full overflow-hidden rounded-lg border border-input-border bg-background shadow-sm"
							style="max-height: min(14rem, 40vh);"
						>
							<div class="overflow-y-auto overscroll-contain" style="max-height: min(14rem, 40vh);">
								<template x-for="voice in geminiOmniAudioVoices" :key="voice.id">
									<div
										class="flex w-full items-center gap-2 border-b border-foreground/5 px-3 py-2.5 transition last:border-0"
										:class="geminiOmniAudioForm.preset_voice === voice.id ? 'bg-primary/[6%]' : 'hover:bg-foreground/[3%]'"
									>
										<button
											type="button"
											class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border border-foreground/10 bg-background text-foreground/70 transition hover:border-primary/30 hover:text-primary"
											x-bind:class="isGeminiOmniVoicePreviewPlaying(voice.id) ? 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20' : ''"
											@click.stop="toggleGeminiOmniVoicePreview(voice)"
											:title="isGeminiOmniVoicePreviewPlaying(voice.id) ? '{{ __('Stop preview') }}' : '{{ __('Play preview') }}'"
										>
											<span class="inline-flex items-center justify-center" x-show="!isGeminiOmniVoicePreviewPlaying(voice.id)" x-cloak>
												<x-tabler-player-play class="size-3.5" />
											</span>
											<span class="inline-flex items-center justify-center" x-show="isGeminiOmniVoicePreviewPlaying(voice.id)" x-cloak>
												<x-tabler-player-pause-filled class="size-3.5" />
											</span>
										</button>
										<button
											type="button"
											class="min-w-0 flex-1 text-start"
											@click="selectGeminiOmniPresetVoice(voice.id)"
										>
											<span class="block truncate text-2xs font-medium text-heading-foreground" x-text="voice.label"></span>
											<span class="mt-0.5 block truncate text-[10px] capitalize text-foreground/55" x-text="voice.traits"></span>
										</button>
										<span
											class="inline-flex size-5 shrink-0 items-center justify-center text-primary"
											x-show="geminiOmniAudioForm.preset_voice === voice.id"
										>
											<x-tabler-check class="size-4" />
										</span>
									</div>
								</template>
							</div>
						</div>
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">
							{{ __('Voice Name') }} <span class="text-red-500">*</span>
						</label>
						<input
							type="text"
							class="lqd-input block w-full rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs"
							x-model="geminiOmniAudioForm.name"
							maxlength="210"
							placeholder="{{ __('e.g. Narrator voice') }}"
						/>
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Voice Description') }}</label>
						<textarea
							class="lqd-input block w-full rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs"
							rows="3"
							x-model="geminiOmniAudioForm.voice_description"
							placeholder="{{ __('Timbre, style, speaking rate, emotion...') }}"
						></textarea>
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Example Dialogue') }}</label>
						<input
							type="text"
							class="lqd-input block w-full rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs"
							x-model="geminiOmniAudioForm.example_dialogue"
							maxlength="120"
							placeholder="{{ __('Hello, I am Adam') }}"
						/>
					</div>
					<p
						x-show="geminiOmniAudioGenerateError"
						class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-2xs text-red-700 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-300"
						x-text="geminiOmniAudioGenerateError"
					></p>
					<button
						type="button"
						class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-2xs font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
						:disabled="geminiOmniAudioGenerating || !geminiOmniAudioForm.preset_voice || !(geminiOmniAudioForm.name || '').trim()"
						@click="generateGeminiOmniAudio()"
					>
						<x-tabler-sparkles class="size-4" x-show="!geminiOmniAudioGenerating" />
						<span x-show="!geminiOmniAudioGenerating">{{ __('Generate & Save') }}</span>
						<span x-show="geminiOmniAudioGenerating">{{ __('Generating...') }}</span>
					</button>
				</div>
			</div>

			{{-- Footer --}}
			<div class="flex shrink-0 items-center justify-between gap-3 border-t border-foreground/10 bg-foreground/[2%] px-5 py-4">
				<p class="text-[11px] text-foreground/55" x-show="geminiOmniAudioTab === 'library'">
					<span x-text="geminiOmniAudioSelectedIds.length"></span> {{ __('of') }} 3 {{ __('selected') }}
				</p>
				<span x-show="geminiOmniAudioTab === 'create'"></span>
				<div class="flex items-center gap-2 ms-auto">
					<button
						type="button"
						class="rounded-lg px-4 py-2 text-2xs font-medium text-foreground/70 transition hover:bg-foreground/5"
						@click="closeGeminiOmniAudioModal()"
					>
						{{ __('Cancel') }}
					</button>
					<button
						type="button"
						class="rounded-lg bg-primary px-4 py-2 text-2xs font-medium text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
						:disabled="geminiOmniAudioSelectedIds.length === 0"
						@click="applyGeminiOmniAudioSelection()"
					>
						{{ __('Use Selected') }}
					</button>
				</div>
			</div>
		</div>
	</div>
</template>
