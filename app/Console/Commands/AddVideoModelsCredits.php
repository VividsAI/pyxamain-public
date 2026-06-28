<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\PlanPerModelCreditMaps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddVideoModelsCredits extends Command
{
    protected $signature = 'credits:add-video-models
                            {--dry-run : Preview only}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Add HappyHorse, Wan 2.7, and Gemini Omni Video models with per-model credits to all users';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $perModelCredits = PlanPerModelCreditMaps::happyhorseWan27AndGeminiOmniVideoCredits();

        $modelCount = collect($perModelCredits)->map(fn ($models) => count($models))->sum();
        $this->info("Adding {$modelCount} video model(s) with explicit per-model credits");

        if ($dryRun) {
            $this->warn('DRY RUN enabled');
        }

        User::chunkById($chunk, function ($users) use ($perModelCredits, $dryRun) {
            DB::transaction(function () use ($users, $perModelCredits, $dryRun) {
                foreach ($users as $user) {
                    $credits = $user->entity_credits ?? [];
                    $changed = false;

                    foreach ($perModelCredits as $engine => $engineModels) {
                        $credits[$engine] ??= [];

                        foreach ($engineModels as $model => $modelCredit) {
                            $credits[$engine][$model] = [
                                'credit'      => $modelCredit,
                                'isUnlimited' => false,
                            ];
                            $changed = true;
                        }
                    }

                    if ($changed && ! $dryRun) {
                        $user->updateQuietly([
                            'entity_credits' => $credits,
                            'video_credits'  => $user->video_credits,
                        ]);
                    }
                }
            });
        });

        $this->info('All video models added successfully.');

        return self::SUCCESS;
    }
}
