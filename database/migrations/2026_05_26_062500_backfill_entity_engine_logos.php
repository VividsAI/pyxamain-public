<?php

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Entity\Models\Entity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        $engineLogos = [
            'openai'           => 'upload/enginelogo/openai.svg',
            'deep_seek'        => 'upload/enginelogo/deepseek_logo.svg',
            'anthropic'        => 'upload/enginelogo/claude_logo.svg',
            'gemini'           => 'upload/enginelogo/gemini_logo.svg',
            'perplexity'       => 'upload/enginelogo/Perplexity_logo.svg',
            'serper'           => 'upload/enginelogo/serper_logo.png',
            'x_ai'             => 'upload/enginelogo/Grok_logo.png',
            'stable_diffusion' => 'upload/enginelogo/stability.svg',
            'open_router'      => 'upload/enginelogo/openrouter.svg',
            'fal_ai'           => 'upload/enginelogo/fal_ai_logo_1772685463.png',
            'google'           => 'upload/enginelogo/google-ai-studio-icon.svg',
            'together'         => 'upload/enginelogo/meta-color.svg',
            'piapi'            => 'upload/enginelogo/fal-ai-icon-seeklogo.png',
        ];

        foreach ($engineLogos as $engine => $logoPath) {
            if (! is_file(public_path($logoPath))) {
                continue;
            }

            Entity::query()
                ->where('engine', $engine)
                ->where(function ($query) {
                    $query->whereNull('image')->orWhere('image', '');
                })
                ->update(['image' => $logoPath]);
        }

        // Use PNG Grok logo for clearer rendering at small sizes in the model picker.
        if (is_file(public_path('upload/enginelogo/Grok_logo.png'))) {
            Entity::query()
                ->where('engine', EngineEnum::X_AI->value)
                ->where('image', 'upload/enginelogo/Grok_logo.svg')
                ->update(['image' => 'upload/enginelogo/Grok_logo.png']);
        }

        Cache::forget('entities');
    }

    public function down(): void
    {
        // Non-destructive: logos may have been customized via admin panel.
    }
};
