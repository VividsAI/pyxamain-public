<?php

namespace App\Extensions\AiVideoPro\System\Http\Requests;

use App\Extensions\AiVideoPro\System\Services\ModelConfigurationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreAiVideoProRequest extends FormRequest
{
    protected array $models;

    public function authorize(): bool
    {
        return auth()->check();
    }

    protected function prepareForValidation(): void
    {
        // Convert checkbox values to boolean before validation
        $this->convertCheckboxesToBoolean();
    }

    /**
     * Keep legacy remove_watermark normalization for downstream handlers.
     */
    protected function passedValidation(): void
    {
        if ($this->has('remove_watermark')) {
            $value = $this->input('remove_watermark', '0');
            $this->merge([
                'remove_watermark' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    public function rules(): array
    {
        $this->models = ModelConfigurationService::getConfig();

        $action = $this->input('action');
        $subModel = $this->input('sub_model_value');
        $feature = $this->input('feature');

        $rules = [
            'action'          => 'required|string',
            'sub_model_value' => 'required|string',
            'feature'         => 'required|string',
        ];

        // Get feature config
        $featureConfig = $this->getFeatureConfig($action, $subModel, $feature);

        if ($featureConfig && isset($featureConfig['inputs'])) {
            $rules = array_merge($rules, $this->buildDynamicRules($featureConfig['inputs']));
        }

        // Advanced JSON passthrough fields for models that support structured inputs.
        $rules = array_merge($rules, [
            'multi_prompt_json' => 'nullable|json',
            'voice_ids_json'    => 'nullable|json',
            'elements_json'     => 'nullable|json',
        ]);

        return $rules;
    }

    private function isLumaLabsAudioEnabledRequest(): bool
    {
        $v = $this->input('luma_labs_audio', '0');

        return $v === true || $v === 1 || $v === '1';
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $action = (string) $this->input('action', '');
            $feature = (string) $this->input('feature', '');

            if ($action === 'luma-labs' && $this->isLumaLabsAudioEnabledRequest()) {
                $audioPrompt = trim((string) $this->input('luma_labs_audio_prompt', ''));
                if ($audioPrompt === '' && ! $validator->errors()->has('luma_labs_audio_prompt')) {
                    $validator->errors()->add(
                        'luma_labs_audio_prompt',
                        __('Audio description is required when AI audio is enabled. Include the language you want (e.g. “Urdu dialogue: …”).')
                    );
                }
            }

            if ($action === 'kling-3-video') {
                $this->validateKling3Shots($validator);
                $this->validateKlingElements($validator);
            }

            if ($action === 'happyhorse') {
                $this->validateHappyhorse($validator);
            }

            if ($action === 'wan-2-7') {
                $this->validateWan27($validator);
            }

            if ($action === 'gemini-omni') {
                $this->validateGeminiOmni($validator);
            }

            if ($action !== 'veo' || ! str_contains($feature, 'image-to-video') || str_contains($feature, 'reference-to-video')) {
                return;
            }

            $frameFields = [
                'first_frame_url' => __('Upload First Frame Image'),
                'last_frame_url'  => __('Upload Last Frame Image'),
            ];

            foreach ($frameFields as $field => $label) {
                $file = $this->file($field);
                if ($file instanceof UploadedFile) {
                    continue;
                }
                if ($validator->errors()->has($field)) {
                    continue;
                }
                $validator->errors()->add(
                    $field,
                    __(':label is required.', ['label' => $label])
                );
            }
        });
    }

    /**
     * HappyHorse: TTV/R2V require prompt; I2V requires image; R2V requires 1–9 reference images.
     */
    protected function validateHappyhorse(Validator $validator): void
    {
        $feature = (string) $this->input('feature', '');
        $isVideoEdit = str_contains($feature, 'video-edit');
        $isR2V = str_contains($feature, 'reference-to-video');
        $isI2V = str_contains($feature, 'image-to-video') && ! $isR2V && ! $isVideoEdit;

        if ($isVideoEdit) {
            $prompt = trim((string) $this->input('prompt', ''));
            if ($prompt === '' && ! $validator->errors()->has('prompt')) {
                $validator->errors()->add('prompt', __('Please describe the edit you want to apply.'));
            }

            $video = $this->file('happyhorse_video');
            if (! $video && ! $validator->errors()->has('happyhorse_video')) {
                $validator->errors()->add('happyhorse_video', __('Source video is required for HappyHorse Video Edit.'));
            } elseif ($video instanceof UploadedFile && ! $validator->errors()->has('happyhorse_video')) {
                $path = $video->getRealPath();
                if (! is_string($path) || $path === '' || ! is_readable($path)) {
                    $validator->errors()->add('happyhorse_video', __('Could not read the uploaded source video.'));
                } else {
                    $duration = getVideoDurationSeconds($path);
                    if ($duration === null || $duration <= 0) {
                        $validator->errors()->add('happyhorse_video', __('Could not detect source video duration. Please use MP4 or MOV.'));
                    } elseif ($duration < 3) {
                        $validator->errors()->add('happyhorse_video', __('Source video must be at least 3 seconds. Your file is :duration seconds.', [
                            'duration' => round($duration, 1),
                        ]));
                    } elseif ($duration > 60.5) {
                        $validator->errors()->add('happyhorse_video', __('Source video must not exceed 60 seconds. Your file is :duration seconds.', [
                            'duration' => round($duration, 1),
                        ]));
                    }
                }
            }

            $images = $this->file('happyhorse_edit_reference_image', []);
            $images = is_array($images) ? array_filter($images) : ($images ? [$images] : []);
            if (count($images) > 5 && ! $validator->errors()->has('happyhorse_edit_reference_image')) {
                $validator->errors()->add('happyhorse_edit_reference_image', __('You can upload at most 5 reference images.'));
            }

            $audioSetting = (string) $this->input('happyhorse_audio_setting', 'auto');
            if (! in_array($audioSetting, ['auto', 'origin'], true) && ! $validator->errors()->has('happyhorse_audio_setting')) {
                $validator->errors()->add('happyhorse_audio_setting', __('Audio setting must be auto or origin.'));
            }
        } elseif ($isR2V) {
            $prompt = trim((string) $this->input('prompt', ''));
            if ($prompt === '' && ! $validator->errors()->has('prompt')) {
                $validator->errors()->add('prompt', __('Please describe the video you want to generate.'));
            }

            $images = $this->file('happyhorse_reference_image', []);
            $images = is_array($images) ? array_filter($images) : ($images ? [$images] : []);
            $count = count($images);
            if ($count < 1 && ! $validator->errors()->has('happyhorse_reference_image')) {
                $validator->errors()->add('happyhorse_reference_image', __('At least one reference image is required.'));
            } elseif ($count > 9 && ! $validator->errors()->has('happyhorse_reference_image')) {
                $validator->errors()->add('happyhorse_reference_image', __('You can upload at most 9 reference images.'));
            }
        } elseif ($isI2V) {
            $image = $this->file('image_url');
            if (! $image && ! $validator->errors()->has('image_url')) {
                $validator->errors()->add('image_url', __('First frame image is required for HappyHorse Image to Video.'));
            }
        } else {
            $prompt = trim((string) $this->input('prompt', ''));
            if ($prompt === '' && ! $validator->errors()->has('prompt')) {
                $validator->errors()->add('prompt', __('Please describe the video you want to generate.'));
            }
        }

        if (! $isVideoEdit) {
            $duration = $this->input('happyhorse_duration');
            if ($duration !== null && $duration !== '') {
                if (! is_numeric($duration) || (int) $duration < 3 || (int) $duration > 15) {
                    if (! $validator->errors()->has('happyhorse_duration')) {
                        $validator->errors()->add('happyhorse_duration', __('Duration must be between 3 and 15 seconds.'));
                    }
                }
            }
        }

        $seed = $this->input('happyhorse_seed');
        if ($seed !== null && $seed !== '') {
            if (! is_numeric($seed) || (int) $seed < 0 || (int) $seed > 2147483647) {
                if (! $validator->errors()->has('happyhorse_seed')) {
                    $validator->errors()->add('happyhorse_seed', __('Seed must be an integer between 0 and 2147483647.'));
                }
            }
        }
    }

    /**
     * Wan 2.7: prompt required; TTV/I2V/R2V-specific duration, media, and options.
     */
    protected function validateWan27(Validator $validator): void
    {
        $feature = (string) $this->input('feature', '');
        $isVideoEdit = str_contains($feature, 'videoedit');
        $isI2V = str_contains($feature, 'image-to-video') && ! $isVideoEdit;
        $isR2V = str_contains($feature, '2-7-r2v');
        $maxDuration = $isR2V || $isVideoEdit ? 10 : 15;

        $prompt = trim((string) $this->input('prompt', ''));
        if (! $isVideoEdit && $prompt === '' && ! $validator->errors()->has('prompt')) {
            $validator->errors()->add('prompt', __('Please describe the video you want to generate.'));
        }
        if (mb_strlen($prompt) > 5000 && ! $validator->errors()->has('prompt')) {
            $validator->errors()->add('prompt', __('Prompt must not exceed 5,000 characters.'));
        }

        $duration = $this->input('wan27_duration');
        if ($duration !== null && $duration !== '') {
            if ($isVideoEdit) {
                $durationInt = (int) $duration;
                if (! is_numeric($duration) || ($durationInt !== 0 && ($durationInt < 2 || $durationInt > 10))) {
                    if (! $validator->errors()->has('wan27_duration')) {
                        $validator->errors()->add('wan27_duration', __('Duration must be 0 (full video) or between 2 and 10 seconds.'));
                    }
                }
            } elseif (! is_numeric($duration) || (int) $duration < 2 || (int) $duration > $maxDuration) {
                if (! $validator->errors()->has('wan27_duration')) {
                    $validator->errors()->add(
                        'wan27_duration',
                        $isR2V
                            ? __('Duration must be between 2 and 10 seconds.')
                            : __('Duration must be between 2 and 15 seconds.')
                    );
                }
            }
        }

        $negativePrompt = trim((string) $this->input('wan27_negative_prompt', ''));
        if (mb_strlen($negativePrompt) > 500 && ! $validator->errors()->has('wan27_negative_prompt')) {
            $validator->errors()->add('wan27_negative_prompt', __('Negative prompt must not exceed 500 characters.'));
        }

        if (! $isI2V) {
            $ratio = (string) $this->input('wan27_ratio', '16:9');
            if (! in_array($ratio, ['16:9', '9:16', '1:1', '4:3', '3:4'], true) && ! $validator->errors()->has('wan27_ratio')) {
                $validator->errors()->add('wan27_ratio', __('Invalid aspect ratio selected.'));
            }
        }

        $audioSetting = (string) $this->input('wan27_audio_setting', 'auto');
        if ($isVideoEdit && ! in_array($audioSetting, ['auto', 'origin'], true) && ! $validator->errors()->has('wan27_audio_setting')) {
            $validator->errors()->add('wan27_audio_setting', __('Audio setting must be auto or origin.'));
        }

        $resolution = (string) $this->input('wan27_resolution', '1080p');
        if ($isVideoEdit && ! in_array($resolution, ['720p', '1080p'], true) && ! $validator->errors()->has('wan27_resolution')) {
            $validator->errors()->add('wan27_resolution', __('Resolution must be 720p or 1080p.'));
        }

        $seed = $this->input('wan27_seed');
        if ($seed !== null && $seed !== '') {
            if (! is_numeric($seed) || (int) $seed < 0 || (int) $seed > 2147483647) {
                if (! $validator->errors()->has('wan27_seed')) {
                    $validator->errors()->add('wan27_seed', __('Seed must be an integer between 0 and 2147483647.'));
                }
            }
        }

        if ($isVideoEdit) {
            $this->validateWan27VideoEditFiles($validator);
        } elseif ($isR2V) {
            $this->validateWan27R2VFiles($validator);
        } elseif ($isI2V) {
            $this->validateWan27I2VFiles($validator);
        } else {
            $audio = $this->file('wan27_audio_url');
            if ($audio instanceof UploadedFile && ! $validator->errors()->has('wan27_audio_url')) {
                $allowedMimes = ['mpeg', 'mpg', 'mp3', 'wav', 'aac', 'm4a', 'mp4', 'ogg', 'oga'];
                $extension = strtolower($audio->getClientOriginalExtension() ?: $audio->guessExtension() ?: '');
                if ($extension !== '' && ! in_array($extension, $allowedMimes, true)) {
                    $validator->errors()->add('wan27_audio_url', __('Audio must be MPEG, WAV, X-WAV, AAC, MP4, or OGG format.'));
                }
                if ($audio->getSize() > 50 * 1024 * 1024) {
                    $validator->errors()->add('wan27_audio_url', __('Audio file must not exceed 50MB.'));
                }
            }
        }
    }

    protected function validateGeminiOmni(Validator $validator): void
    {
        $prompt = trim((string) $this->input('prompt', ''));
        if ($prompt === '' && ! $validator->errors()->has('prompt')) {
            $validator->errors()->add('prompt', __('Please describe the video you want to generate.'));
        } elseif (mb_strlen($prompt) > 20000 && ! $validator->errors()->has('prompt')) {
            $validator->errors()->add('prompt', __('Prompt must not exceed 20,000 characters.'));
        }

        $duration = (string) $this->input('gemini_omni_duration', '8');
        if (! in_array($duration, ['4', '6', '8', '10'], true) && ! $validator->errors()->has('gemini_omni_duration')) {
            $validator->errors()->add('gemini_omni_duration', __('Duration must be 4, 6, 8, or 10 seconds.'));
        }

        $resolution = strtolower((string) $this->input('gemini_omni_resolution', '720p'));
        if (! in_array($resolution, ['720p', '1080p', '4k'], true) && ! $validator->errors()->has('gemini_omni_resolution')) {
            $validator->errors()->add('gemini_omni_resolution', __('Resolution must be 720p, 1080p, or 4k.'));
        }

        $aspectRatio = (string) $this->input('gemini_omni_aspect_ratio', '16:9');
        if (! in_array($aspectRatio, ['16:9', '9:16'], true) && ! $validator->errors()->has('gemini_omni_aspect_ratio')) {
            $validator->errors()->add('gemini_omni_aspect_ratio', __('Aspect ratio must be 16:9 or 9:16.'));
        }

        $seed = $this->input('gemini_omni_seed');
        if ($seed !== null && $seed !== '') {
            if (! is_numeric($seed) || (int) $seed < 0 || (int) $seed > 2147483647) {
                if (! $validator->errors()->has('gemini_omni_seed')) {
                    $validator->errors()->add('gemini_omni_seed', __('Seed must be an integer between 0 and 2147483647.'));
                }
            }
        }

        $audioIds = $this->parseGeminiOmniIdLines($this->input('gemini_omni_audio_ids'));
        if (count($audioIds) > 3 && ! $validator->errors()->has('gemini_omni_audio_ids')) {
            $validator->errors()->add('gemini_omni_audio_ids', __('You can provide at most 3 audio IDs.'));
        }

        $characterIds = $this->parseGeminiOmniIdLines($this->input('gemini_omni_character_ids'));
        $images = $this->file('gemini_omni_image_urls', []);
        $images = is_array($images) ? array_values(array_filter($images)) : ($images ? [$images] : []);
        $video = $this->file('gemini_omni_video');
        $hasVideo = $video instanceof UploadedFile;
        $maxCharacters = $hasVideo ? 3 : 7;
        $usedSlots = count($images) + count($characterIds) + ($hasVideo ? 2 : 0);
        if (count($images) > 7 && ! $validator->errors()->has('gemini_omni_image_urls')) {
            $validator->errors()->add('gemini_omni_image_urls', __('You can upload at most 7 reference images.'));
        }
        if (count($characterIds) > $maxCharacters && ! $validator->errors()->has('gemini_omni_character_ids')) {
            $validator->errors()->add('gemini_omni_character_ids', __('Too many character IDs for the available image slots.'));
        }
        if ($usedSlots > 7 && ! $validator->errors()->has('gemini_omni_image_urls')) {
            $validator->errors()->add('gemini_omni_image_urls', __('Combined reference images, character IDs, and video exceed the 7 image slot limit.'));
        }

        foreach ($images as $idx => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['jpeg', 'jpg', 'png', 'webp'], true)) {
                $validator->errors()->add("gemini_omni_image_urls.{$idx}", __('Reference image must be JPEG, JPG, PNG, or WEBP format.'));
            }
            if ($file->getSize() > 20 * 1024 * 1024) {
                $validator->errors()->add("gemini_omni_image_urls.{$idx}", __('Reference image must not exceed 20MB.'));
            }
        }

        if ($video instanceof UploadedFile && ! $validator->errors()->has('gemini_omni_video')) {
            $extension = strtolower($video->getClientOriginalExtension() ?: $video->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['mp4', 'mov'], true)) {
                $validator->errors()->add('gemini_omni_video', __('Source video must be MP4 or MOV format.'));
            }
            if ($video->getSize() > 100 * 1024 * 1024) {
                $validator->errors()->add('gemini_omni_video', __('Source video must not exceed 100MB.'));
            } else {
                $path = $video->getRealPath();
                if (is_string($path) && $path !== '' && is_readable($path)) {
                    $sourceDuration = getVideoDurationSeconds($path);
                    if ($sourceDuration === null || $sourceDuration <= 0) {
                        $validator->errors()->add('gemini_omni_video', __('Could not detect source video duration. Please use MP4 or MOV.'));
                    } elseif ($sourceDuration > 30.5) {
                        $validator->errors()->add('gemini_omni_video', __('Source video must not exceed 30 seconds. Your file is :duration seconds.', [
                            'duration' => round($sourceDuration, 1),
                        ]));
                    }
                }
            }

            $start = (float) ($this->input('gemini_omni_video_start') ?? 0);
            $end = (float) ($this->input('gemini_omni_video_end') ?? 10);
            if ($end <= $start && ! $validator->errors()->has('gemini_omni_video_end')) {
                $validator->errors()->add('gemini_omni_video_end', __('Video end time must be greater than start time.'));
            } elseif (($end - $start) > 10.5 && ! $validator->errors()->has('gemini_omni_video_end')) {
                $validator->errors()->add('gemini_omni_video_end', __('Video clip duration must not exceed 10 seconds.'));
            }
        }
    }

    /**
     * @return array<int, string>
     */
    protected function parseGeminiOmniIdLines(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n|,/', (string) $value) ?: [];

        return array_values(array_filter(array_map('trim', $lines)));
    }

    protected function validateWan27VideoEditFiles(Validator $validator): void
    {
        $video = $this->file('wan27_video');
        if (! $video && ! $validator->errors()->has('wan27_video')) {
            $validator->errors()->add('wan27_video', __('Source video is required for Wan 2.7 Video Edit.'));
        } elseif ($video instanceof UploadedFile && ! $validator->errors()->has('wan27_video')) {
            $extension = strtolower($video->getClientOriginalExtension() ?: $video->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['mp4', 'mov'], true)) {
                $validator->errors()->add('wan27_video', __('Source video must be MP4 or MOV format.'));
            }
            if ($video->getSize() > 100 * 1024 * 1024) {
                $validator->errors()->add('wan27_video', __('Source video must not exceed 100MB.'));
            } else {
                $path = $video->getRealPath();
                if (! is_string($path) || $path === '' || ! is_readable($path)) {
                    $validator->errors()->add('wan27_video', __('Could not read the uploaded source video.'));
                } else {
                    $duration = getVideoDurationSeconds($path);
                    if ($duration === null || $duration <= 0) {
                        $validator->errors()->add('wan27_video', __('Could not detect source video duration. Please use MP4 or MOV.'));
                    } elseif ($duration < 2) {
                        $validator->errors()->add('wan27_video', __('Source video must be at least 2 seconds. Your file is :duration seconds.', [
                            'duration' => round($duration, 1),
                        ]));
                    } elseif ($duration > 10.5) {
                        $validator->errors()->add('wan27_video', __('Source video must not exceed 10 seconds. Your file is :duration seconds.', [
                            'duration' => round($duration, 1),
                        ]));
                    }
                }
            }
        }

        $referenceImage = $this->file('wan27_reference_image');
        if ($referenceImage instanceof UploadedFile && ! $validator->errors()->has('wan27_reference_image')) {
            $extension = strtolower($referenceImage->getClientOriginalExtension() ?: $referenceImage->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['jpeg', 'jpg', 'png', 'bmp', 'webp'], true)) {
                $validator->errors()->add('wan27_reference_image', __('Reference image must be JPEG, JPG, PNG, BMP, or WEBP format.'));
            }
            if ($referenceImage->getSize() > 30 * 1024 * 1024) {
                $validator->errors()->add('wan27_reference_image', __('Reference image must not exceed 30MB.'));
            }
        }
    }

    protected function validateWan27R2VFiles(Validator $validator): void
    {
        $images = $this->file('wan27_reference_image', []);
        $images = is_array($images) ? array_values(array_filter($images)) : ($images ? [$images] : []);

        $videos = $this->file('wan27_reference_video', []);
        $videos = is_array($videos) ? array_values(array_filter($videos)) : ($videos ? [$videos] : []);

        $totalRefs = count($images) + count($videos);
        if ($totalRefs < 1 && ! $validator->errors()->has('wan27_reference_image') && ! $validator->errors()->has('wan27_reference_video')) {
            $validator->errors()->add('wan27_reference_image', __('At least one reference image or reference video is required.'));
        } elseif ($totalRefs > 5 && ! $validator->errors()->has('wan27_reference_image')) {
            $validator->errors()->add('wan27_reference_image', __('Combined reference images and videos cannot exceed 5.'));
        }

        foreach ($images as $idx => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['jpeg', 'jpg', 'png', 'webp'], true)) {
                $validator->errors()->add("wan27_reference_image.{$idx}", __('Reference image must be JPEG, JPG, PNG, or WEBP format.'));
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                $validator->errors()->add("wan27_reference_image.{$idx}", __('Reference image must not exceed 10MB.'));
            }
        }

        foreach ($videos as $idx => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['mp4', 'mov', 'mkv'], true)) {
                $validator->errors()->add("wan27_reference_video.{$idx}", __('Reference video must be MP4, MOV, or MKV format.'));
            }
            if ($file->getSize() > 30 * 1024 * 1024) {
                $validator->errors()->add("wan27_reference_video.{$idx}", __('Reference video must not exceed 30MB.'));
            }
        }

        $firstFrame = $this->file('wan27_first_frame');
        if ($firstFrame instanceof UploadedFile && ! $validator->errors()->has('wan27_first_frame')) {
            $extension = strtolower($firstFrame->getClientOriginalExtension() ?: $firstFrame->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['jpeg', 'jpg', 'png', 'webp'], true)) {
                $validator->errors()->add('wan27_first_frame', __('First frame must be JPEG, JPG, PNG, or WEBP format.'));
            }
            if ($firstFrame->getSize() > 30 * 1024 * 1024) {
                $validator->errors()->add('wan27_first_frame', __('First frame image must not exceed 30MB.'));
            }
        }

        $voice = $this->file('wan27_reference_voice');
        if ($voice instanceof UploadedFile && ! $validator->errors()->has('wan27_reference_voice')) {
            $extension = strtolower($voice->getClientOriginalExtension() ?: $voice->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['wav', 'mp3'], true)) {
                $validator->errors()->add('wan27_reference_voice', __('Reference voice must be WAV or MP3 format.'));
            }
            if ($voice->getSize() > 15 * 1024 * 1024) {
                $validator->errors()->add('wan27_reference_voice', __('Reference voice must not exceed 15MB.'));
            } else {
                $path = $voice->getRealPath();
                if (is_string($path) && $path !== '' && is_readable($path)) {
                    $audioDuration = getAudioDurationSeconds($path);
                    if ($audioDuration === null || $audioDuration <= 0) {
                        $validator->errors()->add('wan27_reference_voice', __('Could not detect reference voice duration. Please use WAV or MP3.'));
                    } elseif ($audioDuration < 1 || $audioDuration > 10.5) {
                        $validator->errors()->add('wan27_reference_voice', __('Reference voice must be between 1 and 10 seconds. Your file is :duration seconds.', [
                            'duration' => round($audioDuration, 1),
                        ]));
                    }
                }
            }
        }
    }

    protected function validateWan27I2VFiles(Validator $validator): void
    {
        foreach (['wan27_first_frame_url', 'wan27_last_frame_url'] as $field) {
            $file = $this->file($field);
            if (! $file instanceof UploadedFile || $validator->errors()->has($field)) {
                continue;
            }
            $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['jpeg', 'jpg', 'png', 'webp'], true)) {
                $validator->errors()->add($field, __('Image must be JPEG, JPG, PNG, or WEBP format.'));
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                $validator->errors()->add($field, __('Image file must not exceed 10MB.'));
            }
        }

        $clip = $this->file('wan27_first_clip_url');
        if ($clip instanceof UploadedFile && ! $validator->errors()->has('wan27_first_clip_url')) {
            $extension = strtolower($clip->getClientOriginalExtension() ?: $clip->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, ['mp4', 'mov', 'mkv'], true)) {
                $validator->errors()->add('wan27_first_clip_url', __('Video clip must be MP4, MOV, or MKV format.'));
            }
            if ($clip->getSize() > 30 * 1024 * 1024) {
                $validator->errors()->add('wan27_first_clip_url', __('Video clip must not exceed 30MB.'));
            }
        }

        $audio = $this->file('wan27_driving_audio_url');
        if ($audio instanceof UploadedFile && ! $validator->errors()->has('wan27_driving_audio_url')) {
            $allowedMimes = ['mpeg', 'mpg', 'mp3', 'wav', 'aac', 'm4a', 'mp4', 'ogg', 'oga'];
            $extension = strtolower($audio->getClientOriginalExtension() ?: $audio->guessExtension() ?: '');
            if ($extension !== '' && ! in_array($extension, $allowedMimes, true)) {
                $validator->errors()->add('wan27_driving_audio_url', __('Audio must be MPEG, WAV, X-WAV, AAC, MP4, or OGG format.'));
            }
            if ($audio->getSize() > 50 * 1024 * 1024) {
                $validator->errors()->add('wan27_driving_audio_url', __('Audio file must not exceed 50MB.'));
            }
        }
    }

    /**
     * For Kling 3, at least one scene is required and every scene must have
     * a description and a positive duration.
     */
    protected function validateKling3Shots(Validator $validator): void
    {
        $shots = $this->input('kling3_shots', []);
        $shots = is_array($shots) ? $shots : [];

        if (empty($shots)) {
            $validator->errors()->add('kling3_shots', __('Please add at least one scene with a description and duration.'));

            return;
        }

        foreach ($shots as $idx => $shot) {
            $scene = trim((string) ($shot['Scene'] ?? ''));
            $duration = $shot['duration'] ?? null;

            if ($scene === '') {
                $validator->errors()->add("kling3_shots.{$idx}.Scene", __('Scene :number description is required.', ['number' => (int) $idx + 1]));
            }

            if (! is_numeric($duration) || (float) $duration <= 0) {
                $validator->errors()->add("kling3_shots.{$idx}.duration", __('Scene :number duration is required.', ['number' => (int) $idx + 1]));
            }
        }
    }

    /**
     * For Kling 3 elements, if any field of an element (name, description, or media)
     * is provided, then all three become required.
     */
    protected function validateKlingElements(Validator $validator): void
    {
        $elements = $this->input('kling_elements', []);
        if (! is_array($elements)) {
            return;
        }

        $mediaFiles = $this->file('kling_elements_media', []);
        $mediaFiles = is_array($mediaFiles) ? $mediaFiles : [];

        $indices = array_unique(array_merge(array_keys($elements), array_keys($mediaFiles)));

        foreach ($indices as $idx) {
            $name = trim((string) ($elements[$idx]['name'] ?? ''));
            $description = trim((string) ($elements[$idx]['description'] ?? ''));

            $files = $mediaFiles[$idx] ?? [];
            $files = is_array($files) ? $files : [$files];
            $hasMedia = false;
            foreach ($files as $file) {
                if ($file instanceof UploadedFile && $file->isValid()) {
                    $hasMedia = true;

                    break;
                }
            }

            $filledCount = ($name !== '' ? 1 : 0) + ($description !== '' ? 1 : 0) + ($hasMedia ? 1 : 0);

            // Either fully empty (skipped) or fully filled is allowed.
            if ($filledCount === 0 || $filledCount === 3) {
                continue;
            }

            if ($name === '') {
                $validator->errors()->add("kling_elements.{$idx}.name", __('Element name is required when other element fields are filled.'));
            }
            if ($description === '') {
                $validator->errors()->add("kling_elements.{$idx}.description", __('Element description is required when other element fields are filled.'));
            }
            if (! $hasMedia) {
                $validator->errors()->add("kling_elements_media.{$idx}", __('Element media is required when other element fields are filled.'));
            }
        }
    }

    public function validationData()
    {
        $data = parent::validationData();

        // Keep legacy select type consistency for in: validation.
        if (isset($data['sora_seconds'])) {
            $data['sora_seconds'] = (string) $data['sora_seconds'];
        }

        // Flatten nested file arrays
        foreach ($this->allFiles() as $key => $files) {
            if (is_array($files)) {
                $flatFiles = $this->flattenFileArray($files);
                if (! empty($flatFiles)) {
                    $data[$key] = $flatFiles;

                    // CRITICAL FIX: If the field name has [], also set it without []
                    // This handles configs that use "image_urls[]" as the field name
                    if (str_ends_with($key, '[]')) {
                        $baseKey = rtrim($key, '[]');
                        $data[$baseKey] = $flatFiles;
                    } else {
                        // Also set with [] suffix if it doesn't have one
                        $data[$key . '[]'] = $flatFiles;
                    }
                }
            }
        }

        return $data;
    }

    protected function flattenFileArray($array): array
    {
        $result = [];

        array_walk_recursive($array, static function ($item) use (&$result) {
            if ($item instanceof UploadedFile) {
                $result[] = $item;
            }
        });

        return $result;
    }

    protected function convertCheckboxesToBoolean(): void
    {
        $checkboxFields = [
            'generate_audio',
            'enhance_prompt',
            'auto_fix',
            'loop',
            'multi_shots',
            'sound',
            'keep_original_sound',
            'wan27_watermark',
        ];

        foreach ($checkboxFields as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);

                // Convert 'on', '1', 'true' to boolean true
                // Convert 'off', '0', 'false', null to boolean false
                $this->merge([
                    $field => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                ]);
            } else {
                // If checkbox is not present, it means it's unchecked
                $this->merge([
                    $field => false,
                ]);
            }
        }
    }

    protected function getFeatureConfig($action, $subModel, $feature): ?array
    {
        return $this->models[$action]['subModels'][$subModel]['features'][$feature] ?? null;
    }

    protected function buildDynamicRules(array $inputs): array
    {
        $rules = [];

        foreach ($inputs as $input) {
            $inputRules = [];
            $name = $input['name'];

            // Required or nullable
            $inputRules[] = ($input['required'] ?? false) ? 'required' : 'nullable';

            // Type-specific rules
            switch ($input['type']) {
                case 'text':
                case 'textarea':
                case 'gemini_omni_audio_picker':
                case 'gemini_omni_character_picker':
                    $inputRules[] = 'string';
                    if (isset($input['max'])) {
                        $inputRules[] = "max:{$input['max']}";
                    }

                    break;

                case 'number':
                case 'range':
                    $inputRules[] = 'numeric';
                    if (isset($input['min'])) {
                        $inputRules[] = "min:{$input['min']}";
                    }
                    if (isset($input['max'])) {
                        $inputRules[] = "max:{$input['max']}";
                    }

                    break;

                case 'select':
                    $validOptions = array_column($input['options'] ?? [], 'value');
                    if (! empty($validOptions)) {
                        // Normalize values to strings for strict HTML form compatibility.
                        $validOptions = array_map('strval', $validOptions);
                        $inputRules[] = 'in:' . implode(',', $validOptions);
                    }

                    break;

                case 'checkbox':
                    $inputRules[] = 'boolean';

                    break;

                case 'file':
                    if ($input['multiple'] ?? false) {
                        $inputRules[] = 'array';
                        $inputRules[] = 'min:1';
                        $inputRules[] = 'max:' . ($input['max_count'] ?? 3);

                        // Strip [] from name for the .* rule
                        $baseName = rtrim($name, '[]');
                        $rules["{$baseName}.*"] = $this->getFileRules($input);
                    } else {
                        array_push($inputRules, ...$this->getFileRules($input));
                    }

                    break;
            }

            if (! empty($inputRules)) {
                $rules[$name] = $inputRules;
            }
        }

        return $rules;
    }

    protected function getFileRules(array $input): array
    {
        $rules = ['file'];
        $accept = $input['accept'] ?? '';
        $configuredMaxSize = (int) ($input['max_size'] ?? 0);

        // Backward compatibility: old model configs sometimes store max_size in MB (e.g. 10),
        // while Laravel's "max" rule expects kilobytes.
        $normalizedMaxSizeKb = $configuredMaxSize > 0
            ? ($configuredMaxSize <= 100 ? $configuredMaxSize * 1024 : $configuredMaxSize)
            : 0;

        if (str_contains($accept, 'image')) {
            $rules[] = 'image';
            $rules[] = 'mimes:jpeg,jpg,png,webp';
            $rules[] = 'max:' . ($normalizedMaxSizeKb ?: 10240);
        } elseif (str_contains($accept, 'video')) {
            $mimes = $input['mimes'] ?? ['mp4', 'mov', 'avi', 'wmv', 'flv', 'webm'];
            $rules[] = 'mimes:' . implode(',', $mimes);
            $rules[] = 'max:' . ($normalizedMaxSizeKb ?: 51200);
        } elseif (str_contains($accept, 'audio')) {
            $mimes = $input['mimes'] ?? ['mp3'];
            $rules[] = 'mimes:' . implode(',', $mimes);
            $rules[] = 'max:' . ($normalizedMaxSizeKb ?: 10240);
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'action.required'            => 'Please select an AI model.',
            'sub_model_value.required'   => 'Please select a model version.',
            'feature.required'           => 'Please select a feature.',
            'prompt.required'            => 'Please describe the video you want to generate.',
            'luma_labs_audio_prompt.required' => 'Audio description is required when AI audio is enabled. Include the language you want.',
            'first_frame_url.required'   => 'Upload First Frame Image is required.',
            'last_frame_url.required'    => 'Upload Last Frame Image is required.',
            'first_frame_url.image'      => 'First frame image must be a valid image (jpg, png, or webp).',
            'last_frame_url.image'       => 'Last frame image must be a valid image (jpg, png, or webp).',
            'first_frame_url.mimes'      => 'First frame image must be jpg, png, or webp.',
            'last_frame_url.mimes'       => 'Last frame image must be jpg, png, or webp.',
            'first_frame_url.max'        => 'First frame image must not exceed 10MB.',
            'last_frame_url.max'         => 'Last frame image must not exceed 10MB.',
            'image_url.required'         => 'Reference Image is required.',
            'audio_url.required'         => 'Upload Audio is required.',
            'kling26_video.required'     => 'Reference Video is required.',
            'reference_image_1_url.required' => 'Reference Image 1 is required.',
            'sora_seconds.in'            => 'The selected duration is invalid. Please select a valid duration option.',
            'sora_size_quality.in'       => 'The selected quality is invalid. Please select a valid quality option.',
            'image_urls.required'        => 'Please upload at least one image.',
            'image_urls[].required'      => 'Please upload at least one image.',
            'image_urls.min'             => 'Please upload at least one image.',
            'image_urls[].min'           => 'Please upload at least one image.',
            'image_urls.*.image'         => 'All uploaded files must be valid images.',
            'image_urls[].*.image'       => 'All uploaded files must be valid images.',
            'image_urls.*.mimes'         => 'Images must be in jpeg, jpg, png, or webp format.',
            'image_urls[].*.mimes'       => 'Images must be in jpeg, jpg, png, or webp format.',
            'image_urls.*.max'           => 'Each image must not exceed 10MB.',
            'image_urls[].*.max'         => 'Each image must not exceed 10MB.',
            '*.required'                 => 'This field is required.',
            '*.boolean'                  => 'This field must be true or false.',
            '*.image'                    => 'The file must be an image.',
            '*.mimes'                    => 'Invalid file type.',
            '*.max'                      => 'The file is too large.',
        ];
    }

    /**
     * Get validated data with proper boolean conversion
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated($key, $default);

        // Ensure boolean fields are actually boolean type
        if (is_array($validated)) {
            $booleanFields = ['generate_audio', 'enhance_prompt', 'auto_fix', 'loop', 'multi_shots', 'sound', 'keep_original_sound'];
            foreach ($booleanFields as $field) {
                if (isset($validated[$field])) {
                    $validated[$field] = (bool) $validated[$field];
                }
            }
        }

        return $validated;
    }
}
