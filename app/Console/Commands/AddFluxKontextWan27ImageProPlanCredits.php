<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Support\PlanPerModelCreditMaps;
use Illuminate\Console\Command;

class AddFluxKontextWan27ImageProPlanCredits extends Command
{
    protected $signature = 'credits:add-plan-flux-kontext-wan27
                            {--dry-run : Preview only – no DB writes}
                            {--chunk=200 : Plans per batch}';

    protected $description = 'Add FLUX.1 Kontext and Wan 2.7 Image Pro model credits to existing plans';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $perModelCredits = PlanPerModelCreditMaps::fluxKontextAndWan27ImageProCredits();

        $modelCount = collect($perModelCredits)->map(fn ($models) => count($models))->sum();
        $this->info("Adding {$modelCount} image model(s) to existing plans");

        if ($dryRun) {
            $this->warn('DRY RUN – no changes will be written.');
        }

        $updated = 0;
        $skipped = 0;

        Plan::chunkById($chunk, function ($plans) use ($perModelCredits, $dryRun, &$updated, &$skipped) {
            foreach ($plans as $plan) {
                $aiModels = $plan->ai_models ?? [];

                if (! is_array($aiModels) || empty($aiModels)) {
                    $this->line("  Skipping plan ID {$plan->id} (no ai_models configured)");
                    $skipped++;

                    continue;
                }

                $changed = false;

                foreach ($perModelCredits as $engine => $engineModels) {
                    $aiModels[$engine] ??= [];

                    foreach ($engineModels as $model => $modelCredit) {
                        $previous = $aiModels[$engine][$model] ?? [];
                        if (! is_array($previous)) {
                            $previous = [];
                        }

                        $aiModels[$engine][$model] = array_merge($previous, [
                            'credit'      => (float) $modelCredit,
                            'isUnlimited' => $previous['isUnlimited'] ?? false,
                        ]);
                        $changed = true;
                    }
                }

                if (! $changed) {
                    continue;
                }

                if ($dryRun) {
                    $this->line("  Would update plan ID {$plan->id}");
                } else {
                    $plan->ai_models = $aiModels;
                    $plan->saveQuietly();
                    $this->line("  Updated plan ID {$plan->id}");
                }

                $updated++;
            }
        });

        $action = $dryRun ? 'Would update' : 'Updated';
        $this->info("{$action} {$updated} plan(s), skipped {$skipped} plan(s) with no ai_models.");

        return self::SUCCESS;
    }
}
