<style>
	[x-cloak] { display: none !important; }
</style>

@if(\App\Helpers\Classes\MarketplaceHelper::isRegistered('content-manager') && setting('content_manager_enabled', '1') === '1')
	{{-- Include the Media Manager Modal Component --}}
	@livewire('media-manager-modal')
	{{-- Media Manager JavaScript --}}
	<script>
		// Make content manager availability global
		window.contentManagerEnabled = true;
		// Store selected media data globally
		window.selectedMediaData = new Map();
		window.mediaProxyFetchUrl = @json(route('dashboard.user.media-proxy.fetch'));

		function resolveMediaFetchUrl(url) {
			if (!url) {
				return url;
			}

			try {
				const target = new URL(url, window.location.origin);
				if (target.origin === window.location.origin) {
					return target.href;
				}
			} catch (error) {
				return url;
			}

			const separator = window.mediaProxyFetchUrl.includes('?') ? '&' : '?';
			return window.mediaProxyFetchUrl + separator + 'url=' + encodeURIComponent(url);
		}

		async function fetchMediaBlob(url) {
			const fetchUrl = resolveMediaFetchUrl(url);
			const response = await fetch(fetchUrl, {
				credentials: 'same-origin',
				headers: { 'Accept': '*/*' },
			});

			if (!response.ok) {
				throw new Error(`HTTP ${response.status}`);
			}

			return response.blob();
		}

		// Global media manager function
		window.openMediaManager = function(targetInput, fileTypes = ['all'], isMultiple = false) {
			if (targetInput) {
				window.currentFileInput = targetInput;
			} else {
				window.currentFileInput = null;
			}

			if (targetInput?.closest?.('[data-gemini-omni-character-upload]')) {
				window.dispatchEvent(new CustomEvent('gemini-omni-character-media-picker-open'));
			}

			const modalEl = document.getElementById('mediaManagerModal');
			if (modalEl) {
				document.body.appendChild(modalEl);
				modalEl.style.zIndex = '9999';
			}

			Livewire.dispatch('openMediaManager', {
				allowedTypes: fileTypes,
				isMultiple: isMultiple,
			});
			return false;
		};

		window.setContentManagerButtonLoading = function(loading) {
			const btn = document.getElementById('open-content-manager-btn');
			if (!btn) {
				return;
			}

			btn.disabled = loading;
			btn.classList.toggle('loading', loading);
			btn.setAttribute('aria-busy', loading ? 'true' : 'false');
		};

		window.isContentManagerModalVisible = function() {
			const modalEl = document.getElementById('mediaManagerModal');
			if (!modalEl) {
				return false;
			}

			if (typeof Alpine !== 'undefined' && typeof Alpine.$data === 'function') {
				const data = Alpine.$data(modalEl);
				if (data?.show) {
					return true;
				}
			}

			return window.getComputedStyle(modalEl).display !== 'none';
		};

		window.waitForContentManagerModal = function(onReady, maxWaitMs = 30000) {
			const startedAt = Date.now();

			const finish = () => {
				if (typeof onReady === 'function') {
					onReady();
				}
			};

			const check = () => {
				if (window.isContentManagerModalVisible()) {
					finish();
					return;
				}

				if (Date.now() - startedAt >= maxWaitMs) {
					finish();
					return;
				}

				requestAnimationFrame(check);
			};

			check();
		};

		window.openDocumentsContentManager = function() {
			const payload = { allowedTypes: ['all'], isMultiple: false };

			window.setContentManagerButtonLoading(true);
			window.waitForContentManagerModal(() => window.setContentManagerButtonLoading(false));

			const modalEl = document.getElementById('mediaManagerModal');
			if (modalEl && typeof Livewire !== 'undefined') {
				const wireId = modalEl.getAttribute('wire:id');
				if (wireId) {
					const wire = Livewire.find(wireId);
					if (wire && typeof wire.openModal === 'function') {
						wire.openModal(payload.allowedTypes, payload.isMultiple);
						return;
					}
				}

				const byName = Livewire.getByName('media-manager-modal');
				if (byName?.length && typeof byName[0].openModal === 'function') {
					byName[0].openModal(payload.allowedTypes, payload.isMultiple);
					return;
				}
			}

			if (typeof window.openMediaManager === 'function') {
				window.openMediaManager(null, payload.allowedTypes, payload.isMultiple);
				return;
			}

			if (typeof Livewire !== 'undefined') {
				Livewire.dispatch('openMediaManager', payload);
			}
		};

		// Auto-enhance all file inputs when DOM is ready
		document.addEventListener('DOMContentLoaded', function() {
			initializeMediaManagerForFileInputs();
			observeNewFileInputs();
		});

		// Initialize existing file inputs
		function initializeMediaManagerForFileInputs() {
			const fileInputs = document.querySelectorAll('input[type="file"]:not([data-media-manager-enabled])');
			fileInputs.forEach(function(input) {
				enhanceFileInputWithMediaManager(input);
			});
		}

		// Enhance a single file input
		function enhanceFileInputWithMediaManager(input) {
			// Skip if already enhanced or excluded (on input or ancestor)
			if (input.hasAttribute('data-media-manager-enabled') || input.hasAttribute('data-exclude-media-manager') || input.closest('[data-exclude-media-manager]')) {
				return;
			}
			// Skip video inputs in AI Video Pro form (static check, no Alpine timing)
			if (input.closest('[data-ai-video-pro-form]') && input.accept && String(input.accept).includes('video')) {
				return;
			}
			// Mark as enhanced
			input.setAttribute('data-media-manager-enabled', 'true');
			// Store original onclick if exists
			const originalOnClick = input.onclick;
			// Add click handler
			input.addEventListener('click', function(e) {
				e.preventDefault();
				e.stopPropagation();
				// Execute original onclick if it exists
				if (originalOnClick && typeof originalOnClick === 'function') {
					const result = originalOnClick.call(this, e);
					// If original onclick returns false, don't proceed
					if (result === false) {
						return false;
					}
				}
				// Store reference and open media manager
				window.currentFileInput = this;
				const allowedType = this.dataset.mediaType || this.accept;
				const isMultiple = this.multiple || this.hasAttribute('multiple') || this.dataset.multiple === 'true';

				let allowedTypes = [];
				const acceptLower = String(allowedType).toLowerCase();
				if (acceptLower.includes('image') || /\.(png|jpe?g|gif|webp|svg|bmp|avif|heic|heif)\b/.test(acceptLower)) {
					allowedTypes.push('image');
				}
				if (acceptLower.includes('video') || /\.(mp4|webm|avi|mov|mkv|m4v|mpeg|mpg)\b/.test(acceptLower)) {
					allowedTypes.push('video');
				}
				if (
					acceptLower.includes('audio')
					|| /\.(mp3|wav|ogg|flac|m4a|aac|opus|mpeg|mpga)\b/.test(acceptLower)
					|| acceptLower.includes('application')
					|| acceptLower.includes('file')
					|| /\.(pdf|docx?|xlsx?|pptx?|txt|csv|md|zip)\b/.test(acceptLower)
				) {
					allowedTypes.push('file');
				}
				if (allowedTypes.length === 0) allowedTypes = ['all'];
				window.openMediaManager(this, allowedTypes, isMultiple);
				return false;
			});
		}
		// Watch for dynamically added file inputs (defer so Alpine bindings are applied first)
		function observeNewFileInputs() {
			const observer = new MutationObserver(function(mutations) {
				const inputsToEnhance = [];
				mutations.forEach(function(mutation) {
					mutation.addedNodes.forEach(function(node) {
						if (node.nodeType === 1) {
							if (node.matches && node.matches('input[type="file"]')) {
								inputsToEnhance.push(node);
							}
							if (node.querySelectorAll) {
								node.querySelectorAll('input[type="file"]').forEach(function(input) {
									inputsToEnhance.push(input);
								});
							}
						}
					});
				});
				if (inputsToEnhance.length > 0) {
					setTimeout(function() {
						inputsToEnhance.forEach(enhanceFileInputWithMediaManager);
					}, 0);
				}
			});
			observer.observe(document.body, {
				childList: true,
				subtree: true
			});
		}

		// Handle media selection from the modal
		document.addEventListener('livewire:init', function() {
			Livewire.on('mediaSelected', function(eventData) {
				// Extract data from array if needed
				const data = Array.isArray(eventData) ? eventData[0] : eventData;
				if (window.currentFileInput && data && data.items) {
					// Convert items to array if it's an object
					let items = data.items;
					if (typeof items === 'object' && !Array.isArray(items)) {
						items = Object.values(items);
					}
					// Store the selected media data
					const inputKey = window.currentFileInput.name || 'default';
					window.selectedMediaData.set(inputKey, items);
					// Create File objects and update input.files
					const input = window.currentFileInput;
					cleanupClonedInputs(input);
					const buildMediaFileName = (item, index) => {
						if (item.filename) {
							return item.filename;
						}

						if (item.url) {
							try {
								const path = new URL(item.url, window.location.origin).pathname;
								const basename = path.split('/').filter(Boolean).pop();
								if (basename && basename.includes('.')) {
									return decodeURIComponent(basename);
								}
							} catch (error) {
								// Fall through to legacy naming.
							}
						}

						if (item.title && item.extension) {
							return `${item.title}.${item.extension}`;
						}

						return item.title || `file-${index}`;
					};

					Promise.all(
						items.map(async (item, index) => {
							try {
								const blob = await fetchMediaBlob(item.url);
								const fileName = buildMediaFileName(item, index);

								const file = new File([blob], fileName, {
									type: blob.type || (item.type === 'video' ? 'video/mp4' : ''),
									lastModified: Date.now()
								});

								return file;
							} catch (error) {
								console.error(`❌ Failed to load file from URL: ${item.url}`, error);
								if (window.toastr) {
									toastr.error('{{ __("Could not import media. The file may be unavailable or too large.") }}');
								}
								return null;
							}
						})
					).then((downloadedFiles) => {
						const files = downloadedFiles.filter(file => file instanceof File);
						if (files.length === 0) {
							return;
						}

						syncReferenceVideoMediaMetadata(input, items);

						// Set files on the original input
						const dataTransfer = new DataTransfer();
						files.forEach(file => dataTransfer.items.add(file));
						input.files = dataTransfer.files;

						// Fallback for environments where programmatic input.files assignment is blocked.
						if ((input.files?.length || 0) !== files.length) {
							createHiddenInputsForSelectedMedia(input, files);
						}

						// Trigger change and input events
						input.dispatchEvent(new Event('change', { bubbles: true }));
						input.dispatchEvent(new Event('input', { bubbles: true }));
					});

					// Dispatch custom event
					const event = new CustomEvent('mediaManagerSelection', {
						detail: {
							input: input,
							selectedItems: items,
							type: data.type
						}
					});
					input.dispatchEvent(event);

					// Clear reference
					window.currentFileInput = null;
				} else {
					console.warn('⚠️ Media selection event missing required data:', {
						hasCurrentInput: !!window.currentFileInput,
						hasData: !!data,
						hasItems: !!(data && data.items),
						dataStructure: data
					});
				}
			});
		});

		function syncReferenceVideoMediaMetadata(input, items) {
			if (!input || !items || !items.length) {
				return;
			}

			const firstItem = items[0];
			const mediaUrl = firstItem?.url || '';
			const mediaDuration = firstItem?.duration;

			if (mediaUrl) {
				input.dataset.selectedVideoUrl = mediaUrl;
			} else {
				delete input.dataset.selectedVideoUrl;
			}

			if (mediaDuration != null && mediaDuration !== '' && Number(mediaDuration) > 0) {
				input.dataset.selectedVideoDuration = String(mediaDuration);
			} else {
				delete input.dataset.selectedVideoDuration;
			}

			const form = input.form || input.closest('form');
			if (!form || input.name !== 'kling26_video') {
				return;
			}

			const ensureHidden = (name, value) => {
				let hidden = form.querySelector(`input[name="${name}"]`);
				if (!hidden) {
					hidden = document.createElement('input');
					hidden.type = 'hidden';
					hidden.name = name;
					form.appendChild(hidden);
				}
				hidden.value = value;
			};

			if (mediaUrl) {
				ensureHidden('kling26_video_url', mediaUrl);
			} else {
				form.querySelectorAll('input[name="kling26_video_url"]').forEach((el) => el.remove());
			}

			if (mediaDuration != null && mediaDuration !== '' && Number(mediaDuration) > 0) {
				ensureHidden('kling26_video_known_duration', String(mediaDuration));
			} else {
				form.querySelectorAll('input[name="kling26_video_known_duration"]').forEach((el) => el.remove());
			}
		}

		function cleanupClonedInputs(input) {
			// Remove existing _media_manager[] hidden inputs if any
			const existingHiddenInputs = input.parentNode.querySelectorAll(`input[name="${input.name}_media_manager[]"]`);
			existingHiddenInputs.forEach(hidden => hidden.remove());

			// Clean up previously injected file inputs
			const oldClones = input.form?.querySelectorAll(`input[type="file"][data-cloned="true"]`) || [];
			oldClones.forEach(el => el.remove());
		}

		// Create hidden cloned file inputs only as a compatibility fallback.
		function createHiddenInputsForSelectedMedia(input, files) {
			cleanupClonedInputs(input);
			files.forEach(file => {
				const fakeInput = document.createElement('input');
				fakeInput.type = 'file';
				fakeInput.name = input.name;
				fakeInput.setAttribute('data-cloned', 'true');
				fakeInput.style.display = 'none';

				const dt = new DataTransfer();
				dt.items.add(file);
				fakeInput.files = dt.files;

				if (input.form) {
					input.form.appendChild(fakeInput);
				} else {
					input.parentNode.appendChild(fakeInput);
				}
			});
		}

		// Add form submission handler to log what's being sent
		document.addEventListener('submit', function(e) {
			const form = e.target;
			const formData = new FormData(form);
			for (let [key, value] of formData.entries()) {
				if (value instanceof File) {
					// console.log(`  ${key}: [File] ${value.name} (${value.size} bytes)`);
				} else {
					// console.log(`  ${key}: ${value}`);
				}
			}

			// Check for media manager data
			const mediaManagerInputs = form.querySelectorAll('input[name*="_media_manager"]');
			if (mediaManagerInputs.length > 0) {
				mediaManagerInputs.forEach(input => {
					try {
						const data = JSON.parse(input.value);
						// console.log(`  ${input.name}:`, data);
					} catch (e) {
						// console.log(`  ${input.name}: ${input.value}`);
					}
				});
			}
		});
	</script>
@else
	{{-- Content manager not registered - use regular file inputs --}}
	<script>
		window.contentManagerEnabled = false;
		window.openMediaManager = function() {
			return true;
		};
		window.openDocumentsContentManager = function() {};
	</script>
@endif
