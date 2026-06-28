{{-- Gemini Omni Character modal — teleported to body --}}
<template x-teleport="body">
	<div
		x-show="geminiOmniCharacterModalOpen"
		x-cloak
		x-transition:enter="transition ease-out duration-200"
		x-transition:enter-start="opacity-0"
		x-transition:enter-end="opacity-100"
		x-transition:leave="transition ease-in duration-150"
		x-transition:leave-start="opacity-100"
		x-transition:leave-end="opacity-0"
		class="lqd-modal-modal fixed start-0 top-0 z-[990] flex h-screen w-screen items-center justify-center overflow-hidden overscroll-contain p-4 sm:p-6"
		:class="{ 'invisible pointer-events-none': geminiOmniCharacterMediaPickerOpen }"
		role="dialog"
		aria-modal="true"
		aria-labelledby="gemini-omni-character-modal-title"
		@keyup.escape.window="closeGeminiOmniCharacterModal()"
	>
		<div class="lqd-modal-backdrop fixed inset-0 bg-black/50 backdrop-blur-sm" @click="closeGeminiOmniCharacterModal()"></div>

		<div
			class="lqd-modal-content relative z-[100] flex max-h-[min(90vh,760px)] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-foreground/10 bg-background shadow-2xl shadow-black/10"
			@click.stop
			x-trap.inert="geminiOmniCharacterModalOpen && !geminiOmniCharacterMediaPickerOpen"
		>
			<div class="flex shrink-0 items-center justify-between gap-3 border-b border-foreground/10 px-5 py-4">
				<div class="flex min-w-0 items-center gap-2.5">
					<span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
						<x-tabler-user-circle class="size-5" />
					</span>
					<div class="min-w-0">
						<h3 id="gemini-omni-character-modal-title" class="truncate text-sm font-semibold text-heading-foreground">
							{{ __('Gemini Omni Character') }}
						</h3>
						<p class="text-[11px] text-foreground/55">{{ __('Create characters and pick up to 3 for your video') }}</p>
					</div>
				</div>
				<button type="button" class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-foreground/50 transition hover:bg-foreground/5 hover:text-foreground" @click="closeGeminiOmniCharacterModal()" aria-label="{{ __('Close') }}">
					<x-tabler-x class="size-5" />
				</button>
			</div>

			<div class="shrink-0 border-b border-foreground/10 px-5 py-3">
				<div class="inline-flex w-full rounded-lg bg-foreground/[4%] p-1">
					<button type="button" class="flex-1 rounded-md px-3 py-2 text-2xs font-medium transition" :class="geminiOmniCharacterTab === 'library' ? 'bg-background text-heading-foreground shadow-sm' : 'text-foreground/60 hover:text-heading-foreground'" @click="geminiOmniCharacterTab = 'library'; loadGeminiOmniCharacterLibrary()">{{ __('My Characters') }}</button>
					<button type="button" class="flex-1 rounded-md px-3 py-2 text-2xs font-medium transition" :class="geminiOmniCharacterTab === 'create' ? 'bg-background text-heading-foreground shadow-sm' : 'text-foreground/60 hover:text-heading-foreground'" @click="openGeminiOmniCharacterCreateTab()">{{ __('Generate New') }}</button>
				</div>
			</div>

			<div class="min-h-[300px] flex-1 overflow-y-auto overscroll-contain px-5 py-4">
				<div x-show="geminiOmniCharacterTab === 'library'">
					<div class="mb-3 flex items-center justify-between gap-2">
						<p class="text-2xs text-foreground/65">
							{{ __('Selected') }}
							<span class="font-semibold text-heading-foreground" x-text="geminiOmniCharacterSelectedIds.length + '/' + geminiOmniCharacterSelectMax"></span>
						</p>
						<span x-show="geminiOmniCharacterSelectedIds.length >= geminiOmniCharacterSelectMax" class="text-[10px] font-medium text-amber-600 dark:text-amber-400">{{ __('Maximum reached') }}</span>
					</div>

					<div x-show="geminiOmniCharacterLoading" class="flex flex-col items-center justify-center gap-2 py-12 text-foreground/60">
						<svg class="size-6 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
						<span class="text-2xs">{{ __('Loading your characters...') }}</span>
					</div>

					<p x-show="!geminiOmniCharacterLoading && geminiOmniCharacterError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-2xs text-red-700 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-300" x-text="geminiOmniCharacterError"></p>

					<div x-show="!geminiOmniCharacterLoading && !geminiOmniCharacterError && geminiOmniCharacterList.length === 0" class="flex flex-col items-center justify-center rounded-xl border border-dashed border-foreground/15 bg-foreground/[2%] px-4 py-10 text-center">
						<span class="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-foreground/5 text-foreground/40">
							<x-tabler-users class="size-6" />
						</span>
						<p class="text-2xs font-medium text-heading-foreground">{{ __('No saved characters yet') }}</p>
						<p class="mt-1 max-w-xs text-[11px] text-foreground/55">{{ __('Switch to Generate New to create a reusable character.') }}</p>
						<button type="button" class="mt-4 rounded-lg bg-primary px-4 py-2 text-2xs font-medium text-primary-foreground transition hover:opacity-90" @click="openGeminiOmniCharacterCreateTab()">{{ __('Generate New Character') }}</button>
					</div>

					<ul x-show="!geminiOmniCharacterLoading && geminiOmniCharacterList.length > 0" class="space-y-2">
						<template x-for="item in geminiOmniCharacterList" :key="item.id">
							<li>
								<div
									class="flex w-full items-start gap-3 rounded-xl border p-3 transition"
									:class="geminiOmniCharacterSelectedIds.includes(item.kie_character_id) ? 'border-primary bg-primary/[5%] ring-1 ring-primary/20' : 'border-foreground/10 hover:border-foreground/20 hover:bg-foreground/[2%]'"
								>
									<button
										type="button"
										class="flex min-w-0 flex-1 items-start gap-3 text-start"
										@click="toggleGeminiOmniCharacterSelection(item.kie_character_id)"
										:disabled="!geminiOmniCharacterSelectedIds.includes(item.kie_character_id) && geminiOmniCharacterSelectedIds.length >= geminiOmniCharacterSelectMax"
									>
										<span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border transition" :class="geminiOmniCharacterSelectedIds.includes(item.kie_character_id) ? 'border-primary bg-primary text-primary-foreground' : 'border-foreground/20 bg-background'">
											<template x-if="geminiOmniCharacterSelectedIds.includes(item.kie_character_id)">
												<x-tabler-check class="size-3.5" />
											</template>
										</span>
										<span class="size-12 shrink-0 overflow-hidden rounded-lg bg-foreground/5">
											<img x-show="item.image_url" :src="item.image_url" alt="" class="size-full object-cover" />
											<span x-show="!item.image_url" class="flex size-full items-center justify-center text-foreground/30">
												<x-tabler-user class="size-5" />
											</span>
										</span>
										<span class="min-w-0 flex-1">
											<span class="block truncate text-2xs font-medium text-heading-foreground" x-text="item.character_name || '{{ __('Unnamed character') }}'"></span>
											<span class="mt-0.5 line-clamp-2 text-[10px] text-foreground/60" x-text="item.descriptions"></span>
											<span class="mt-1 block truncate font-mono text-[10px] text-foreground/45" x-text="item.kie_character_id"></span>
										</span>
									</button>
									<button type="button" class="shrink-0 self-start rounded-md p-1 text-foreground/40 transition hover:bg-red-500/10 hover:text-red-600 dark:hover:text-red-400" @click="deleteGeminiOmniCharacter(item.id)" :title="'{{ __('Remove') }}'">
										<x-tabler-trash class="size-4" />
									</button>
								</div>
							</li>
						</template>
					</ul>
				</div>

				<div x-show="geminiOmniCharacterTab === 'create'" class="space-y-4" x-cloak>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Character Name') }}</label>
						<input type="text" class="lqd-input block w-full rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs" x-model="geminiOmniCharacterForm.character_name" maxlength="210" placeholder="{{ __('e.g. Cyberpunk hero') }}" />
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Character Description') }} <span class="text-red-500">*</span></label>
						<textarea class="lqd-input block w-full rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs" rows="4" x-model="geminiOmniCharacterForm.descriptions" placeholder="{{ __('Appearance, identity, style, clothing, personality...') }}"></textarea>
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Reference Image') }} <span class="text-red-500">*</span></label>
						<label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-foreground/20 bg-foreground/[2%] px-4 py-5 transition hover:border-primary/40 hover:bg-primary/[3%]" data-gemini-omni-character-upload @click="geminiOmniCharacterMediaPickerOpen = true">
							<template x-if="!geminiOmniCharacterImagePreview">
								<div class="text-center">
									<x-tabler-photo-up class="mx-auto size-8 text-foreground/40" />
									<p class="mt-2 text-2xs text-heading-foreground">{{ __('Click to upload reference image') }}</p>
									<p class="mt-1 text-[10px] text-foreground/55">JPEG, PNG, WEBP · max 20MB</p>
								</div>
							</template>
							<img x-show="geminiOmniCharacterImagePreview" :src="geminiOmniCharacterImagePreview" alt="" class="max-h-40 rounded-lg object-contain" />
							<input type="file" class="hidden" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" @change="onGeminiOmniCharacterImageChange($event)" />
						</label>
					</div>
					<div>
						<label class="mb-1.5 block text-2xs font-medium text-label">{{ __('Voice (optional)') }}</label>
						<select class="lqd-input block w-full cursor-pointer rounded-lg border border-input-border bg-input-background px-3 py-2.5 text-2xs" x-model="geminiOmniCharacterForm.audio_id">
							<option value="">{{ __('No voice') }}</option>
							<template x-for="audio in geminiOmniAudioList" :key="audio.id">
								<option :value="audio.kie_audio_id" x-text="audio.name + ' (' + audio.preset_voice + ')'"></option>
							</template>
						</select>
						<p class="mt-1 text-[10px] text-foreground/55">{{ __('Optional audio from your Gemini Omni Audio library') }}</p>
					</div>
					<p x-show="geminiOmniCharacterGenerateError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-2xs text-red-700 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-300" x-text="geminiOmniCharacterGenerateError"></p>
					<button type="button" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-2xs font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50" :disabled="geminiOmniCharacterGenerating || !(geminiOmniCharacterForm.descriptions || '').trim() || !geminiOmniCharacterImageFile" @click="generateGeminiOmniCharacter()">
						<x-tabler-sparkles class="size-4" x-show="!geminiOmniCharacterGenerating" />
						<span x-show="!geminiOmniCharacterGenerating">{{ __('Generate & Save') }}</span>
						<span x-show="geminiOmniCharacterGenerating">{{ __('Generating...') }}</span>
					</button>
				</div>
			</div>

			<div class="flex shrink-0 items-center justify-between gap-3 border-t border-foreground/10 bg-foreground/[2%] px-5 py-4">
				<p class="text-[11px] text-foreground/55" x-show="geminiOmniCharacterTab === 'library'">
					<span x-text="geminiOmniCharacterSelectedIds.length"></span> {{ __('of') }} <span x-text="geminiOmniCharacterSelectMax"></span> {{ __('selected') }}
				</p>
				<span x-show="geminiOmniCharacterTab === 'create'"></span>
				<div class="ms-auto flex items-center gap-2">
					<button type="button" class="rounded-lg px-4 py-2 text-2xs font-medium text-foreground/70 transition hover:bg-foreground/5" @click="closeGeminiOmniCharacterModal()">{{ __('Cancel') }}</button>
					<button type="button" class="rounded-lg bg-primary px-4 py-2 text-2xs font-medium text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40" :disabled="geminiOmniCharacterSelectedIds.length === 0" @click="applyGeminiOmniCharacterSelection()">{{ __('Use Selected') }}</button>
				</div>
			</div>
		</div>
	</div>
</template>
