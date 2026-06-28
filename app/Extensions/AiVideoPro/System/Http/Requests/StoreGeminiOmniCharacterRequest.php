<?php

namespace App\Extensions\AiVideoPro\System\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGeminiOmniCharacterRequest extends FormRequest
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
            'character_name'  => ['nullable', 'string', 'max:210'],
            'descriptions'    => ['required', 'string', 'max:20000'],
            'reference_image' => ['required', 'file', 'mimes:jpeg,jpg,png,webp', 'max:20480'],
            'audio_id'        => ['nullable', 'string', 'max:255'],
        ];
    }
}
