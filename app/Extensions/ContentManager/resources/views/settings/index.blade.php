@extends('panel.layout.settings', ['layout' => 'wide'])
@section('title', __('Content Manager Settings'))
@section('titlebar_actions', '')

@section('additional_css')
@endsection

@section('settings')
	@php
		$aiChatReadableTypes = 'png,jpg,jpeg,gif,webp,pdf,doc,docx,csv,xls,xlsx,txt,cpp,h';
	@endphp

	<form method="POST" action="{{ route('content-manager::settings.update') }}">
		@csrf

		<label class="form-check form-switch mb-5">
			<input
				class="form-check-input"
				id="content_manager_enabled"
				name="content_manager_enabled"
				type="checkbox"
				{{ setting('content_manager_enabled', '1') === '1' ? 'checked' : '' }}
			>
			<span class="form-check-label">{{ __('Enable Content Manager') }}</span>
		</label>

		<x-forms.input
			class="mb-5"
			id="media_max_files"
			size="lg"
			type="text"
			name="media_max_files"
			label="{{ __('Max File Count') }}"
			placeholder="{{ __('Enter the maximum number of files allowed') }}"
			tooltip="{{ __('This setting controls the maximum number of files that can be uploaded at once.') }}"
			value="{{ setting('media_max_files', 5) }}"
			required
		/>

		<x-forms.input
			class="mb-5"
			id="media_max_size"
			size="lg"
			type="text"
			name="media_max_size"
			label="{{ __('Max File Size (MB)') }}"
			placeholder="{{ __('Enter the maximum file size in MB') }}"
			tooltip="{{ __('This setting controls the maximum file size allowed for uploads.') }}"
			value="{{ setting('media_max_size', 25) }}"
			required
		/>

		<x-forms.input
			class="mb-5"
			id="media_allowed_types"
			size="lg"
			type="text"
			name="media_allowed_types"
			label="{{ __('Allowed File Types (comma-separated) for Non-Admin Users') }}"
			placeholder="{{ __('AI chat readable formats: :types', ['types' => $aiChatReadableTypes]) }}"
			tooltip="{{ __('Use comma-separated extensions without dots. For AI chat uploads, keep this list limited to: :types', ['types' => $aiChatReadableTypes]) }}"
			value="{{ setting('media_allowed_types', $aiChatReadableTypes) }}"
			required
		/>

		<p class="mb-5 text-2xs opacity-70">
			{{ __('AI chat can scan/read these file types: :types', ['types' => strtoupper(str_replace(',', ', ', $aiChatReadableTypes))]) }}
		</p>

		<p class="mb-5 text-2xs opacity-70">
			{{ __('Current per-upload limit for regular users: :max files, :size MB each.', ['max' => setting('media_max_files', 5), 'size' => setting('media_max_size', 25)]) }}
		</p>

		<button type="submit" class="btn btn-primary">{{ __('Save Configuration') }}</button>
	</form>
@endsection

@push('script')
@endpush
