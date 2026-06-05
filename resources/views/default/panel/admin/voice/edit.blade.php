@extends('panel.layout.settings', ['disable_tblr' => true])
@section('title', __($title))
@section('titlebar_actions', '')

@section('settings')
    <form
        id="voice-clone-form"
        class="group/form flex flex-wrap justify-between gap-y-5"
        action="{{ $action }}"
        method="POST"
        enctype="multipart/form-data"
        @if (!$item?->id && !$app_is_demo)
            onsubmit="return voiceCloneFormSubmit(event)"
        @endif
    >
        @csrf
        @method($method)

        <x-alert>
            <p>
                @lang('The cloned voice will appear in the list of voices available on AI Voiceover')
            </p>
        </x-alert>

        @if ($errors->has('file'))
            <x-alert
                class="w-full"
                variant="danger"
            >
                <p>{{ $errors->first('file') }}</p>
            </x-alert>
        @endif

        @if (!$item?->id)
            <x-alert
                id="voice-clone-processing-alert"
                class="hidden w-full group-[.lqd-form-submitting]/form:flex"
                variant="info"
            >
                <p class="flex items-center gap-2">
                    <x-tabler-refresh class="size-4 shrink-0 animate-spin" />
                    <span id="voice-clone-processing-message">
                        {{ __('Cloning your voice. This may take up to a few minutes for video files — please do not close this page.') }}
                    </span>
                </p>
            </x-alert>
        @endif

        <x-forms.input
            class:container="w-full md:w-[48%]"
            id="name"
            name="name"
            size="lg"
            label="{{ __('Name') }}"
            value="{{ old('name', $item?->name) }}"
            required
        >
            @error('name')
                <p class="mt-3 text-red-500">
                    {{ $message }}
                </p>
            @enderror
        </x-forms.input>

        @php
            $statusValue = (string) old('status', $item?->exists ? (int) $item->status : 1);
        @endphp
        <x-forms.input
            class:container="w-full md:w-[48%]"
            id="status"
            label="{{ __('Status') }}"
            name="status"
            size="lg"
            type="select"
        >
            <option
                @selected($statusValue === '1')
                value="1"
            >
                {{ __('Active') }}
            </option>
            <option
                @selected($statusValue === '0')
                value="0"
            >
                {{ __('Passive') }}
            </option>
        </x-forms.input>

        @if (!$item?->id)
            <x-forms.input
                class:container="w-full"
                id="file"
                label="{{ __('File') }}"
                type="file"
                name="file"
                size="lg"
                required
                accept=".mp3,.wav,.ogg,.flac,.webm,.mp4,.m4a,audio/*,video/mp4"
            >
                <p class="mt-2 text-2xs leading-relaxed text-heading-foreground/60">
                    @lang('Allowed formats: MP3, WAV, OGG, FLAC, WEBM, MP4, M4A. Maximum file size: 50 MB. Audio or short video samples work best for voice cloning.')
                </p>
                @error('file')
                    <p class="mt-3 text-red-500">
                        {{ $message }}
                    </p>
                @enderror
            </x-forms.input>
        @endif

        <x-button
            id="voice-clone-submit"
            class="w-full"
            size="lg"
            type="{{ $app_is_demo ? 'button' : 'submit' }}"
            onclick="{{ $app_is_demo ? 'return toastr.info(\'This feature is disabled in Demo version.\')' : '' }}"
        >
            <span class="hidden items-center justify-center gap-2 group-[.lqd-form-submitting]:inline-flex">
                <x-tabler-refresh class="size-4 animate-spin" />
                {{ __('Cloning voice...') }}
            </span>
            <span class="group-[.lqd-form-submitting]:hidden">
                {{ __('Add voice') }}
            </span>
        </x-button>
    </form>
@endsection

@if (!$item?->id && !$app_is_demo)
    @push('script')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.getElementById('voice-clone-form');
                const submitBtn = document.getElementById('voice-clone-submit');

                form?.classList.remove('lqd-form-submitting');
                submitBtn?.classList.remove('lqd-form-submitting');
                if (submitBtn) {
                    submitBtn.disabled = false;
                }

                if (typeof Alpine !== 'undefined' && Alpine.store('appLoadingIndicator')) {
                    Alpine.store('appLoadingIndicator').hide();
                }
            });

            function voiceCloneFormSubmit(ev) {
                const form = ev.target;
                const submitBtn = document.getElementById('voice-clone-submit');
                const fileInput = form.querySelector('[name="file"]');
                const nameInput = form.querySelector('[name="name"]');
                const messageEl = document.getElementById('voice-clone-processing-message');

                const hasName = Boolean(nameInput?.value?.trim());
                const hasFile = Boolean(fileInput?.files?.length);

                if (!hasName || !hasFile) {
                    return true;
                }

                if (submitBtn?.classList.contains('lqd-form-submitting')) {
                    return false;
                }

                const file = fileInput.files[0];
                const ext = file.name.split('.').pop()?.toLowerCase() || '';
                const isVideo = ['mp4', 'webm', 'mov', 'm4v'].includes(ext);

                if (messageEl) {
                    messageEl.textContent = isVideo
                        ? @json(__('Uploading and cloning from video. This can take several minutes — please keep this page open.'))
                        : @json(__('Cloning your voice. This may take up to a minute — please do not close this page.'));
                }

                form.classList.add('lqd-form-submitting');
                submitBtn?.classList.add('lqd-form-submitting');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }

                if (typeof Alpine !== 'undefined' && Alpine.store('appLoadingIndicator')) {
                    Alpine.store('appLoadingIndicator').show();
                }

                return true;
            }
        </script>
    @endpush
@endif
