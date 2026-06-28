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

        // Grouped Seedream 5 Lite T2I: map quality into concrete legacy model key.
        if ($this->input('model') === 'seedream/5-lite-text-to-image') {
            $quality = strtolower(trim((string) ($this->input('quality') ?? 'basic')));
            $quality = $quality === 'high' ? 'high' : 'basic';
            $this->merge([
                'model' => "seedream/5-lite-text-to-image-{$quality}",
            ]);
        }

        // Grouped Seedream 5 Lite I2I: map quality into concrete legacy model key.
        if ($this->input('model') === 'seedream/5-lite-image-to-image') {
            $quality = strtolower(trim((string) ($this->input('quality') ?? 'basic')));
            $quality = $quality === 'high' ? 'high' : 'basic';
            $this->merge([
                'model' => "seedream/5-lite-image-to-image-{$quality}",
            ]);
        }

        $this->normalizeFluxKontextModel();

        $this->normalizeWan27ImageProModel();

        $this->normalizeGptImage2ModelResolution();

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

    private function normalizeGptImage2ModelResolution(): void
    {
        $model = (string) $this->input('model');

        $prefix = match (true) {
            $model === 'gpt-image-2-text-to-image' || str_starts_with($model, 'gpt-image-2-text-to-image-') => 'gpt-image-2-text-to-image',
            $model === 'gpt-image-2-image-to-image' || str_starts_with($model, 'gpt-image-2-image-to-image-') => 'gpt-image-2-image-to-image',
            default => null,
        };

        if ($prefix === null) {
            return;
        }

        $resolution = strtolower(trim((string) ($this->input('resolution') ?? '1K')));
        if (! in_array($resolution, ['1k', '2k', '4k'], true)) {
            $resolution = '1k';
        }

        $aspectRatio = (string) ($this->input('aspect_ratio') ?? '1:1');
        $normalizedResolution = \App\Domains\Engine\Services\KieAIImageService::normalizeGptImage2ResolutionForAspectRatio(
            strtoupper($resolution),
            $aspectRatio
        );
        $resolution = strtolower($normalizedResolution);

        $this->merge([
            'model'        => "{$prefix}-{$resolution}",
            'resolution'   => strtoupper($resolution),
            'aspect_ratio' => $aspectRatio,
        ]);
    }

    private function normalizeWan27ImageProModel(): void
    {
        $model = (string) $this->input('model');

        if ($model !== 'wan/2-7-image-pro' && ! str_starts_with($model, 'wan/2-7-image-pro-')) {
            return;
        }

        $resolution = strtoupper(trim((string) ($this->input('resolution') ?? '2K')));
        if (! in_array($resolution, ['1K', '2K', '4K'], true)) {
            $resolution = '2K';
        }

        $hasImages = $this->hasUploadedImageReference();
        if ($hasImages && $resolution === '4K') {
            $resolution = '2K';
        }

        $enableSequential = false;
        $maxN = 4;
        $defaultN = 1;
        $n = max(1, min($maxN, (int) ($this->input('n') ?? $defaultN)));

        $palette = $this->input('color_palette');
        if (is_string($palette)) {
            $decoded = json_decode($palette, true);
            $palette = is_array($decoded) ? $decoded : [];
        }

        $merge = [
            'model'         => 'wan/2-7-image-pro-' . strtolower($resolution),
            'resolution'    => $resolution,
            'image_count'   => 1,
            'n'             => (string) $n,
            'seed'          => \App\Domains\Engine\Services\KieAIImageService::normalizeWan27Seed($this->input('seed')),
            'color_palette' => $enableSequential
                ? []
                : \App\Domains\Engine\Services\KieAIImageService::normalizeWan27ColorPalette($palette ?? []),
        ];

        if ($hasImages) {
            $merge['thinking_mode'] = false;
        } elseif (! $enableSequential) {
            $merge['aspect_ratio'] = \App\Domains\Engine\Services\KieAIImageService::normalizeWan27AspectRatio(
                (string) ($this->input('aspect_ratio') ?? '1:1')
            );
        }

        $this->merge($merge);
    }

    private function normalizeFluxKontextModel(): void
    {
        $model = (string) $this->input('model');

        if ($model !== 'flux1-kontext' && ! str_starts_with($model, 'flux1-kontext-')) {
            return;
        }

        $tier = strtolower(trim((string) ($this->input('tier') ?? '')));
        if ($tier === '' && str_starts_with($model, 'flux1-kontext-')) {
            $tier = substr($model, strlen('flux1-kontext-'));
        }
        $tier = $tier === 'max' ? 'max' : 'pro';

        $hasInputImage = $this->hasUploadedImageReference();
        $safetyTolerance = \App\Domains\Engine\Services\KieAIImageService::normalizeFluxKontextSafetyTolerance(
            (int) ($this->input('safety_tolerance') ?? 2),
            $hasInputImage
        );

        $aspectRatio = (string) ($this->input('aspect_ratio') ?? '16:9');
        if (! $hasInputImage && ($aspectRatio === '' || $aspectRatio === 'original')) {
            $aspectRatio = '16:9';
        }

        $this->merge([
            'model'            => "flux1-kontext-{$tier}",
            'image_count'      => 1,
            'safety_tolerance' => (string) $safetyTolerance,
            'aspect_ratio'     => $aspectRatio,
        ]);
    }

    private function hasUploadedImageReference(): bool
    {
        $files = $this->file('image_reference');

        if ($files === null) {
            return false;
        }

        if (is_array($files)) {
            return collect($files)->filter()->isNotEmpty();
        }

        return true;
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
