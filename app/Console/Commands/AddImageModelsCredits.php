<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddImageModelsCredits extends Command
{
    protected $signature = 'credits:add-image-models
                            {--dry-run : Preview only}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Add credits to image models used in AI Image Generator (Midjourney, Flux, Nano Banana, Pyxal, etc.)';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk = (int) $this->option('chunk');

        $this->info('Adding AI Image Generator models with per-model credits (no default fallback)');

        if ($dryRun) {
            $this->warn('DRY RUN enabled');
        }

        $perModelCredits = $this->getPerModelCredits();

        $totalModels = collect($perModelCredits)->map(fn ($models) => count($models))->sum();
        $this->info("Found {$totalModels} image models with explicit credits across " . count($perModelCredits) . ' engines');

        User::chunkById($chunk, function ($users) use ($perModelCredits, $dryRun) {
            DB::transaction(function () use ($users, $perModelCredits, $dryRun) {
                foreach ($users as $user) {
                    $credits = $user->entity_credits ?? [];
                    $changed = false;



                    foreach ($perModelCredits as $engine => $engineModels) {
                        $credits[$engine] ??= [];

                        foreach ($engineModels as $model => $modelCredit) {
                            $previous = $credits[$engine][$model] ?? [];
                            if (! is_array($previous)) {
                                $previous = [];
                            }
                            $credits[$engine][$model] = array_merge($previous, [
                                'credit' => $modelCredit,
                            ]);
                            $changed = true;
                        }
                    }


                    if ($changed && ! $dryRun) {
                        $user->updateQuietly([
                            'entity_credits' => $credits,
                        ]);
                    }
                }
            });
        });

        $this->info('All image models added successfully.');

        return self::SUCCESS;
    }

    /**
     * Explicit per-model credits for AI Image Generator models.
     *
     * Returns [engine_key => [model_slug => credit, ...], ...]
     */
    private function getPerModelCredits(): array
    {
   
        return [
            // 'piapi' => [
            //   'midjourney'  => 28,
            // ],
            'fal_ai' => [
                // 'flux/schnell' => 1,
                // 'nano-banana' => 3,
                // 'nano-banana-pro/1k' => 8,
                // 'nano-banana-pro/2k' => 8,
                // 'nano-banana-pro/4k' => 14,
                // 'nano-banana-2/1k' => 5,
                // 'nano-banana-2/2k' => 8,
                // 'nano-banana-2/4k' => 12,
                //                 'features/mj-api-fast' => 8,
                // 'pyxal' => 1,
                // 'imagen4' => 4,
                'gpt-image-1__5/medium' => 4,
                'gpt-image-1__5/high' => 22,
                'gpt-image-1__5-text-to-image/medium' => 4,
                'gpt-image-1__5-text-to-image/high' => 22,
                'gpt-image-2-text-to-image-1k' => 3,
                'gpt-image-2-text-to-image-2k' => 5,
                'gpt-image-2-text-to-image-4k' => 8,
                'gpt-image-2-image-to-image-1k' => 3,
                'gpt-image-2-image-to-image-2k' => 5,
                'gpt-image-2-image-to-image-4k' => 8,
                'seedream/5-lite-text-to-image-basic' => 6,
                'seedream/5-lite-text-to-image-high' => 6,
                'seedream/5-lite-image-to-image-basic' => 6,
                'seedream/5-lite-image-to-image-high' => 6,
                'flux1-kontext-pro' => 4,
                'flux1-kontext-max' => 8,
                'wan/2-7-image-pro-1k' => 5,
                'wan/2-7-image-pro-2k' => 5,
                'wan/2-7-image-pro-4k' => 12,
                // 'ideogram/v3-text-to-image/TURBO' => 4,
                // 'ideogram/v3-text-to-image/BALANCED' => 7,
                // 'ideogram/v3-text-to-image/QUALITY' => 10,
                // 'ideogram/character/turbo/1' => 12,
                // 'ideogram/character/turbo/2' => 24,
                // 'ideogram/character/turbo/3' => 36,
                // 'ideogram/character/turbo/4' => 48,
                // 'ideogram/character/balanced/1' => 18,
                // 'ideogram/character/balanced/2' => 36,
                // 'ideogram/character/balanced/3' => 54,
                // 'ideogram/character/balanced/4' => 72,
                // 'ideogram/character/quality/1' => 24,
                // 'ideogram/character/quality/2' => 48,
                // 'ideogram/character/quality/3' => 72,
                // 'ideogram/character/quality/4' => 96,
                // 'google/imagen4-fast/1' => 4,
                // 'google/imagen4-fast/2' => 8,
                // 'google/imagen4-fast/3' => 12,
                // 'google/imagen4-fast/4' => 16,
            ],
        ];
    }
}
