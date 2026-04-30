<?php

namespace App\Console\Commands;

use App\Models\Plan;
use Illuminate\Console\Command;

class UpdatePlanLumaLabsCredits extends Command
{
    protected $signature = 'credits:update-plan-luma-labs
                            {--dry-run : Preview only – no DB writes}
                            {--chunk=200 : Plans per batch}';

    protected $description = 'Add Luma Labs Ray-2 and Ray-Flash-2 model credits to all plans';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $this->info('Seeding Luma Labs (Ray-2 / Ray-Flash-2) model credits into plans');

        if ($dryRun) {
            $this->warn('DRY RUN – no changes will be written.');
        }

        $models = $this->getLumaLabsModels();

        $this->info('Found ' . count($models) . ' Luma Labs model entries to seed');

        $total   = 0;
        $updated = 0;
        $skipped = 0;

        Plan::chunkById($chunk, function ($plans) use ($models, $dryRun, &$total, &$updated, &$skipped) {
            foreach ($plans as $plan) {
                $total++;
                $aiModels = $plan->ai_models ?? [];

                if (! is_array($aiModels) || empty($aiModels)) {
                    $this->line("  Skipping plan ID {$plan->id} (no ai_models configured)");
                    $skipped++;
                    continue;
                }

                $aiModels['fal_ai'] ??= [];

                foreach ($models as $key => $credit) {
                    $aiModels['fal_ai'][$key] = [
                        'credit'      => (float) $credit,
                        'isUnlimited' => false,
                    ];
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

    /**
     * Luma Labs granular model credits (engine key: fal_ai).
     * Keys match the EntityEnum raw values used in entity_credits / ai_models.
     */
    private function getLumaLabsModels(): array
    {
        return [
            // Luma Labs – Ray-2
            'luma-ray2-540p-5s'    => 80,
            'luma-ray2-540p-9s'    => 150,
            'luma-ray2-720p-5s'    => 150,
            'luma-ray2-720p-9s'    => 260,
            'luma-ray2-1080p-5s'   => 175,
            'luma-ray2-1080p-9s'   => 310,
            'luma-ray2-4k-5s'      => 200,
            'luma-ray2-4k-9s'      => 350,

            // Luma Labs – Ray-Flash-2 (faster / cheaper tier)
            'luma-ray-flash2-540p-5s'  => 30,
            'luma-ray-flash2-540p-9s'  => 50,
            'luma-ray-flash2-720p-5s'  => 50,
            'luma-ray-flash2-720p-9s'  => 90,
            'luma-ray-flash2-1080p-5s' => 80,
            'luma-ray-flash2-1080p-9s' => 150,
            'luma-ray-flash2-4k-5s'    => 100,
            'luma-ray-flash2-4k-9s'    => 180,
        ];
    }
}
