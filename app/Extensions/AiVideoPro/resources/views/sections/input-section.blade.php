{{-- Form card: Select AI Model (dropdown + icons), dynamic inputs (file upload, Duration/Aspect Ratio with info icons), credit summary (blue/orange/green), Generate button. Keep layout per DESIGN.md. --}}
<x-card
	class="lqd-video-generator rounded-xl border border-foreground/10 bg-[#F2F1FD] shadow-sm dark:bg-surface dark:border-foreground/10"
	size="lg"
>
	<style>
		/* Show clear button only when a file is selected (toggled by image-handler.js) */
		.lqd-filepicker-label.has-file .lqd-filepicker-clear {
			display: inline-flex;
		}
	</style>
	<script>
		window.__aiVideoProFormData = {
			models: @json($models),
			modelLogos: @json($modelLogos ?? []),
			featureSubOptions: @json($featureSubOptions ?? []),
			userVideoCredits: @json($userVideoCredits ?? 0),
			modelCredits: @json($modelCreditsMap ?? []),
			modelUnlimited: @json($modelUnlimitedMap ?? []),
			lumaLabsAudioExtraCredits: @json($lumaLabsAudioExtraCredits ?? 0),
			validateKlingAudioUrl: @json(route('dashboard.user.ai-video-pro.validate-kling-ai-avatar-audio')),
			validateAudioUrl: @json(route('dashboard.user.ai-video-pro.validate-audio')),
			validateKlingMotionRefVideoUrl: @json(route('dashboard.user.ai-video-pro.validate-kling-motion-ref-video')),
		};
	</script>
	<div
		x-data="(function(){ var __=typeof window.__aiVideoProFormData!=='undefined'?window.__aiVideoProFormData:{}; return {
			...__,
			selectedAction: '',
			selectedSubModel: '',
			selectedFeature: '',
			promptLibraryShow: false,
			formValues: {},
			modelPickerOpen: false,
			klingAudioDuration: null,
			klingAudioError: null,
			klingAudioCredits: null,
			klingAudioValidating: false,
			selectedAudioFileName: '',
			klingMotionRefVideoDuration: null,
			klingMotionRefVideoError: null,
			klingMotionRefVideoValidating: false,
			klingMotionRefVideoCredits: null,
			selectedRefVideoFileName: '',
			init() {
				const kling3StdNoAudio = 'kling-3/video-std-no-audio';
				const kling3StdAudio = 'kling-3/video-std-audio';
				const kling3ProNoAudio = 'kling-3/video-pro-no-audio';
				const kling3ProAudio = 'kling-3/video-pro-audio';
				const firstModel = Object.keys(this.models).find(key => this.models[key].isActive !== false);
				if (firstModel) {
					this.selectedAction = firstModel;
					this.autoSelectSubModel();
					this.autoSelectFeature();
					// Dispatch initial feature and model change events
					this.$nextTick(() => {
						if (this.selectedFeature) {
							this.$dispatch('active-video-feature-changed', this.selectedFeature);
							this.$dispatch('active-video-model-changed', { 
								action: this.selectedAction, 
								subModel: this.selectedSubModel, 
								feature: this.selectedFeature 
							});
						}
					});
				}
				this.$watch('selectedAction', (val) => {
					if (val !== 'kling-ai-avatar' && val !== 'infinitalk') this.clearKlingAudioValidation();
					if (val !== 'kling-motion-control') this.clearKlingMotionRefVideoValidation();
				});
				this.$watch('formValues.character_orientation', () => {
					if (this.selectedAction === 'kling-motion-control') {
						this.clearKlingMotionRefVideoValidation();
						this.selectedRefVideoFileName = '';
						this.$nextTick(() => {
							this.$nextTick(() => {
								const form = document.getElementById('photo-studio-form');
								if (!form) return;
								const videoInput = form.querySelector('input[name=\'kling26_video\']');
								if (!videoInput) return;
								videoInput.value = '';
								const id = videoInput.id || (videoInput.name && videoInput.name.replace(/[\[\]\*]/g, '_'));
								if (typeof handleFileSelect === 'function' && id) handleFileSelect(id);
								const label = videoInput.closest('label');
								if (label) {
									const fn = label.querySelector('.file-name');
									if (fn) fn.textContent = '';
								}
							});
						});
					}
				});
				this.$watch('formValues.kling26_mode', () => {
					if (this.selectedAction === 'kling-motion-control') {
						this.clearKlingMotionRefVideoValidation();
						this.selectedRefVideoFileName = '';
						this.$nextTick(() => {
							this.$nextTick(() => {
								const form = document.getElementById('photo-studio-form');
								if (!form) return;
								const videoInput = form.querySelector('input[name=\'kling26_video\']');
								if (!videoInput) return;
								videoInput.value = '';
								const id = videoInput.id || (videoInput.name && videoInput.name.replace(/[\[\]\*]/g, '_'));
								if (typeof handleFileSelect === 'function' && id) handleFileSelect(id);
								const label = videoInput.closest('label');
								if (label) {
									const fn = label.querySelector('.file-name');
									if (fn) fn.textContent = '';
								}
							});
						});
					}
				});
				this.$watch('formValues.runway_duration', (val) => {
					if (this.selectedAction !== 'runway') return;
					const sec = String(val || '').trim();
					if ((sec === '10' || sec === '10s') && this.formValues.runway_resolution === '1080p') {
						this.formValues.runway_resolution = '720p';
					}
				});
				this.$watch('formValues.runway_resolution', (val) => {
					if (this.selectedAction !== 'runway') return;
					const sec = String(this.formValues.runway_duration || '').trim();
					if ((sec === '10' || sec === '10s') && val === '1080p') {
						this.formValues.runway_resolution = '720p';
					}
				});
				this.$watch('formValues.multi_shots', (value) => {
					if (this.selectedAction !== 'kling-3-video') return;
					// When multi_shots is enabled for Kling 3, always force sound on and switch to audio variants
					if (value) {
						this.formValues.sound = true;
						if (this.selectedFeature === kling3StdNoAudio) this.selectedFeature = kling3StdAudio;
						if (this.selectedFeature === kling3ProNoAudio) this.selectedFeature = kling3ProAudio;
					}
				});
				this.$watch('formValues.sound', (value) => {
					if (this.selectedAction !== 'kling-3-video') return;
					// In multi_shots mode, sound must stay enabled and audio variants must be used
					if (this.formValues.multi_shots) {
						if (!value) {
							this.formValues.sound = true;
						}
						if (this.selectedFeature === kling3StdNoAudio) this.selectedFeature = kling3StdAudio;
						if (this.selectedFeature === kling3ProNoAudio) this.selectedFeature = kling3ProAudio;
						return;
					}
					// When not in multi_shots, toggling sound switches between audio and no-audio models
					if (value) {
						if (this.selectedFeature === kling3StdNoAudio) this.selectedFeature = kling3StdAudio;
						if (this.selectedFeature === kling3ProNoAudio) this.selectedFeature = kling3ProAudio;
					} else {
						if (this.selectedFeature === kling3StdAudio) this.selectedFeature = kling3StdNoAudio;
						if (this.selectedFeature === kling3ProAudio) this.selectedFeature = kling3ProNoAudio;
					}
				});
				this.$watch('formValues.infinitalk_resolution', () => {
					if (this.selectedAction === 'infinitalk') {
						this.clearKlingAudioValidation();
						this.selectedAudioFileName = '';
						this.$nextTick(() => {
							this.$nextTick(() => {
								const form = document.getElementById('photo-studio-form');
								if (!form) return;
								const audioInput = form.querySelector('input[type=file][accept*=\'audio\']');
								if (!audioInput) return;
								audioInput.value = '';
								const id = audioInput.id || (audioInput.name && audioInput.name.replace(/[\[\]\*]/g, '_'));
								if (typeof handleFileSelect === 'function' && id) handleFileSelect(id);
								const label = audioInput.closest('label');
								if (label) {
									const fn = label.querySelector('.file-name');
									if (fn) fn.textContent = '';
								}
							});
						});
					}
				});
				this.$watch('selectedFeature', () => {
					if (this.selectedAction !== 'kling-ai-avatar' && this.selectedAction !== 'infinitalk') {
						this.clearKlingAudioValidation();
					} else {
						// Sub-feature changed: clear summary and audio so user can upload again for new feature
						this.clearKlingAudioValidation();
					}
					if (this.selectedAction === 'kling-motion-control') {
						this.clearKlingMotionRefVideoValidation();
					}
					if (this.selectedAction !== 'kling-ai-avatar' && this.selectedAction !== 'infinitalk') {
						return;
					}
					this.selectedAudioFileName = '';
					// Wait for Alpine to finish re-rendering inputs, then clear the visible audio file input
					this.$nextTick(() => {
						this.$nextTick(() => {
							const form = document.getElementById('photo-studio-form');
							if (!form) return;
							const audioInput = form.querySelector('input[type=file][accept*=\'audio\']');
							if (!audioInput) return;
							audioInput.value = '';
							const id = audioInput.id || (audioInput.name && audioInput.name.replace(/[\[\]\*]/g, '_'));
							if (typeof handleFileSelect === 'function' && id) handleFileSelect(id);
							const label = audioInput.closest('label');
							if (label) {
								const fn = label.querySelector('.file-name');
								if (fn) fn.textContent = '';
							}
						});
					});
				});
			},

			get currentModel() {
				return this.selectedAction && this.models[this.selectedAction] ? this.models[this.selectedAction] : null;
			},

			get subModels() {
				return this.currentModel?.subModels || {};
			},

			get currentSubModel() {
				return this.selectedSubModel && this.subModels[this.selectedSubModel] ? this.subModels[this.selectedSubModel] : null;
			},

			get features() {
				if (!this.currentSubModel?.features) return [];
				return Object.entries(this.currentSubModel.features).map(([key, value]) => ({
					value: key,
					label: value.label
				}));
			},

			get currentFeature() {
				if (!this.currentSubModel?.features || !this.selectedFeature) return null;
				return this.currentSubModel.features[this.selectedFeature];
			},

			get selectedFeatureLabel() {
				const action = this.selectedAction;
				const subKey = this.selectedSubModel;
				const featureKey = this.selectedFeature;
				const sub = this.featureSubOptions?.[action]?.[subKey]?.[featureKey];
				if (sub?.length) {
					const match = sub.find(row => this.isFormPrefillMatch(row.formPrefill));
					if (match) return match.subLabel;
				}
				return this.currentFeature?.label || this.selectedFeature || '';
			},

			get selectedModelLabel() {
				return this.currentModel?.label || this.selectedAction || '';
			},

			getModelDisplayLabel(label) {
				if (!label) return '';
				return String(label).replace(/^Generate video with\s+/i, '').trim() || label;
			},

			selectFeatureFromPicker(action, subModel, featureKey, formPrefill = {}) {
				this.selectedAction = action;
				this.selectedSubModel = subModel;
				this.selectedFeature = featureKey;
				this.initializeFormValues();
				Object.keys(formPrefill || {}).forEach(k => { this.formValues[k] = formPrefill[k]; });
				this.modelPickerOpen = false;
				this.$dispatch('active-video-feature-changed', featureKey);
				this.$dispatch('active-video-model-changed', { action, subModel, feature: featureKey });
			},

			getFeatureSubRows(action, subKey, featureKey, featureLabel) {
				const sub = this.featureSubOptions?.[action]?.[subKey]?.[featureKey];
				if (sub && sub.length > 0) return sub;
				return [{ entityKey: featureKey, subLabel: featureLabel, formPrefill: {} }];
			},

			isFormPrefillMatch(prefill) {
				if (!prefill || Object.keys(prefill).length === 0) return true;
				return Object.keys(prefill).every(k => String(this.formValues[k] || '') === String(prefill[k] || ''));
			},

			selectFeatureOnly(action, subKey, featureKey) {
				this.selectedAction = action;
				this.selectedSubModel = subKey;
				this.selectedFeature = featureKey;
				const sub = this.featureSubOptions?.[action]?.[subKey]?.[featureKey];
				const firstPrefill = (sub && sub.length > 0) ? sub[0].formPrefill : {};
				this.initializeFormValues();
				Object.keys(firstPrefill || {}).forEach(k => { this.formValues[k] = firstPrefill[k]; });
				this.$dispatch('active-video-feature-changed', featureKey);
				this.$dispatch('active-video-model-changed', { action, subModel: subKey, feature: featureKey });
			},

			getCreditForEntity(entityKey) {
				if (!entityKey) return { credit: 0, unlimited: false };
				return { credit: this.modelCredits[entityKey] ?? 0, unlimited: this.modelUnlimited[entityKey] === true };
			},

			getCreditDisplay(entityKey) {
				const o = this.getCreditForEntity(entityKey);
				return o.unlimited ? 'Unlimited' : '−' + o.credit;
			},

			getSubModelCreditDeductionDisplay(row) {
				const o = this.getCreditForEntity(row.entityKey);
				const isDurationBasedAudio = (this.selectedAction === 'kling-ai-avatar' && row.entityKey === this.selectedFeature) ||
					// Infinitalk: show per‑second info for all audio sub‑models (480p/720p)
					(this.selectedAction === 'infinitalk');
				if (isDurationBasedAudio) {
					if (o.unlimited) return 'Unlimited';
					if (this.klingAudioCredits != null) return '−' + this.klingAudioCredits;
					return (o.credit ? '−' + o.credit + '/sec' : '−') + ' (by duration)';
				}
				const isKlingMotionRefVideo = this.selectedAction === 'kling-motion-control';
				if (isKlingMotionRefVideo) {
					if (o.unlimited) return 'Unlimited';
					// When we have a computed total for the currently selected reference video,
					// show the full credit deduction for that specific sub‑model.
					if (this.klingMotionRefVideoCredits != null && row.entityKey === this.klingMotionControlCreditKey) {
						return '−' + this.klingMotionRefVideoCredits;
					}
					// Otherwise, always show per‑second information for all Motion Control sub‑models.
					return (o.credit ? '−' + o.credit + '/sec' : '−') + ' (by duration)';
				}
				const isKling3Video = this.selectedAction === 'kling-3-video' && row.entityKey === this.selectedFeature;
				if (isKling3Video) {
					if (o.unlimited) return 'Unlimited';
					const total = this.kling3TotalSeconds;
					if (total > 0 && o.credit) {
						const billed = Math.round(total);
						return '−' + (billed * o.credit);
					}
					return (o.credit ? '−' + o.credit + '/sec' : '−') + ' (by duration)';
				}
				if (this.selectedAction === 'luma-labs' && String(this.formValues.luma_labs_audio || '0') === '1') {
					if (o.unlimited) return 'Unlimited';
					const extra = parseInt(this.lumaLabsAudioExtraCredits, 10) || 0;
					const base = o.credit ?? 0;
					return '−' + (base + extra);
				}
				return this.getCreditDisplay(row.entityKey);
			},

			get currentFeatureSubRows() {
				if (!this.selectedAction || !this.selectedSubModel || !this.selectedFeature) return [];
				return this.getFeatureSubRows(this.selectedAction, this.selectedSubModel, this.selectedFeature, this.currentFeature?.label || this.selectedFeature);
			},

			get soraCreditKey() {
				if (this.selectedAction !== 'sora' || !this.selectedFeature) return null;
				const sec = this.formValues.sora_seconds || '10';
				return this.selectedFeature + '-' + sec + 's';
			},

			get veoCreditKey() {
				if (this.selectedAction !== 'veo' || !this.selectedFeature) return null;
				// VEO 3.1: credit by parent feature only (no aspect-ratio mapping)
				return this.selectedFeature;
			},

			get lumaCreditKey() {
				if (this.selectedAction !== 'luma-dream-machine' || !this.selectedFeature) return null;
				// Luma: credit by duration only (no aspect-ratio mapping)
				const sec = this.formValues.luma_duration || '5';
				return this.selectedFeature + '-' + sec + 's';
			},

			get klingCreditKey() {
				if (this.selectedAction !== 'kling' || !this.selectedFeature) return null;
				// Kling: credit by duration + mode only (no aspect-ratio mapping)
				const sec = this.formValues.kling25turbo_duration || '5';
				const mode = this.formValues.kling_mode || 'pro';
				return this.selectedFeature + '-' + sec + 's-' + mode;
			},

			get wanCreditKey() {
				if (this.selectedAction !== 'wan' || !this.selectedFeature) return null;
				const sec = this.formValues.wan_duration || '5';
				const res = this.formValues.wan_resolution || '1080p';
				return this.selectedFeature + '-' + sec + 's-' + res;
			},

			get infinitalkCreditKey() {
				if (this.selectedAction !== 'infinitalk' || !this.selectedFeature) return null;
				const res = this.formValues.infinitalk_resolution || '720p';
				return this.selectedFeature + '-' + res;
			},

			get klingAiAvatarCreditKey() {
				if (this.selectedAction !== 'kling-ai-avatar' || !this.selectedFeature) return null;
				return this.selectedFeature;
			},

			get runwayCreditKey() {
				if (this.selectedAction !== 'runway' || !this.selectedFeature) return null;
				const sec = this.formValues.runway_duration || '5';
				const res = this.formValues.runway_resolution || '720p';
				return this.selectedFeature + '-' + sec + 's-' + res;
			},

			get klingMotionControlCreditKey() {
				if (this.selectedAction !== 'kling-motion-control' || !this.selectedFeature) return null;
				const orientation = this.formValues.character_orientation || 'image';
				const mode = this.formValues.kling26_mode || '720p';
				return this.selectedFeature + '-' + orientation + '-' + mode;
			},

			get kling3TotalSeconds() {
				if (this.selectedAction !== 'kling-3-video') return 0;
				if (this.formValues.multi_shots) {
					const shots = this.formValues.kling3_shots || [];
					return shots.reduce((sum, shot) => {
						const d = parseFloat(shot.duration || 0);
						return sum + (isNaN(d) ? 0 : d);
					}, 0);
				}
				const single = parseFloat(this.formValues.kling3_duration || 0);
				return isNaN(single) ? 0 : single;
			},

			get lumaLabsCreditKey() {
				if (this.selectedAction !== 'luma-labs' || !this.selectedFeature) return null;
				let res = String(this.formValues.luma_resolution || '540p').toLowerCase();
				let dur = String(this.formValues.luma_duration || '5s').toLowerCase();
				if (/^\d+$/.test(dur)) dur = dur + 's';
				const feat = String(this.selectedFeature || '');
				const isFlash = feat.includes('flash');
				const prefix = isFlash ? 'luma-ray-flash2' : 'luma-ray2';
				return prefix + '-' + res + '-' + dur;
			},

			get mjApiCreditKey() {
				if (this.selectedAction !== 'mj-api' || !this.selectedFeature) return null;
				return this.selectedFeature;
			},

			get bytedanceCreditKey() {
				if (this.selectedAction !== 'bytedance-v1-pro' || !this.selectedFeature) return null;
				const sec = this.formValues.bytedance_duration || '5';
				const res = this.formValues.bytedance_resolution || '720p';

				// Text-to-video and image-to-video: credit key = duration + resolution only
				return this.selectedFeature + '-' + sec + 's-' + res;
			},

			get bytedanceLiteCreditKey() {
				if (this.selectedAction !== 'bytedance-v1-lite' || !this.selectedFeature) return null;
				const sec = this.formValues.bytedance_lite_duration || '5';
				const res = this.formValues.bytedance_lite_resolution || '720p';
				// Text-to-video and image-to-video: credit key = duration + resolution only
				return this.selectedFeature + '-' + sec + 's-' + res;
			},

			get bytedanceProFastCreditKey() {
				if (this.selectedAction !== 'bytedance-v1-pro-fast' || !this.selectedFeature) return null;
				const sec = this.formValues.bytedance_fast_duration || '5';
				const res = this.formValues.bytedance_fast_resolution || '720p';
				return this.selectedFeature + '-' + sec + 's-' + res;
			},

			get selectedModelCreditKey() {
				if (!this.selectedFeature) return null;
				if (this.selectedAction === 'sora') return this.soraCreditKey;
				if (this.selectedAction === 'veo') return this.veoCreditKey;
				if (this.selectedAction === 'luma-dream-machine') return this.lumaCreditKey;
				if (this.selectedAction === 'kling') return this.klingCreditKey;
				if (this.selectedAction === 'wan') return this.wanCreditKey;
				if (this.selectedAction === 'runway') return this.runwayCreditKey;
				if (this.selectedAction === 'kling-motion-control') return this.klingMotionControlCreditKey;
				if (this.selectedAction === 'mj-api') return this.mjApiCreditKey;
				if (this.selectedAction === 'bytedance-v1-pro') return this.bytedanceCreditKey;
				if (this.selectedAction === 'bytedance-v1-pro-fast') return this.bytedanceProFastCreditKey;
				if (this.selectedAction === 'bytedance-v1-lite') return this.bytedanceLiteCreditKey;
				if (this.selectedAction === 'infinitalk') return this.infinitalkCreditKey;
				if (this.selectedAction === 'kling-ai-avatar') return this.klingAiAvatarCreditKey;
				if (this.selectedAction === 'kling-3-video') return this.selectedFeature;
				if (this.selectedAction === 'luma-labs') return this.lumaLabsCreditKey;
				return this.selectedFeature;
			},

			get selectedModelCredit() {
				if (!this.selectedFeature) return 0;
				const key = this.selectedModelCreditKey;
				if (key && this.getCreditForEntity(key).unlimited) return 0;
				if (this.selectedAction === 'luma-labs') {
					let n = key && this.modelCredits[key] !== undefined ? this.modelCredits[key] : 0;
					if (String(this.formValues.luma_labs_audio || '0') === '1') {
						n += parseInt(this.lumaLabsAudioExtraCredits, 10) || 0;
					}
					return n;
				}
				if (this.selectedAction === 'kling-motion-control' && this.klingMotionRefVideoCredits != null) return this.klingMotionRefVideoCredits;
				if (this.selectedAction === 'kling-3-video') {
					const o = this.getCreditForEntity(key);
					const total = this.kling3TotalSeconds;
					if (!o.unlimited && o.credit && total > 0) {
						const billed = Math.round(total);
						return billed * o.credit;
					}
					return 0;
				}
				if (!key || this.modelCredits[key] === undefined) return 0;
				return this.modelCredits[key];
			},

			get isModelUnlimited() {
				if (!this.selectedFeature) return false;
				const key = this.selectedModelCreditKey;
				if (!key) return false;
				return this.modelUnlimited[key] === true;
			},

			clearKlingAudioValidation() {
				this.klingAudioDuration = null;
				this.klingAudioError = null;
				this.klingAudioCredits = null;
				this.klingAudioValidating = false;
				this.selectedAudioFileName = '';
			},

			clearKlingMotionRefVideoValidation() {
				this.klingMotionRefVideoDuration = null;
				this.klingMotionRefVideoError = null;
				this.klingMotionRefVideoValidating = false;
				this.klingMotionRefVideoCredits = null;
				this.selectedRefVideoFileName = '';
				const form = document.getElementById('photo-studio-form');
				if (form) {
					const videoInput = form.querySelector('input[name=\'kling26_video\']');
					if (videoInput) {
						delete videoInput.dataset.selectedVideoUrl;
						delete videoInput.dataset.selectedVideoDuration;
					}
					form.querySelectorAll('input[name=\'kling26_video_url\'], input[name=\'kling26_video_known_duration\']').forEach((el) => el.remove());
				}
			},

			getDurationBasedAudioFeatureKey() {
				if (this.selectedAction === 'kling-ai-avatar') return this.selectedFeature;
				if (this.selectedAction === 'infinitalk') return (this.selectedFeature || '') + '-' + (this.formValues.infinitalk_resolution || '720p'); // 480p or 720p
				return null;
			},
			async validateKlingAudio(ev) {
				if (!ev || !ev.target) { this.clearKlingAudioValidation(); return; }
				const input = ev.target;
				if (!input.files || input.files.length === 0) {
					this.clearKlingAudioValidation();
					return;
				}
				const file = input.files[0];
				const featureKey = this.getDurationBasedAudioFeatureKey();
				if (!featureKey) { this.clearKlingAudioValidation(); return; }
				this.klingAudioValidating = true;
				this.klingAudioError = null;
				this.klingAudioDuration = null;
				this.klingAudioCredits = null;
				const formData = new FormData();
				formData.append('audio', file);
				formData.append('feature', featureKey);
				const url = this.selectedAction === 'kling-ai-avatar' ? this.validateKlingAudioUrl : this.validateAudioUrl;
				const csrf = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '';
				try {
					const res = await fetch(url, {
						method: 'POST',
						body: formData,
						headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
						credentials: 'same-origin'
					});
					const data = await res.json().catch(() => ({}));
					if (res.ok) {
						this.klingAudioDuration = data.duration_seconds ?? null;
						this.klingAudioCredits = data.credits_required ?? null;
						this.klingAudioError = null;
					} else {
						this.klingAudioError = data.error || (data.message) || 'Audio validation failed.';
						this.klingAudioDuration = data.duration_seconds ?? null;
						this.klingAudioCredits = null;
						this.selectedAudioFileName = '';
						input.value = '';
						if (typeof handleFileSelect === 'function') {
							const id = input.id || (input.name && input.name.replace(/[\[\]\*]/g, '_'));
							if (id) handleFileSelect(id);
						}
					}
				} catch (e) {
					this.klingAudioError = 'Could not validate audio. Please try again.';
					this.klingAudioDuration = null;
					this.klingAudioCredits = null;
				} finally {
					this.klingAudioValidating = false;
				}
			},

			async validateKlingMotionRefVideo(ev) {
				if (!ev || !ev.target) { this.clearKlingMotionRefVideoValidation(); return; }
				const input = ev.target;
				if (!input.files || input.files.length === 0) {
					this.clearKlingMotionRefVideoValidation();
					return;
				}
				const file = input.files[0];
				const orientation = this.formValues.character_orientation || 'image';
				const mode = this.formValues.kling26_mode || '720p';
				this.klingMotionRefVideoValidating = true;
				this.klingMotionRefVideoError = null;
				this.klingMotionRefVideoDuration = null;
				this.klingMotionRefVideoCredits = null;
				const formData = new FormData();
				formData.append('video', file);
				formData.append('character_orientation', orientation);
				formData.append('kling26_mode', mode);
				const videoUrl = input.dataset.selectedVideoUrl || '';
				const knownDuration = input.dataset.selectedVideoDuration || '';
				if (videoUrl) {
					formData.append('video_url', videoUrl);
				}
				if (knownDuration) {
					formData.append('kling26_video_known_duration', knownDuration);
				}
				const csrf = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '';
				try {
					const res = await fetch(this.validateKlingMotionRefVideoUrl, {
						method: 'POST',
						body: formData,
						headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
						credentials: 'same-origin'
					});
					const data = await res.json().catch(() => ({}));
					if (res.ok) {
						this.klingMotionRefVideoDuration = data.duration_seconds ?? null;
						this.klingMotionRefVideoCredits = data.credits_required ?? null;
						this.klingMotionRefVideoError = null;
					} else {
						this.klingMotionRefVideoError = data.error || data.message || 'Reference video validation failed.';
						this.klingMotionRefVideoDuration = data.duration_seconds ?? null;
						this.klingMotionRefVideoCredits = null;
						this.selectedRefVideoFileName = '';
						input.value = '';
						if (typeof handleFileSelect === 'function') {
							const id = input.id || (input.name && input.name.replace(/[\[\]\*]/g, '_'));
							if (id) handleFileSelect(id);
						}
					}
				} catch (e) {
					this.klingMotionRefVideoError = 'Could not validate reference video. Please try again.';
					this.klingMotionRefVideoDuration = null;
					this.klingMotionRefVideoCredits = null;
				} finally {
					this.klingMotionRefVideoValidating = false;
				}
			},

			get remainingCredits() {
				if (this.isModelUnlimited) return Infinity;
				return Math.max(0, this.userVideoCredits - this.selectedModelCredit);
			},

			get currentInputs() {
				if (!this.currentFeature?.inputs) return [];
				// Return only non-advanced inputs for main form
				return (this.currentFeature.inputs || []).filter(input => !input.advanced);
			},

			get advancedInputs() {
				if (!this.currentFeature?.inputs) return [];
				// Return only advanced inputs
				return (this.currentFeature.inputs || []).filter(input => input.advanced);
			},

			hasAdvancedInputs() {
				return this.advancedInputs.length > 0;
			},

			get shouldShowSubModels() {
				const subModelKeys = Object.keys(this.subModels);
				if (subModelKeys.length === 0) return false;
				if (subModelKeys.length === 1 && subModelKeys[0].toLowerCase() === this.selectedAction.toLowerCase()) {
					return false;
				}
				return subModelKeys.length > 1;
			},

			get shouldShowFeatures() {
				return this.features.length > 1;
			},

			autoSelectSubModel() {
				const subModelKeys = Object.keys(this.subModels);
				if (subModelKeys.length > 0) {
					this.selectedSubModel = subModelKeys[0];
				}
			},

			autoSelectFeature() {
				if (this.features.length > 0) {
					this.selectedFeature = this.features[0].value;
					this.initializeFormValues();
					const sub = this.featureSubOptions?.[this.selectedAction]?.[this.selectedSubModel]?.[this.selectedFeature];
					if (sub?.length > 0 && sub[0].formPrefill) {
						Object.keys(sub[0].formPrefill).forEach(k => { this.formValues[k] = sub[0].formPrefill[k]; });
					}
					this.$nextTick(() => {
						if (this.selectedFeature) {
							this.$dispatch('active-video-feature-changed', this.selectedFeature);
						}
					});
				}
			},

			initializeFormValues() {
				this.formValues = {};
				// Initialize both regular and advanced inputs
				const allInputs = this.currentFeature?.inputs || [];
				allInputs.forEach(input => {
					if (input.default !== undefined) {
						this.formValues[input.name] = input.default;
					}
					// Initialize shots array for storyboard
					if (input.type === 'shots') {
						this.formValues[input.name] = [{ Scene: '', duration: 0 }];
					}
					// Initialize frames array for Luma (only frame0 and frame1 allowed)
					if (input.type === 'frames') {
						this.formValues[input.name] = [{ frame_key: 'frame0', image: null }];
					}
				});
			},

			getFilteredDurationOptions(input) {
				// For Luma duration, filter options based on model and frames
				if (input.name === 'luma_duration' && input.options) {
					const modelName = this.formValues['luma_model_name'] || 'ray-v1';
					const frames = this.formValues['luma_frames'] || [];
					const hasFrames = frames.some(frame => frame && frame.image);
					
					// Filter options:
					// - Hide 10s if ray-v1 is selected
					// - Hide 10s if frames are added (even with ray-v2)
					return input.options.filter(option => {
						if (option.value === '10') {
							// Only show 10s if ray-v2 AND no frames
							return modelName === 'ray-v2' && !hasFrames;
						}
						return true; // Always show 5s
					});
				}
				return input.options || [];
			},

			shouldShowInput(input) {
				if (!input.show_if) return true;
				const cond = input.show_if;
				if (typeof cond === 'string' && cond.startsWith('!')) {
					const key = cond.slice(1);
					const v = this.formValues[key];
					return v !== true && String(v) !== '1';
				}
				const v = this.formValues[cond];
				return v === true || String(v) === '1';
			},
			togglePromptLibraryShow() {
				this.promptLibraryShow = !this.promptLibraryShow;
			},
			setPrompt(prompt) {
				const value = (prompt || '').toString();
				const textareaInput = (this.currentInputs || []).find((input) => input.type === 'textarea' && input.name !== 'negative_prompt');
				const targetField = textareaInput?.name || 'prompt';
				this.formValues[targetField] = value;
			},
			syncFormControlFromFormValues(name) {
				const el = document.getElementById(name);
				if (!el || !Object.prototype.hasOwnProperty.call(this.formValues, name)) {
					return;
				}
				const value = String(this.formValues[name] ?? '');
				if (el.tagName === 'SELECT') {
					el.value = value;
					el.dispatchEvent(new Event('change', { bubbles: true }));
					return;
				}
				if (el.type === 'checkbox') {
					el.checked = value === true || value === '1' || value === 1;
					return;
				}
				el.value = value;
			},
			handleAiVideoProSubmit(event) {
				const allInputs = [
					...(this.currentInputs || []),
					...(this.advancedInputs || []),
				];

				// Sync Alpine formValues → native controls so optional fields (e.g. Luma audio description) POST correctly.
				for (const input of allInputs) {
					if (!this.shouldShowInput(input)) {
						continue;
					}
					if (input.type === 'textarea' || input.type === 'text' || input.type === 'select') {
						this.syncFormControlFromFormValues(input.name);
					}
				}

				if (this.selectedAction === 'luma-labs') {
					['luma_labs_audio', 'luma_labs_audio_prompt', 'luma_labs_audio_negative_prompt'].forEach((name) => {
						this.syncFormControlFromFormValues(name);
					});
				}

				for (const input of allInputs) {
					if (!input.required || !this.shouldShowInput(input)) {
						continue;
					}

					if (input.type === 'file') {
						const id = (input.name || '').replace(/[\[\]\*]/g, '_');
						const el = document.getElementById(id);
						if (!el?.files?.length) {
							event.preventDefault();
							if (typeof toastr !== 'undefined') {
								toastr.error((input.label || input.name) + ' {{ __("is required.") }}');
							}
							el?.closest('.lqd-filepicker-label')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
							return false;
						}
						continue;
					}

					if (input.type === 'textarea' || input.type === 'text') {
						const value = String(this.formValues[input.name] ?? '').trim();
						if (!value) {
							event.preventDefault();
							if (typeof toastr !== 'undefined') {
								toastr.error((input.label || input.name) + ' {{ __("is required.") }}');
							}
							document.getElementById(input.name)?.focus();
							return false;
						}
					}
				}

				if (
					this.selectedAction === 'luma-labs'
					&& String(this.formValues.luma_labs_audio || '0') === '1'
					&& !String(this.formValues.luma_labs_audio_prompt || '').trim()
				) {
					event.preventDefault();
					if (typeof toastr !== 'undefined') {
						toastr.error('{{ __("Audio description is required when AI audio is enabled. Include the language you want (e.g. “Urdu dialogue: …”).") }}');
					}
					document.getElementById('luma_labs_audio_prompt')?.focus();
					return false;
				}

				return true;
			},
			focusOnPrompt() {
				this.$nextTick(() => {
					const textareaInput = (this.currentInputs || []).find((input) => input.type === 'textarea' && input.name !== 'negative_prompt');
					const targetField = textareaInput?.name || 'prompt';
					const byId = document.getElementById(targetField);
					if (byId && typeof byId.focus === 'function') {
						byId.focus();
						return;
					}
					const byName = document.getElementsByName(targetField)[0];
					if (byName && typeof byName.focus === 'function') byName.focus();
				});
			}
		}; })()"
	>
	<form
		class="flex flex-col gap-4"
		id="photo-studio-form"
		method="post"
		action="{{ route('dashboard.user.ai-video-pro.store') }}"
		enctype="multipart/form-data"
		novalidate
		@submit="handleAiVideoProSubmit($event)"
	>
		@csrf

		{{-- Tagline + Video credits in same row --}}
		<div class="mb-4 mt-4 flex flex-wrap items-center justify-between gap-3">
			<p class="text-sm font-medium  font-semibold leading-none text-heading-foreground">
				{{ __('You can create amazing videos with AI Video Pro') }}
			</p>
			<div class="flex items-center gap-3 rounded-full border border-foreground/10 bg-background py-1.5 ps-4 pe-1.5 shadow-sm">
				<div class="flex items-center gap-2">
					<span class="size-2 shrink-0 rounded-full bg-primary" aria-hidden="true"></span>
					<span class="text-sm font-medium tracking-tight text-foreground/80">{{ __('Video credits') }}</span>
					<span class="text-sm font-semibold tabular-nums tracking-tight text-heading-foreground" x-text="(userVideoCredits ?? 0).toLocaleString()"></span>
				</div>
				<div class="h-4 w-px shrink-0 bg-foreground/15" aria-hidden="true"></div>
				<x-credit-list
					ai-video
					:unique-video-drivers="$uniqueVideoDrivers ?? []"
					modal-trigger-pos="inline"
					show-type="button"
					modal-trigger-variant="ghost"
					class:modal-trigger="!mt-2 !size-8 !min-w-0 !min-h-0 !rounded-full !p-0 !shadow-none !outline-none inline-flex items-center justify-center bg-primary/10 text-primary transition-colors hover:bg-primary hover:text-primary-foreground hover:!translate-y-0 hover:!shadow-none"
					class="!m-0 !min-h-0 !min-w-0 !p-0 shrink-0"
				>
					<x-slot:trigger_label>
						<x-tabler-eye class="size-[18px]" stroke-width="2" />
					</x-slot:trigger_label>
				</x-credit-list>
			</div>
		</div>

		<div class="mb-4">
			{{-- Select AI Model + Feature: dropdown (two-panel) --}}
			<div class="relative space-y-2">
				<div class="mb-2 flex items-center justify-between gap-3">
					<label class="block text-sm font-semibold leading-none text-heading-foreground">
						{{ __('Select AI Model') }}
					</label>
					<x-button
						class="gap-2"
						variant="outline"
						tag="button"
						type="button"
						@click.prevent="togglePromptLibraryShow()"
					>
						<x-tabler-book class="size-4" />
						{{ __('Prompt Library') }}
					</x-button>
				</div>
				<button
					type="button"
					@click="modelPickerOpen = !modelPickerOpen"
					class="flex w-full items-center justify-between gap-3 rounded-xl border-2 border-input bg-background px-4 py-3 text-left text-sm transition-colors hover:border-primary/40 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
				>
					<span class="min-w-0 flex-1 truncate" x-text="selectedModelLabel && selectedFeatureLabel ? (getModelDisplayLabel(selectedModelLabel) + ' · ' + selectedFeatureLabel) : (getModelDisplayLabel(selectedModelLabel) || '{{ __("Select model") }}')"></span>
					<span class="inline-flex shrink-0 transition-transform" x-bind:class="modelPickerOpen ? 'rotate-180' : ''">
						<x-tabler-chevron-down class="size-4 text-foreground/60" />
					</span>
				</button>

				{{-- Dropdown panel (below trigger) --}}
				<div
					x-show="modelPickerOpen"
					x-cloak
					x-transition:enter="transition ease-out duration-200"
					x-transition:enter-start="opacity-0 translate-y-1"
					x-transition:enter-end="opacity-100 translate-y-0"
					x-transition:leave="transition ease-in duration-150"
					x-transition:leave-start="opacity-100 translate-y-0"
					x-transition:leave-end="opacity-0 translate-y-1"
					@click.outside="modelPickerOpen = false"
					@keydown.escape.window="modelPickerOpen = false"
					class="absolute left-0 right-0 top-full z-50 mt-2 flex max-h-[70vh] min-w-[320px] overflow-hidden rounded-xl border border-foreground/10 bg-surface shadow-xl dark:bg-[#1e1e2e]"
				>
					{{-- Column 1: Models --}}
					<div class="flex w-72 shrink-0 flex-col border-r border-foreground/10 bg-foreground/[0.04]">
						<div class="border-b border-foreground/10 px-3 py-2.5">
							<h4 class="mb-0 text-xs font-semibold uppercase tracking-wide text-heading-foreground">
								{{ __('Models') }}
							</h4>
						</div>
						<div class="flex-1 overflow-y-auto p-2">
							<template x-for="(model, actionKey) in models" :key="actionKey">
								<button
									type="button"
									x-show="model.isActive !== false"
									@click="selectedAction = actionKey; selectedSubModel = ''; selectedFeature = ''; autoSelectSubModel(); autoSelectFeature();"
									:class="selectedAction === actionKey ? 'bg-primary/15 text-primary border-primary/30' : 'text-heading-foreground hover:bg-foreground/5 border-transparent'"
									class="mb-1 flex w-full items-center gap-3 rounded-lg border px-3 py-2.5 text-left text-sm transition-colors"
								>
									<template x-if="modelLogos[actionKey]">
										<img
											:src="modelLogos[actionKey]"
											:alt="getModelDisplayLabel(model.label) || actionKey"
											class="size-6 shrink-0 rounded object-contain"
											onerror="this.style.display='none'"
										/>
									</template>
									<span class="min-w-0 flex-1 break-words text-left" x-text="getModelDisplayLabel(model.label) || actionKey"></span>
								</button>
							</template>
						</div>
					</div>
					{{-- Column 2: Select Feature (base features only) --}}
					<div class="flex w-72 shrink-0 flex-col border-r border-foreground/10">
						<div class="border-b border-foreground/10 px-3 py-2.5">
							<h4 class="mb-0 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-heading-foreground">
								<x-tabler-sparkles class="size-4" />
								{{ __('Select Feature') }}
							</h4>
							<p class="mb-0 mt-1 font-medium text-heading-foreground" x-text="getModelDisplayLabel(currentModel?.label) || ''"></p>
						</div>
						<div class="flex-1 overflow-y-auto p-2">
							<template x-for="(subModel, subKey) in subModels" :key="subKey">
								<template x-if="subModel.isActive !== false && subModel.features">
									<div class="flex flex-col" :class="subKey === 'veo3.1-quality' ? 'mt-4' : ''">
										<template x-for="(featureData, featureKey) in subModel.features" :key="featureKey">
											<button
												type="button"
												@click="selectFeatureOnly(selectedAction, subKey, featureKey)"
												:class="(selectedSubModel === subKey && selectedFeature === featureKey) ? 'bg-primary/15 border-primary/40 ring-1 ring-primary/20' : 'border-foreground/10 hover:bg-foreground/5'"
												class="mb-3 flex w-full items-center gap-2 rounded-xl border p-2.5 text-left text-sm transition-colors"
											>
												<x-tabler-sparkles class="size-4 shrink-0 text-amber-500" />
												<span class="min-w-0 flex-1 font-medium text-heading-foreground" x-text="featureData.label"></span>
											</button>
										</template>
									</div>
								</template>
							</template>
						</div>
					</div>
					{{-- Column 3: Sub Models (duration · resolution / aspect) with credits --}}
					<div class="flex min-w-0 flex-1 flex-col min-w-[200px]" x-show="selectedFeature">
						<div class="border-b border-foreground/10 px-3 py-2.5">
							<h4 class="mb-0 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-heading-foreground">
								<x-tabler-currency-dollar class="size-4" />
								{{ __('Sub Models') }}
							</h4>
							<p class="mb-0 mt-1 font-medium text-heading-foreground">{{ __('Duration · Resolution / Aspect · Credits') }}</p>
						</div>
						<div class="flex-1 overflow-y-auto p-2">
							<template x-for="(row, rIdx) in currentFeatureSubRows" :key="(row.entityKey || selectedFeature) + '-' + rIdx">
								<button
									type="button"
									@click="selectFeatureFromPicker(selectedAction, selectedSubModel, selectedFeature, row.formPrefill)"
									class="mb-2.5 flex w-full items-center justify-between gap-2 rounded-xl border border-foreground/10 px-2.5 py-2 text-left text-sm transition-colors last:mb-0 hover:bg-foreground/5"
								>
									<span class="min-w-0 flex-1 truncate font-medium text-heading-foreground" x-text="row.subLabel"></span>
									<span class="shrink-0 text-right">
										<span class="block text-2xs font-medium text-foreground/60"
											x-text="((selectedAction === 'kling-ai-avatar' && row.entityKey === selectedFeature) || (selectedAction === 'infinitalk' && row.entityKey === getDurationBasedAudioFeatureKey())) && klingAudioDuration != null
												? '{{ __("Credit deduction") }} (' + Math.round(klingAudioDuration) + ' sec)'
												: (selectedAction === 'kling-motion-control' && row.entityKey === klingMotionControlCreditKey && klingMotionRefVideoDuration != null)
													? '{{ __("Credit deduction") }} (' + Math.round(klingMotionRefVideoDuration) + ' sec)'
													: (selectedAction === 'kling-3-video' && row.entityKey === selectedFeature && kling3TotalSeconds > 0)
														? '{{ __("Credit deduction") }} (' + Math.round(kling3TotalSeconds) + ' sec)'
														: '{{ __("Credit deduction") }}'"></span>
										<span class="text-xs font-semibold" :class="getCreditForEntity(row.entityKey).unlimited ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" x-text="getSubModelCreditDeductionDisplay(row)"></span>
									</span>
								</button>
							</template>
						</div>
					</div>
				</div>
			</div>

		</div>

			{{-- Hidden form fields for action, sub_model_value, feature --}}
			<input type="hidden" name="action" :value="selectedAction">
			<input type="hidden" name="sub_model_value" :value="selectedSubModel">
			<input type="hidden" name="feature" :value="selectedFeature">

		{{-- Dynamic Inputs Based on Selected Feature --}}
		<div x-show="currentInputs.length > 0" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
			<template x-for="(input, index) in currentInputs" :key="(input.type === 'file' && input.accept && input.accept.includes('audio') ? selectedFeature + '-' : '') + index">
				<div x-show="shouldShowInput(input)"
					 :style="(input.type === 'textarea' || input.type === 'file' || input.type === 'frames' || input.type === 'shots') ? 'grid-column: span 2 / span 2;' : ''">

					{{-- Textarea Input --}}
					<template x-if="input.type === 'textarea'">
						<div x-show="!(input.name === 'negative_prompt') || formValues['kling_mode'] === 'pro'" x-effect="(function() {
							if (input.name === 'negative_prompt' && formValues['kling_mode'] !== 'pro') {
								formValues[input.name] = '';
							}
						})()">
							<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
							</label>
							<x-forms.input
								::id="input.name"
								::name="input.name"
								type="textarea"
								size="lg"
								::rows="input.rows || 4"
								::placeholder="input.placeholder"
								::required="input.required"
								x-model="formValues[input.name]"
								label=""
							/>
							@error('prompt')
								<p class="mt-1 text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
							@enderror
						</div>
					</template>

					{{-- Text Input --}}
					<template x-if="input.type === 'text'">
						<div>
							<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
							</label>
							<x-forms.input
								::id="input.name"
								::name="input.name"
								type="text"
								size="lg"
								::placeholder="input.placeholder"
								::required="input.required"
								x-model="formValues[input.name]"
								label=""
							/>
						</div>
					</template>

					{{-- Number Input --}}
					<template x-if="input.type === 'number'">
						<div>
							<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</label>
							<x-forms.input
								::id="input.name"
								::name="input.name"
								type="number"
								size="lg"
								::min="input.min"
								::max="input.max"
								::step="input.step"
								::placeholder="input.placeholder"
								::required="input.required"
								x-model="formValues[input.name]"
								label=""
							/>
						</div>
					</template>

					{{-- Select Input --}}
					<template x-if="input.type === 'select'">
						<div
							x-effect="(function() {
								if (input.name === 'luma_duration') {
									const modelName = formValues['luma_model_name'] || 'ray-v1';
									const frames = formValues['luma_frames'] || [];
									const hasFrames = frames.some(frame => frame && frame.image);
									if (formValues[input.name] === '10' && (modelName === 'ray-v1' || hasFrames)) {
										formValues[input.name] = '5';
									}
								}
							})()"
						>
							<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</label>
							<x-forms.input
								::id="input.name"
								::name="input.name"
								type="select"
								size="lg"
								::required="input.required"
								x-model="formValues[input.name]"
								label=""
							>
								<template x-for="option in getFilteredDurationOptions(input)" :key="option.value">
									<option
										:value="option.value"
										x-text="option.label"
										:selected="option.value === formValues[input.name] || (option.value === input.default && !formValues[input.name])"
									></option>
								</template>
							</x-forms.input>
						</div>
					</template>

					{{-- Checkbox Input --}}
					<template x-if="input.type === 'checkbox'">
						<div class="flex w-full items-center justify-between rounded-md border p-3">
							<div class="flex gap-3">
								<span class="text-xs font-medium text-heading-foreground" x-text="input.label"></span>
									@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</div>
							<x-forms.input
								class="!bg-foreground/30 checked:!bg-primary checked:!border-primary dark:checked:!bg-primary dark:checked:!border-primary"
								type="checkbox"
								::name="input.name"
								switcher
								::checked="input.default"
								x-model="formValues[input.name]"
							/>
						</div>
					</template>

					{{-- File Input --}}
					<template x-if="input.type === 'file'">
						<div class="flex w-full flex-col gap-2">
							<label class="flex flex-wrap items-center gap-2 text-xs font-medium text-label">
								<span x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</label>
							<label
									class="lqd-filepicker-label relative flex min-h-34 w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
									:for="(input.name || '').replace(/[\[\]\*]/g, '_')"
									@drop="dropHandler($event, (input.name || '').replace(/[\[\]\*]/g, '_'))"
									@dragover.prevent
							>
								<button
									type="button"
									class="lqd-filepicker-clear absolute right-2 top-2 hidden items-center justify-center rounded-full border border-foreground/15 bg-background/80 p-1.5 text-foreground/70 shadow-sm backdrop-blur transition hover:bg-background hover:text-foreground dark:bg-surface/80"
									@click="clearSelectedFile((input.name || '').replace(/[\[\]\*]/g, '_'), $event)"
									title="{{ __('Clear selected file') }}"
									aria-label="{{ __('Clear selected file') }}"
								>
									<x-tabler-x class="size-4" />
								</button>
								<div class="flex flex-col items-center justify-center py-6">
									<x-tabler-cloud-upload class="mb-4 size-11" stroke-width="1.5" />
									<p class="mb-1 text-sm font-semibold">
										{{ __('Drop your file here or browse.') }}
									</p>
									<p class="file-name mb-0 text-2xs">
										<template x-if="input.multiple">
											<span>{{ __('(Upload 1-3 images)') }}</span>
										</template>
										<template x-if="!input.multiple && input.accept && input.accept.includes('image')">
											<span>{{ __('(Only jpg, png accepted)') }}</span>
										</template>
										<template x-if="!input.multiple && input.accept && input.accept.includes('video') && input.name !== 'kling26_video'">
											<span>{{ __('(Video files accepted)') }}</span>
										</template>
										<template x-if="!input.multiple && input.name === 'kling26_video'">
											<span x-text="selectedRefVideoFileName || '{{ __("Image 3–10s / Video 3–30s, MP4/MOV") }}'"></span>
										</template>
										<template x-if="!input.multiple && input.accept && input.accept.includes('audio') && selectedAction === 'kling-ai-avatar'">
											<span x-text="selectedAudioFileName || '{{ __("(Max 10 seconds)") }}'"></span>
										</template>
										<template x-if="!input.multiple && input.accept && input.accept.includes('audio') && selectedAction === 'infinitalk'">
											<span x-text="selectedAudioFileName || '{{ __("(Max 15 seconds)") }}'"></span>
										</template>
										<template x-if="!input.multiple && input.accept && input.accept.includes('audio') && selectedAction !== 'kling-ai-avatar' && selectedAction !== 'infinitalk'">
											<span>{{ __('(Audio files accepted)') }}</span>
										</template>
									</p>
								</div>
								{{-- required omitted: hidden file inputs trigger "not focusable" on validation; server validates instead --}}
								<input
										class="hidden"
										:id="(input.name || '').replace(/[\[\]\*]/g, '_')"
										:name="input.name + (input.multiple ? '[]' : '')"
										type="file"
										:accept="input.accept"
										:multiple="input.multiple"
										@change="handleFileSelect((input.name || '').replace(/[\[\]\*]/g, '_')); if ((selectedAction === 'kling-ai-avatar' || selectedAction === 'infinitalk') && input.accept && input.accept.includes('audio')) { if ($event.target.files && $event.target.files.length) { selectedAudioFileName = $event.target.files[0].name; validateKlingAudio($event); } else { selectedAudioFileName = ''; } } if (selectedAction === 'kling-motion-control' && input.name === 'kling26_video') { if ($event.target.files && $event.target.files.length) { selectedRefVideoFileName = $event.target.files[0].name; validateKlingMotionRefVideo($event); } else { selectedRefVideoFileName = ''; clearKlingMotionRefVideoValidation(); } }"
								/>
							</label>
							{{-- Show server-side validation error for required file fields --}}
							<div class="mt-1">
								@error('first_frame_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('last_frame_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('reference_image_1_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('reference_image_2_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('reference_image_3_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('image_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('audio_url')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
								@error('kling26_video')
									<p class="text-2xs text-red-600 dark:text-red-400">{{ $message }}</p>
								@enderror
							</div>
							<!-- Kling AI Avatar / Infinitalk: show audio duration/credits or error after upload -->
							<div x-show="(selectedAction === 'kling-ai-avatar' || selectedAction === 'infinitalk') && input.accept && input.accept.includes('audio')" class="mt-2 space-y-1">
								<p x-show="klingAudioValidating" class="font-medium text-heading-foreground">Checking audio...</p>
								<p x-show="!klingAudioValidating && klingAudioError" class="text-2xs text-red-600 dark:text-red-400" x-text="klingAudioError"></p>
								<p x-show="!klingAudioValidating && !klingAudioError && klingAudioDuration != null" class="text-2xs text-heading-foreground">
									<span x-text="Math.round(klingAudioDuration) + ' sec'"></span>
									<span x-show="klingAudioCredits != null || (klingAudioDuration != null && (selectedAction === 'kling-ai-avatar' ? getCreditForEntity(selectedFeature).unlimited : getCreditForEntity(getDurationBasedAudioFeatureKey()).unlimited))"> · <span x-text="(selectedAction === 'kling-ai-avatar' ? getCreditForEntity(selectedFeature).unlimited : getCreditForEntity(getDurationBasedAudioFeatureKey()).unlimited) ? '{{ __("Unlimited") }}' : (klingAudioCredits + ' {{ __("credits will be deducted") }}')"></span></span>
								</p>
								<p x-show="!klingAudioValidating && !klingAudioError && klingAudioDuration == null" class="font-medium text-heading-foreground" x-text="selectedAction === 'kling-ai-avatar' ? '{{ __("Audio must be 10 seconds or less.") }}' : '{{ __("Audio must be 15 seconds or less.") }}'"></p>
							</div>
							<!-- Kling 2.6 Motion Control: show reference video duration or error after upload -->
							<div x-show="selectedAction === 'kling-motion-control' && input.name === 'kling26_video'" class="mt-2 space-y-1">
								<p x-show="klingMotionRefVideoValidating" class="font-medium text-heading-foreground">{{ __('Checking reference video...') }}</p>
								<p x-show="!klingMotionRefVideoValidating && klingMotionRefVideoError" class="text-2xs text-red-600 dark:text-red-400" x-text="klingMotionRefVideoError"></p>
								<p x-show="!klingMotionRefVideoValidating && !klingMotionRefVideoError && klingMotionRefVideoDuration != null" class="text-2xs text-heading-foreground">
									<span x-text="Math.round(klingMotionRefVideoDuration) + ' sec'"></span>
									<span x-show="klingMotionRefVideoCredits != null || (klingMotionRefVideoDuration != null && getCreditForEntity(klingMotionControlCreditKey).unlimited)"> · <span x-text="getCreditForEntity(klingMotionControlCreditKey).unlimited ? '{{ __("Unlimited") }}' : (klingMotionRefVideoCredits + ' {{ __("credits will be deducted") }}')"></span></span>
								</p>
									
								<p x-show="!klingMotionRefVideoValidating && !klingMotionRefVideoError && klingMotionRefVideoDuration == null" class="font-medium text-heading-foreground">{{ __('Reference video:  Character Orientation Image 3–10s, Character Orientation Video 3–30s. Upload and wait for analysis before generating.') }}</p>
							
							</div>
							<!-- Show selected files count for multiple uploads -->
							<div x-show="input.multiple" class="text-xs text-foreground/60 mt-1" x-data="{ fileCount: 0 }">
								<span x-text="fileCount > 0 ? fileCount + ' file(s) selected' : ''"></span>
							</div>
						</div>
					</template>

					{{-- Range Input --}}
					<template x-if="input.type === 'range'">
						<div>
							<label class="mb-2 flex flex-wrap items-center gap-2 text-sm font-medium">
								<span x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<span x-text="': ' + (formValues[input.name] || input.default)" class="text-foreground/60"></span>
							</label>
							<input
								type="range"
								:id="input.name"
								:name="input.name"
								:min="input.min"
								:max="input.max"
								:step="input.step"
								:required="input.required"
								x-model="formValues[input.name]"
								class="w-full h-2 bg-foreground/10 rounded-lg appearance-none cursor-pointer"
							/>
							<div class="flex justify-between text-xs text-foreground/60 mt-1">
								<span x-text="input.min"></span>
								<span x-text="input.max"></span>
							</div>
						</div>
					</template>

					{{-- Shots Input (for storyboard / Kling 3 multi_shots) --}}
					<template x-if="input.type === 'shots'">
						<div class="md:col-span-2" x-data="{
							shots: formValues[input.name] || [{ Scene: '', duration: 0 }],
							maxDuration: 15,
							// Kling 3 API: total duration 3–15s; each multi_prompt scene 1–12s. Sora/other: 0–15s per scene.
							get minDuration() {
								return (selectedAction === 'kling-3-video') ? 3 : 0;
							},
							get maxShotDuration() {
								if (selectedAction !== 'kling-3-video' || !formValues.multi_shots) return 15;
								return this.shots.length <= 1 ? 15 : 12;
							},
							get minShotDuration() {
								if (selectedAction !== 'kling-3-video') return 0;
								if (!formValues.multi_shots) return 3;
								return this.shots.length <= 1 ? 3 : 1;
							},
							get totalDuration() {
								return this.shots.reduce((sum, shot) => sum + (parseFloat(shot.duration) || 0), 0);
							},
							get remainingDuration() {
								return this.maxDuration - this.totalDuration;
							},
							get isOverLimit() {
								return this.totalDuration > this.maxDuration;
							},
							get isUnderLimit() {
								return this.minDuration > 0 && this.totalDuration < this.minDuration;
							},
							shotExceedsLimit(shot) {
								return parseFloat(shot.duration || 0) > this.maxShotDuration;
							},
							addShot() {
								// For Kling 3 single-shot mode, don't allow adding more scenes
								if (selectedAction === 'kling-3-video' && !formValues.multi_shots) {
									return;
								}
								this.shots.push({ Scene: '', duration: 0 });
								this.updateFormValues();
							},
							removeShot(index) {
								if (this.shots.length > 1) {
									this.shots.splice(index, 1);
									this.updateFormValues();
								}
							},
							updateFormValues() {
								formValues[input.name] = this.shots;
							},
							init() {
								// Set maxDuration depending on model:
								// - Kling 3: fixed 15s cap
								// - Sora storyboard: driven by sora_seconds
								if (selectedAction === 'kling-3-video') {
									this.maxDuration = 15;
								} else {
									this.maxDuration = parseInt(formValues['sora_seconds'] || 15);
									$watch('formValues.sora_seconds', (value) => {
										this.maxDuration = parseInt(value || 15);
									});
								}
								// When multi_shots is turned off for Kling 3, collapse to a single scene
								$watch('formValues.multi_shots', (value) => {
									if (selectedAction === 'kling-3-video' && !value && this.shots.length > 1) {
										this.shots = [this.shots[0]];
										this.updateFormValues();
									}
								});
								// Initialize formValues if not set
								if (!formValues[input.name]) {
									formValues[input.name] = this.shots;
								}
							}
						}">
							<label class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</label>
							
							<div class="space-y-4">
								<!-- Duration Summary -->
								<div class="flex items-center justify-between text-sm flex-wrap gap-1">
									<span class="text-foreground/60">Total Duration: <span class="font-semibold" x-text="totalDuration.toFixed(2) + 's'"></span></span>
									<span class="text-foreground/60" x-show="minDuration > 0">Min: <span class="font-semibold" x-text="minDuration + 's'"></span></span>
									<span class="text-foreground/60">Max: <span class="font-semibold" x-text="maxDuration + 's'"></span></span>
									<span :class="isOverLimit ? 'text-red-500' : (isUnderLimit ? 'text-amber-500' : (remainingDuration > 0 ? 'text-yellow-500' : 'text-green-500'))" class="font-semibold">
										<span x-show="!isOverLimit && !isUnderLimit">Remaining: <span x-text="remainingDuration.toFixed(2) + 's'"></span></span>
										<span x-show="isUnderLimit" x-text="'At least ' + (minDuration - totalDuration).toFixed(1) + 's more needed'"></span>
									</span>
								</div>
								
								<!-- Error Message - Exceeds Limit -->
								<div x-show="isOverLimit" class="rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 p-3">
									<p class="text-sm text-red-600 dark:text-red-400 flex items-center gap-2">
										<x-tabler-alert-circle class="size-4" />
										<span><strong>Total duration exceeds maximum.</strong> Please adjust scene durations. Total must be between <span x-text="minDuration + 's'"></span> and <span x-text="maxDuration + 's'"></span>.</span>
									</p>
								</div>
								
								<!-- Error Message - Below Minimum (Kling 3: 3–15s) -->
								<div x-show="isUnderLimit" class="rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 p-3">
									<p class="text-sm text-amber-600 dark:text-amber-400 flex items-center gap-2">
										<x-tabler-alert-circle class="size-4" />
										<span><strong>Total duration below minimum.</strong> Total must be between <span x-text="minDuration + 's'"></span> and <span x-text="maxDuration + 's'"></span>.</span>
									</p>
								</div>
								
								<!-- Warning Message - Remaining Duration -->
								<div x-show="!isOverLimit && !isUnderLimit && remainingDuration > 0" class="rounded-lg bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 p-3">
									<p class="text-sm text-yellow-600 dark:text-yellow-400 flex items-center gap-2">
										<x-tabler-alert-triangle class="size-4" />
										<span><strong>Remaining duration: <span x-text="remainingDuration.toFixed(2) + 's'"></span></strong> You can add more scene duration up to <span x-text="maxDuration + 's'"></span> total.</span>
									</p>
								</div>
								
								<!-- Shots List -->
								<div class="space-y-3">
									<template x-for="(shot, index) in shots" :key="index">
										<div class="border border-foreground/10 rounded-lg p-4 bg-background/50 space-y-3">
											<div class="flex items-start justify-between mb-3">
												<span class="text-sm font-medium text-foreground/80">Scene <span x-text="index + 1"></span></span>
												<button 
													type="button"
													@click="removeShot(index)"
													:disabled="shots.length <= 1"
													class="text-red-500 hover:text-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
												>
													<x-tabler-trash class="size-4" />
												</button>
											</div>
											
											<div class="space-y-3">
												<!-- Scene Description -->
												<div>
													<label class="block text-xs font-medium text-label mb-2">Scene Description</label>
													<x-forms.input
														type="textarea"
														x-bind:name="(selectedAction === 'kling-3-video' ? 'kling3_shots' : 'shots') + '[' + index + '][Scene]'"
														rows="3"
														placeholder="Describe this scene... who, where, what happens?"
														x-model="shot.Scene"
														@input="updateFormValues()"
														::required="selectedAction === 'kling-3-video' && formValues.multi_shots"
														label=""
													/>
												</div>
												
												<!-- Duration -->
												<div>
													<label class="block text-xs font-medium text-label mb-2">Duration (seconds)</label>
													<x-forms.input
														type="number"
														x-bind:name="(selectedAction === 'kling-3-video' ? 'kling3_shots' : 'shots') + '[' + index + '][duration]'"
														step="0.1"
														x-bind:min="minShotDuration"
														x-bind:max="Math.min(maxShotDuration, maxDuration)"
														x-bind:placeholder="minShotDuration > 0 ? minShotDuration + '–' + maxShotDuration : '0.0'"
														x-model="shot.duration"
														@input="
															let d = parseFloat(shot.duration);
															if (isNaN(d)) return;
															if (d < minShotDuration) shot.duration = minShotDuration;
															if (d > maxShotDuration) shot.duration = maxShotDuration;
															if (d > maxDuration) shot.duration = Math.min(maxShotDuration, maxDuration);
															updateFormValues();
														"
														::required="selectedAction === 'kling-3-video' && formValues.multi_shots"
														label=""
													/>
													<!-- Error: scene exceeds max (12s for Kling 3 multi-shot, 15s otherwise) -->
													<div x-show="shotExceedsLimit(shot)" class="mt-1 text-xs text-red-500 flex items-center gap-1">
														<x-tabler-alert-circle class="size-3" />
														<span x-text="'Each scene duration must be ' + (minShotDuration > 0 ? minShotDuration + '–' + maxShotDuration : '0–' + maxShotDuration) + ' seconds'"></span>
													</div>
												</div>
												
											</div>
										</div>
									</template>
								</div>
								
								<!-- Add Shot Button (hidden for Kling 3 single-shot mode) -->
								<button
									type="button"
									x-show="selectedAction !== 'kling-3-video' || formValues.multi_shots"
									@click="addShot()"
									class="w-full py-2 px-4 border-2 border-dashed border-foreground/20 rounded-lg text-sm text-foreground/60 hover:border-foreground/40 hover:text-foreground/80 transition-colors"
								>
									+ Add Scene
								</button>
							</div>
							
							<!-- Hidden input to submit shots data -->
							<template x-for="(shot, index) in shots" :key="'hidden-' + index">
								<div>
									<input type="hidden" x-bind:name="(selectedAction === 'kling-3-video' ? 'kling3_shots' : 'shots') + '[' + index + '][Scene]'" x-bind:value="shot.Scene">
									<input type="hidden" x-bind:name="(selectedAction === 'kling-3-video' ? 'kling3_shots' : 'shots') + '[' + index + '][duration]'" x-bind:value="shot.duration">
								</div>
							</template>

							{{-- Kling 3 Elements (below Shots) --}}
							<div
								x-show="selectedAction === 'kling-3-video'"
								class="mt-6"
								x-data="{
									elements: [],
									maxElements: 4,
									addElement() {
										if (this.elements.length >= this.maxElements) return;
										this.elements.push({ name: '', description: '', media_name: '' });
									},
									removeElement(idx) {
										if (this.elements.length <= 1) return;
										this.elements.splice(idx, 1);
									},
									init() {
										this.elements = this.elements.length ? this.elements : [{ name: '', description: '', media_name: '' }];
									}
								}"
							>
								<label class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
									<span class="lqd-input-label-txt">{{ __('Elements (optional)') }}</span>
									<span class="font-medium text-heading-foreground">
										{{ __('Define up to 4 reusable elements with images or a video. Use @element_name in your prompt.') }}
									</span>
								</label>

								<div class="space-y-3">
									<template x-for="(el, eIdx) in elements" :key="eIdx">
										<div class="border border-foreground/10 rounded-lg p-4 bg-background/50 space-y-3">
											<div class="flex items-start justify-between mb-2">
												<span class="text-sm font-medium text-foreground/80">
													{{ __('Element') }} <span x-text="eIdx + 1"></span>
												</span>
												<button
													type="button"
													@click="removeElement(eIdx)"
													:disabled="elements.length <= 1"
													class="text-red-500 hover:text-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
												>
													<x-tabler-trash class="size-4" />
												</button>
											</div>

											<div class="space-y-3">
												<div>
													<label class="block text-xs font-medium text-label mb-2">{{ __('Element Name') }}</label>
													<x-forms.input
														type="text"
														x-bind:name="'kling_elements[' + eIdx + '][name]'"
														placeholder="{{ __('Enter element name') }}"
														x-model="el.name"
														label=""
													/>
												</div>

												<div>
													<label class="block text-xs font-medium text-label mb-2">
														{{ __('Element Description') }}
														<span x-show="!!(el.name && el.name.trim().length)" class="text-red-500" aria-hidden="true">*</span>
													</label>
													<x-forms.input
														type="textarea"
														x-bind:name="'kling_elements[' + eIdx + '][description]'"
														rows="2"
														placeholder="{{ __('Enter element description') }}"
														x-model="el.description"
														x-bind:required="!!(el.name && el.name.trim().length)"
														label=""
													/>
												</div>

												<div>
													<label class="block text-xs font-medium text-label mb-2">
														{{ __('Element Media') }}
														<span x-show="!!(el.name && el.name.trim().length)" class="text-red-500" aria-hidden="true">*</span>
													</label>
													<label
														class="lqd-filepicker-label flex min-h-24 w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
														x-bind:for="'kling_elements_media_' + eIdx"
														@drop.prevent="dropHandler($event, 'kling_elements_media_' + eIdx)"
														@dragover.prevent
													>
														<div class="flex flex-col items-center justify-center py-3">
															<x-tabler-cloud-upload class="mb-1 size-7" stroke-width="1.5" />
															<p class="mb-0 text-2xs">
																<span x-text="el.media_name || '{{ __('Click to upload images or video') }}'"></span>
															</p>
															<p class="mb-0 mt-0.5 text-[10px] text-foreground/60">
																{{ __('Images: 2–4 JPG/PNG (max 10MB each) or 1 MP4/MOV (max 50MB)') }}
															</p>
														</div>
														<input
															class="hidden"
															type="file"
															accept="image/*,video/*"
															multiple
															x-bind:id="'kling_elements_media_' + eIdx"
															x-bind:name="'kling_elements_media[' + eIdx + '][]'"
															x-bind:required="!!(el.name && el.name.trim().length)"
															@change="
																const input = $event.target;
														if (input.files && input.files.length) {
															const allFiles = Array.from(input.files);
															const imageFiles = allFiles.filter(f => (f.type || '').startsWith('image/'));
															const videoFiles = allFiles.filter(f => (f.type || '').startsWith('video/'));

															// Mixed types not allowed
															if (imageFiles.length && videoFiles.length) {
																toastr.error('Please select either images only or a single video for an element.');
																input.value = '';
																el.media_name = '';
																return;
															}

															// Video case: allow only one
															if (videoFiles.length) {
																if (videoFiles.length > 1) {
																	toastr.error('Only one video is allowed for an element.');
																	input.value = '';
																	el.media_name = '';
																	return;
																}
																// Ensure only the single video remains in the FileList
																const dt = new DataTransfer();
																dt.items.add(videoFiles[0]);
																input.files = dt.files;
																el.media_name = videoFiles[0].name;
															} else {
															// Image case: require 2–4 images
																if (imageFiles.length < 2) {
																	toastr.error('Please select at least 2 images for an element.');
																	input.value = '';
																	el.media_name = '';
																	return;
																}
																if (imageFiles.length > 4) {
																toastr.error('You can select at most 4 images for an element.');
																}
																const dt = new DataTransfer();
															// Keep at most first 4 images so backend sees 2–4 URLs
															imageFiles.slice(0, 4).forEach(f => dt.items.add(f));
																input.files = dt.files;
															el.media_name = Array.from(input.files).map(f => f.name).join(', ');
															}

															if (typeof handleFileSelect === 'function') {
																handleFileSelect('kling_elements_media_' + eIdx);
															}
														} else {
															el.media_name = '';
														}
															"
														/>
													</label>
												</div>
											</div>
										</div>
									</template>
								</div>

								<button
									type="button"
									@click="addElement()"
									class="mt-3 w-full py-2 px-4 border-2 border-dashed border-foreground/20 rounded-lg text-sm text-foreground/60 hover:border-foreground/40 hover:text-foreground/80 transition-colors"
									x-show="elements.length < maxElements"
								>
									+ {{ __('Add Element') }}
								</button>
							</div>
						</div>
					</template>

					{{-- Frames Input --}}
					<template x-if="input.type === 'frames'">
						<div
							x-data="{
								frames: formValues[input.name] || [{ frame_key: 'frame0', image: null }],
								init() {
									// Ensure we have frame0 and frame1 available
									if (this.frames.length === 0) {
										this.frames = [{ frame_key: 'frame0', image: null }];
									}
									// Ensure frame keys are correct
									this.frames.forEach((frame, index) => {
										frame.frame_key = index === 0 ? 'frame0' : 'frame1';
									});
									// Limit to 2 frames max
									if (this.frames.length > 2) {
										this.frames = this.frames.slice(0, 2);
									}
									this.updateFormValues();
								},
								addFrame() {
									// Only allow frame0 and frame1
									if (this.frames.length < 2) {
										const nextKey = this.frames.length === 0 ? 'frame0' : 'frame1';
										this.frames.push({ frame_key: nextKey, image: null });
										this.updateFormValues();
									}
								},
								removeFrame(index) {
									// Allow removing if we have more than 1 frame
									if (this.frames.length > 1) {
										this.frames.splice(index, 1);
										// Reassign frame keys after removal
										this.frames.forEach((frame, idx) => {
											frame.frame_key = idx === 0 ? 'frame0' : 'frame1';
										});
										this.updateFormValues();
									}
								},
								updateFormValues() {
									formValues[input.name] = this.frames;
									// Force reactivity update for duration options
									this.$nextTick(() => {
										// Trigger a reactive update
										formValues[input.name] = [...this.frames];
									});
								},
								handleFileSelect(event, frameIndex) {
									const file = event.target.files[0];
									if (file) {
										this.frames[frameIndex].image = file;
										this.updateFormValues();
									}
								},
								handleFileDrop(event, frameIndex) {
									const file = event.dataTransfer.files[0];
									if (file && file.type.startsWith('image/')) {
										// Create a DataTransfer object to set the file input
										const dataTransfer = new DataTransfer();
										dataTransfer.items.add(file);
										const inputElement = document.getElementById('frame_' + input.name + '_' + frameIndex);
										if (inputElement) {
											inputElement.files = dataTransfer.files;
											this.frames[frameIndex].image = file;
											this.updateFormValues();
										}
									}
								},
								canAddFrame() {
									return this.frames.length < 2;
								}
							}"
						>
							<label class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
								<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
								<template x-if="input.tooltip">
									<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
										<span class="lqd-tooltip-icon opacity-40">
											<x-tabler-info-circle-filled class="size-4" />
										</span>
										<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
									</span>
								</template>
							</label>
							
							<div class="space-y-4">
								<!-- Frames List -->
								<div class="space-y-3">
									<template x-for="(frame, index) in frames" :key="index">
										<div class="border border-foreground/10 rounded-lg p-4 bg-background/50">
											<div class="flex items-start justify-between mb-3">
												<span class="text-sm font-medium text-foreground/80">
													<span x-text="'Frame ' + (index + 1)"></span>
												</span>
												<button 
													type="button"
													@click="removeFrame(index)"
													x-bind:disabled="frames.length <= 1"
													class="text-red-500 hover:text-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
													title="Remove frame (minimum 1 frame required)"
												>
													<x-tabler-trash class="size-4" />
												</button>
											</div>
											
											<!-- Image Upload -->
											<div>
												<label
													class="lqd-filepicker-label flex min-h-24 w-full cursor-pointer flex-col items-center justify-center rounded-card border-2 border-dashed border-foreground/10 bg-background text-center transition-colors hover:bg-background/80"
													x-bind:for="'frame_' + input.name + '_' + index"
													@drop.prevent="handleFileDrop($event, index)"
													@dragover.prevent
												>
													<div class="flex flex-col items-center justify-center py-4">
														<x-tabler-cloud-upload class="mb-2 size-8" stroke-width="1.5" />
														<p class="mb-0 text-xs font-semibold">
															<span x-show="!frame.image">{{ __('Drop image here or browse') }}</span>
															<span x-show="frame.image" x-text="frame.image.name || 'Image selected'"></span>
														</p>
													</div>
													<input
														class="hidden"
														x-bind:id="'frame_' + input.name + '_' + index"
														x-bind:name="'luma_frames[' + index + '][image]'"
														type="file"
														accept="image/*"
														@change="handleFileSelect($event, index)"
													/>
												</label>
												<input type="hidden" x-bind:name="'luma_frames[' + index + '][frame_key]'" x-bind:value="frame.frame_key">
											</div>
										</div>
									</template>
								</div>
								
								<!-- Add Frame Button -->
								<button
									type="button"
									@click="addFrame()"
									x-bind:disabled="!canAddFrame()"
									x-bind:class="canAddFrame() ? 'w-full py-2 px-4 border-2 border-dashed border-foreground/20 rounded-lg text-sm text-foreground/60 hover:border-foreground/40 hover:text-foreground/80 transition-colors' : 'w-full py-2 px-4 border-2 border-dashed border-foreground/10 rounded-lg text-sm text-foreground/40 cursor-not-allowed opacity-50'"
								>
									<span x-show="canAddFrame()">+ Add Frame 2</span>
									<span x-show="!canAddFrame()">Maximum 2 frames (Frame 1 and Frame 2)</span>
								</button>
							</div>
						</div>
					</template>
				</div>
			</template>
		</div>

		{{-- Luma Labs: exact add-on credits (see AiVideoProController::LUMA_LABS_AI_AUDIO_EXTRA_VIDEO_CREDITS) --}}
		<p
			class="mt-2 text-2xs font-medium text-heading-foreground"
			x-show="selectedAction === 'luma-labs' && String(formValues.luma_labs_audio || '0') === '1'"
			x-cloak
		>
			{{ __('AI audio enabled:') }}
			<strong class="tabular-nums" x-text="' +' + (lumaLabsAudioExtraCredits || 0) + ' {{ __('video credits') }}'"></strong>
			{{ __('on top of the model price.') }}
		</p>

		{{-- Advanced Options Section --}}
		<div
			x-show="hasAdvancedInputs()"
			x-cloak
			x-data="{ showAdvanced: false }"
			class="mt-4"
		>
			<x-button
				class="flex w-full items-center justify-between gap-7 py-3 text-2xs"
				type="button"
				variant="link"
				@click="showAdvanced = !showAdvanced"
			>
				<span class="h-px grow bg-current opacity-10"></span>
				<span class="flex items-center gap-3">
					{{ __('Advanced Options') }}
					<x-tabler-chevron-down class="size-4 transition"/>
				</span>
				<span class="h-px grow bg-current opacity-10"></span>
			</x-button>

			<div class="pt-5 grid grid-cols-1 md:grid-cols-2 gap-4" x-show="showAdvanced" x-cloak>
				<template x-for="(input, index) in advancedInputs" :key="'adv-' + index">
					<div x-show="shouldShowInput(input)" :class="(input.type === 'textarea' || input.type === 'file') ? 'md:col-span-2' : ''">
						{{-- Textarea Input --}}
						<template x-if="input.type === 'textarea'">
							<div>
								<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
									<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
									<template x-if="input.tooltip">
										<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
											<span class="lqd-tooltip-icon opacity-40">
												<x-tabler-info-circle-filled class="size-4" />
											</span>
											<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
										</span>
									</template>
								</label>
								<x-forms.input
									::id="input.name"
									::name="input.name"
									type="textarea"
									size="lg"
									::rows="input.rows || 3"
									::placeholder="input.placeholder"
									::required="input.required"
									x-model="formValues[input.name]"
									label=""
								/>
							</div>
						</template>

						{{-- Number Input --}}
						<template x-if="input.type === 'number'">
							<div>
								<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
									<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
									<template x-if="input.tooltip">
										<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
											<span class="lqd-tooltip-icon opacity-40">
												<x-tabler-info-circle-filled class="size-4" />
											</span>
											<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
										</span>
									</template>
								</label>
								<x-forms.input
									::id="input.name"
									::name="input.name"
									type="number"
									size="lg"
									::min="input.min"
									::max="input.max"
									::step="input.step"
									::placeholder="input.placeholder"
									::required="input.required"
									x-model="formValues[input.name]"
									label=""
								/>
							</div>
						</template>

						{{-- Checkbox Input --}}
						<template x-if="input.type === 'checkbox'">
							<div class="flex w-full items-center justify-between rounded-md border p-3">
								<div class="flex gap-3">
									<span class="text-xs font-medium text-heading-foreground" x-text="input.label"></span>
									@include('ai-video-pro::partials.required-field-badge')
									<template x-if="input.tooltip">
										<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
											<span class="lqd-tooltip-icon opacity-40">
												<x-tabler-info-circle-filled class="size-4" />
											</span>
											<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
										</span>
									</template>
								</div>
								<x-forms.input
									class="!bg-foreground/30 checked:!bg-primary checked:!border-primary dark:checked:!bg-primary dark:checked:!border-primary"
									type="checkbox"
									::name="input.name"
									switcher
									::checked="input.default"
									x-model="formValues[input.name]"
								/>
							</div>
						</template>

						{{-- Select Input --}}
						<template x-if="input.type === 'select'">
							<div>
								<label :for="input.name" class="lqd-input-label flex cursor-pointer items-center gap-2 text-2xs font-medium leading-none text-label mb-3">
									<span class="lqd-input-label-txt" x-text="input.label"></span>
								@include('ai-video-pro::partials.required-field-badge')
									<template x-if="input.tooltip">
										<span class="lqd-tooltip-container group relative inline-flex cursor-default before:absolute before:-start-1.5 before:-top-1.5 before:h-7 before:w-7 [&:hover>.lqd-tooltip-content]:visible [&:hover>.lqd-tooltip-content]:translate-y-0 [&:hover>.lqd-tooltip-content]:opacity-100">
											<span class="lqd-tooltip-icon opacity-40">
												<x-tabler-info-circle-filled class="size-4" />
											</span>
											<span class="lqd-tooltip-content min-w-64 invisible absolute start-1/2 z-50 mb-3 -translate-x-1/2 bottom-full translate-y-1 rounded-xl bg-background/80 px-4 py-3 text-center text-xs leading-normal text-foreground opacity-0 shadow-lg shadow-black/5 backdrop-blur-sm backdrop-saturate-150 transition-all before:absolute before:inset-x-0 before:h-3 before:-top-3" x-text="input.tooltip"></span>
										</span>
									</template>
								</label>
								<x-forms.input
									::id="input.name"
									::name="input.name"
									type="select"
									size="lg"
									::required="input.required"
									x-model="formValues[input.name]"
									label=""
								>
									<template x-for="option in input.options" :key="option.value">
										<option
											:value="option.value"
											x-text="option.label"
											:selected="option.value === input.default"
										></option>
									</template>
								</x-forms.input>
							</div>
						</template>
					</div>
				</template>
			</div>
		</div>


		{{-- Submit Button --}}
		@if (\App\Helpers\Classes\Helper::appIsDemo())
			<x-button
				class="openai_generator_button mt-4 w-full"
				onclick="toastr.info('This feature is disabled in the demo version.')"
				size="lg"
				type="button"
				x-show="selectedAction && selectedFeature"
			>
				{{ __('Generate') }}
				<x-tabler-arrow-right class="size-5" />
			</x-button>
		@else
			<x-button
				class="openai_generator_button mt-4 w-full"
				size="lg"
				type="submit"
				x-show="selectedAction && selectedFeature"
				::disabled="(selectedAction === 'kling-motion-control' && (klingMotionRefVideoValidating || klingMotionRefVideoError || klingMotionRefVideoDuration == null))
					|| ((selectedAction === 'kling-ai-avatar' || selectedAction === 'infinitalk') && (klingAudioValidating || klingAudioError || klingAudioDuration == null))"
			>
				{{ __('Generate') }}
				<x-tabler-arrow-right class="size-5" />
			</x-button>
		@endif

	</form>
	@include('panel.user.openai_chat.components.prompt_library_modal')
	</div>
</x-card>
