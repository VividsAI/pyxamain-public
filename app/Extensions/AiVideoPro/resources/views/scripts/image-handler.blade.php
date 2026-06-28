<script>
	function notifyFilePickerSelection(id, input) {
		const files = input?.files ? Array.from(input.files) : [];
		const fileName = formatSelectedFileNames(input, files);
		document.dispatchEvent(new CustomEvent('ai-video-pro-file-selected', {
			detail: { id, fileName, files },
		}));
	}

	function setFilePickerHasFileState(id, hasFile) {
		const input = $('#' + id)[0];
		if (!input) return;
		const label = $(input).closest('label.lqd-filepicker-label');
		if (!label.length) return;
		label.toggleClass('has-file', !!hasFile);
	}

	function allowsMultipleFileInput(input) {
		return input && (input.multiple || String(input.id || '').startsWith('kling_elements_media_'));
	}

	function getMaxFileCount(input) {
		const max = parseInt(input?.dataset?.maxCount || '3', 10);
		return Number.isFinite(max) && max > 0 ? max : 3;
	}

	function trimFilesToLimit(input, files) {
		const dataTransfer = new DataTransfer();
		const maxCount = getMaxFileCount(input);
		const list = Array.from(files || []).slice(0, maxCount);
		list.forEach((file) => dataTransfer.items.add(file));
		input.files = dataTransfer.files;
		return list;
	}

	function formatSelectedFileNames(input, files) {
		const list = Array.from(files || []);
		if (!list.length) return '';
		if (allowsMultipleFileInput(input)) {
			return list.map((file) => file.name).join(', ');
		}
		return list[0].name;
	}

	function clearSelectedFile(id, ev) {
		if (ev) {
			ev.preventDefault();
			ev.stopPropagation();
		}
		const input = $('#' + id)[0];
		if (!input) return;
		input.value = '';
		delete input.dataset.selectedVideoUrl;
		delete input.dataset.selectedVideoDuration;
		const form = input.form || input.closest('form');
		if (form && input.name === 'kling26_video') {
			form.querySelectorAll('input[name="kling26_video_url"], input[name="kling26_video_known_duration"]').forEach((el) => el.remove());
		}
		if (form && input.name === 'happyhorse_video') {
			form.querySelectorAll('input[name="happyhorse_video_url"], input[name="happyhorse_video_known_duration"]').forEach((el) => el.remove());
		}
		setFilePickerHasFileState(id, false);
		notifyFilePickerSelection(id, input);
		// Trigger change so Alpine model-specific validation clears too (audio, ref video, etc.)
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function dropHandler(ev, id) {
		ev.preventDefault();
		const input = $('#' + id)[0];
		if (!input) return;
		const files = ev.dataTransfer.files;

		if (!allowsMultipleFileInput(input)) {
			if (files.length > 1) {
				toastr.warning('{{ __("Please select only one file") }}');
				return;
			}
			const dataTransfer = new DataTransfer();
			dataTransfer.items.add(files[0]);
			input.files = dataTransfer.files;
		} else {
			const kept = trimFilesToLimit(input, files);
			if (files.length > kept.length) {
				toastr.warning('{{ __("Maximum number of files reached.") }}');
			}
		}

		if (typeof resizeImage === 'function') {
			resizeImage();
		}

		const fileName = formatSelectedFileNames(input, input.files);
		setFilePickerHasFileState(id, !!fileName);
		notifyFilePickerSelection(id, input);
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function dragOverHandler(ev) {
		ev.preventDefault();
	}

	function handleFileSelect(id) {
		const input = $('#' + id)[0];
		if (!input) return;
		const files = input.files;

		if (!allowsMultipleFileInput(input)) {
			if (files.length > 1) {
				toastr.warning('{{ __("Please select only one file") }}');
				const dataTransfer = new DataTransfer();
				dataTransfer.items.add(files[0]);
				input.files = dataTransfer.files;
			}
		} else if (files.length > getMaxFileCount(input)) {
			toastr.warning('{{ __("Maximum number of files reached.") }}');
			trimFilesToLimit(input, files);
		}

		const fileName = formatSelectedFileNames(input, input.files);
		setFilePickerHasFileState(id, !!fileName);
		notifyFilePickerSelection(id, input);
	}
</script>
