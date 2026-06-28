<?php

namespace App\Extensions\AiVideoPro\System\Http\Requests;

use App\Extensions\AiVideoPro\System\Support\GeminiOmniAudioVoices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGeminiOmniAudioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preset_voice'       => ['required', 'string', Rule::in(GeminiOmniAudioVoices::ids())],
            'name'               => ['required', 'string', 'max:210'],
            'voice_description'  => ['nullable', 'string', 'max:20000'],
            'example_dialogue'   => ['nullable', 'string', 'max:120'],
        ];
    }
}
