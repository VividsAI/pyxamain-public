<script>
	function setFilePickerHasFileState(id, hasFile) {
		const input = $('#' + id)[0];
		if (!input) return;
		const label = $(input).closest('label.lqd-filepicker-label');
		if (!label.length) return;
		label.toggleClass('has-file', !!hasFile);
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
		$('#' + id).closest('label').find(".file-name").text('');
		setFilePickerHasFileState(id, false);
		// Trigger change so Alpine model-specific validation clears too (audio, ref video, etc.)
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function dropHandler(ev, id) {
		ev.preventDefault();
		const input = $('#' + id)[0];
		if (!input) return;
		const files = ev.dataTransfer.files;

		// For generic file pickers, allow only single file.
		// Kling 3 Elements support multiple files, so skip this restriction for their inputs.
		if (!id.startsWith('kling_elements_media_')) {
			if (files.length > 1) {
				toastr.warning('{{ __("Please select only one file") }}');
				return;
			}
		}

		// Create a new FileList with only the first file
		const dataTransfer = new DataTransfer();
		if (id.startsWith('kling_elements_media_')) {
			// For Kling elements, keep all dropped files; Alpine handler will enforce limits.
			Array.from(files).forEach(f => dataTransfer.items.add(f));
		} else {
			dataTransfer.items.add(files[0]);
		}
		input.files = dataTransfer.files;

		if (typeof resizeImage === 'function') {
			resizeImage();
		}

		const fileName = files[0].name;
		$('#' + id).closest('label').find(".file-name").text(fileName);
		setFilePickerHasFileState(id, !!fileName);
		// Trigger change so Alpine/Kling audio validation runs when applicable
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}

	function dragOverHandler(ev) {
		ev.preventDefault();
	}

	function handleFileSelect(id) {
		const input = $('#' + id)[0];
		if (!input) return;
		const files = input.files;

		// For generic file pickers, allow only single file.
		// Kling 3 Elements can handle multiple files; Alpine logic enforces its own limits there.
		if (!id.startsWith('kling_elements_media_')) {
			if (files.length > 1) {
				toastr.warning('{{ __("Please select only one file") }}');
				// Reset to only first file
				const dataTransfer = new DataTransfer();
				dataTransfer.items.add(files[0]);
				input.files = dataTransfer.files;
			}
		}

		const fileName = files.length > 0
			? (id.startsWith('kling_elements_media_') ? Array.from(files).map(f => f.name).join(', ') : files[0].name)
			: '';
		$('#' + id).closest('label').find(".file-name").text(fileName);
		setFilePickerHasFileState(id, !!fileName);
	}
</script>
