<?php

namespace App\Extensions\AIImagePro\System\Http\Requests;

use App\Extensions\AIImagePro\System\Services\AIImageProService;
use Illuminate\Foundation\Http\FormRequest;

class GenerateAIImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Grouped Nano Banana Pro: map "nano-banana-pro" + resolution into the concrete legacy model key.
        if ($this->input('model') === 'nano-banana-pro') {
            $resolution = (string) ($this->input('resolution') ?? '1K');
            $resolution = strtolower(trim($resolution));
            if (! in_array($resolution, ['1k', '2k', '4k'], true)) {
                $resolution = '1k';
            }

            $this->merge([
                'model' => "nano-banana-pro/{$resolution}",
            ]);
        }

        // Grouped Nano Banana 2: map "nano-banana-2" + resolution into the concrete legacy model key.
        if ($this->input('model') === 'nano-banana-2') {
            $resolution = (string) ($this->input('resolution') ?? '1K');
            $resolution = strtolower(trim($resolution));
            if (! in_array($resolution, ['1k', '2k', '4k'], true)) {
                $resolution = '1k';
            }

            $this->merge([
                'model' => "nano-banana-2/{$resolution}",
            ]);
        }

        // Grouped GPT Image: map quality into concrete legacy model key.
        if ($this->input('model') === 'gpt-image') {
            $quality = strtolower(trim((string) ($this->input('quality') ?? 'medium')));
            $quality = $quality === 'high' ? 'high' : 'medium';
            $this->merge([
                'model' => "gpt-image-1.5/{$quality}",
            ]);
        }

        // Grouped GPT Image (T2I): map quality into concrete legacy model key.
        if ($this->input('model') === 'gpt-image-t2i') {
            $quality = strtolower(trim((string) ($this->input('quality') ?? 'medium')));
            $quality = $quality === 'high' ? 'high' : 'medium';
            $this->merge([
                'model' => "gpt-image-1.5-text-to-image/{$quality}",
            ]);
        }

        // Grouped Ideogram V3: map rendering_speed into concrete legacy model key.
        if ($this->input('model') === 'ideogram-v3') {
            $speed = strtoupper(trim((string) ($this->input('rendering_speed') ?? 'BALANCED')));
            if (! in_array($speed, ['TURBO', 'BALANCED', 'QUALITY'], true)) {
                $speed = 'BALANCED';
            }
            $this->merge([
                'model' => "ideogram/v3-text-to-image/{$speed}",
            ]);
        }

        // Grouped Ideogram Character: map rendering_speed + num_images into concrete legacy model key.
        if ($this->input('model') === 'ideogram-character') {
            $speed = strtolower(trim((string) ($this->input('rendering_speed') ?? 'balanced')));
            if (! in_array($speed, ['turbo', 'balanced', 'quality'], true)) {
                $speed = 'balanced';
            }
            $numImages = (string) ($this->input('num_images') ?? '1');
            if (! in_array($numImages, ['1', '2', '3', '4'], true)) {
                $numImages = '1';
            }
            $this->merge([
                'model' => "ideogram/character/{$speed}/{$numImages}",
            ]);
        }

        // Grouped Imagen 4 Fast: map num_images into concrete legacy model key.
        if ($this->input('model') === 'imagen-4-fast') {
            $numImages = (string) ($this->input('num_images') ?? '1');
            if (! in_array($numImages, ['1', '2', '3', '4'], true)) {
                $numImages = '1';
            }
            $this->merge([
                'model' => "google/imagen4-fast/{$numImages}",
            ]);
        }
    }

    public function rules(): array
    {
        $model = $this->input('model');
        $rules = AIImageProService::getValidationRulesFor($model);

        // Allow optional extras
        $rules['engine'] = ['nullable', 'string'];
        $rules['slug'] = ['nullable', 'string'];
        $rules['style_id'] = ['nullable', 'string'];
        $rules['style_reference'] = ['nullable'];

        return $rules;
    }
}
