<?php

namespace App\Console\Commands;

use App\Extensions\AIImagePro\System\Services\LegacyAiImageGeneratorMigrationService;
use Illuminate\Console\Command;
use Throwable;

class MigrateLegacyAiImageGeneratorToPro extends Command
{
    protected $signature = 'ai-image-pro:migrate-legacy
                            {--openai-id= : Legacy openai generator id (default: 32)}
                            {--slug= : Legacy generator slug (default: ai_image_generator)}
                            {--chunk=500 : Legacy rows per batch}
                            {--sleep=0 : Milliseconds to pause between batches}
                            {--dry-run : Preview migration without writing}
                            {--verify : Compare legacy vs migrated counts only}
                            {--user-id= : Migrate a single user only}
                            {--from-id= : Start from this user_openai id}
                            {--to-id= : Stop at this user_openai id}
                            {--limit= : Maximum legacy rows to process}
                            {--include-trashed : Include soft-deleted legacy rows}
                            {--include-fashion-studio : Include is_fashion_studio legacy rows}
                            {--include-without-output : Also migrate COMPLETED rows with empty output as failed}
                            {--include-all-statuses : Include non-COMPLETED legacy rows (default: COMPLETED only)}';

    protected $description = 'Copy legacy ai_image_generator user_openai rows into ai_image_pro without deleting source data';

    public function handle(LegacyAiImageGeneratorMigrationService $service): int
    {
        if (! $service->ensureTargetTableExists()) {
            $this->error('Target table [ai_image_pro] does not exist. Run migrations first.');

            return self::FAILURE;
        }

        $resolved = $service->resolveOpenaiGenerator(
            $this->resolvedOpenaiId(),
            $this->resolvedSlug(),
        );

        if ($resolved['error'] !== null || empty($resolved['openai_id'])) {
            $this->error($resolved['error'] ?? 'Unable to resolve legacy generator.');

            return self::FAILURE;
        }

        $queryOptions = $this->buildQueryOptions((int) $resolved['openai_id']);

        $this->info('Legacy AI Image Generator → AI Image Pro migration');
        $this->line('Source: user_openai.openai_id = ' . $resolved['openai_id'] . ' (' . $resolved['slug'] . ')');
        $this->line('Target: ai_image_pro');
        $this->line('Source rows are preserved (no deletes).');
        $this->line('Scope: ' . ($queryOptions['completed_only'] ? 'COMPLETED' : 'all statuses') . ' legacy rows, all storage values');
        $this->newLine();

        $service->loadMigratedLegacyIds();

        if ($this->option('verify')) {
            return $this->runVerify($service, $queryOptions);
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, (int) $this->option('chunk'));
        $sleepMs = max(0, (int) $this->option('sleep'));
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no rows will be inserted.');
        }

        $query = $service->buildLegacyQuery($queryOptions);
        $totalCandidates = (clone $query)->count();
        $preVerify = $service->verify($queryOptions);

        $this->info("Legacy candidates in scope: {$totalCandidates}");
        $this->info('Already migrated (tracked): ' . $preVerify['migrated_total']);
        $this->info('Pending before run: ' . $preVerify['pending_migration']);

        $processed = 0;
        $totals = [
            'migrated' => 0,
            'skipped'  => 0,
            'errors'   => 0,
            'dry_run'  => 0,
            'reasons'  => [],
        ];

        $bar = $this->output->createProgressBar($limit ?? $totalCandidates);
        $bar->start();

        try {
            $query->chunkById($chunkSize, function ($rows) use (
                $service,
                $dryRun,
                $sleepMs,
                $limit,
                $queryOptions,
                &$processed,
                &$totals,
                $bar
            ) {
                if ($limit !== null && $processed >= $limit) {
                    return false;
                }

                if ($limit !== null && $processed + $rows->count() > $limit) {
                    $rows = $rows->take($limit - $processed);
                }

                $batchStats = $service->processLegacyRows($rows, [
                    'dry_run'                 => $dryRun,
                    'include_without_output'  => (bool) $this->option('include-without-output'),
                    'completed_only'          => $queryOptions['completed_only'],
                ]);

                foreach (['migrated', 'skipped', 'errors', 'dry_run'] as $key) {
                    $totals[$key] += $batchStats[$key];
                }

                foreach ($batchStats['reasons'] as $reason => $count) {
                    $totals['reasons'][$reason] = ($totals['reasons'][$reason] ?? 0) + $count;
                }

                $processed += $rows->count();
                $bar->advance($rows->count());

                if ($limit !== null && $processed >= $limit) {
                    return false;
                }

                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }

                return true;
            }, 'id');
        } catch (Throwable $e) {
            $bar->finish();
            $this->newLine(2);
            $this->error('Migration stopped due to an unexpected error: ' . $e->getMessage());

            return self::FAILURE;
        }

        $bar->finish();
        $this->newLine(2);

        $this->info('Processed legacy rows: ' . $processed);

        if ($dryRun) {
            $this->info('Would migrate: ' . $totals['dry_run']);
        } else {
            $this->info('Migrated: ' . $totals['migrated']);
        }

        $this->info('Skipped: ' . $totals['skipped']);
        $this->info('Errors: ' . $totals['errors']);

        if ($totals['reasons'] !== []) {
            $this->newLine();
            $this->info('Skip/error breakdown:');
            foreach ($totals['reasons'] as $reason => $count) {
                $this->line("  - {$reason}: {$count}");
            }
        }

        if (! $dryRun) {
            $this->newLine();
            $verify = $service->verify($queryOptions);
            $this->info('Post-run still not copied: ' . $verify['pending_migration']);
            $this->info('  - Eligible to migrate (re-run will copy): ' . $verify['pending_eligible']);
            $this->info('  - Intentionally skipped (no valid image): ' . $verify['pending_skipped']);

            if ($verify['pending_eligible'] > 0) {
                $this->warn('Some migratable rows remain. Re-run the same command; it is idempotent.');
            } elseif ($verify['pending_skipped'] > 0) {
                $this->info('All eligible COMPLETED rows are copied. Remaining skipped rows have empty output or loading.svg.');
            } else {
                $this->info('Migration complete for all rows in scope.');
            }
        }

        return $totals['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function resolvedOpenaiId(): ?int
    {
        $value = $this->option('openai-id');

        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function resolvedSlug(): ?string
    {
        $value = $this->option('slug');

        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    /**
     * @return array{
     *     openai_id: int,
     *     include_trashed: bool,
     *     include_fashion_studio: bool,
     *     user_id: int|null,
     *     from_id: int|null,
     *     to_id: int|null,
     *     include_without_output: bool,
     *     completed_only: bool
     * }
     */
    private function buildQueryOptions(int $openaiId): array
    {
        return [
            'openai_id'              => $openaiId,
            'include_trashed'        => (bool) $this->option('include-trashed'),
            'include_fashion_studio' => (bool) $this->option('include-fashion-studio'),
            'user_id'                => $this->option('user-id') !== null ? (int) $this->option('user-id') : null,
            'from_id'                => $this->option('from-id') !== null ? (int) $this->option('from-id') : null,
            'to_id'                  => $this->option('to-id') !== null ? (int) $this->option('to-id') : null,
            'include_without_output' => (bool) $this->option('include-without-output'),
            'completed_only'         => ! (bool) $this->option('include-all-statuses'),
        ];
    }

    /**
     * @param  array<string, mixed>  $queryOptions
     */
    private function runVerify(LegacyAiImageGeneratorMigrationService $service, array $queryOptions): int
    {
        $service->loadMigratedLegacyIds(true);
        $verify = $service->verify($queryOptions);

        $this->info('Verification summary');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Legacy rows in scope', $verify['legacy_total']],
                ['Legacy rows with output', $verify['legacy_with_output']],
                ['Legacy rows without output', $verify['legacy_without_output']],
                ['Migrated in current scope', $verify['migrated_in_scope']],
                ['Migrated copies total (all scopes)', $verify['migrated_total']],
                ['Still not copied (total)', $verify['pending_migration']],
                ['Eligible to migrate (re-run will copy)', $verify['pending_eligible']],
                ['Skipped (no valid image output)', $verify['pending_skipped']],
            ]
        );

        if ($verify['pending_eligible'] === 0 && $verify['pending_skipped'] > 0) {
            $this->newLine();
            $this->info('All COMPLETED rows with a real image are migrated. Skipped rows are COMPLETED but have empty output or loading.svg.');
            $this->line('Optional: php artisan ai-image-pro:migrate-legacy --include-without-output');
        } elseif ($verify['pending_eligible'] > 0) {
            $this->newLine();
            $this->warn('Re-run: php artisan ai-image-pro:migrate-legacy --chunk=500');
        } elseif ($verify['pending_migration'] === 0) {
            $this->newLine();
            $this->info('Migration complete for all rows in scope.');
        }

        if ($verify['legacy_by_status'] !== []) {
            $this->newLine();
            $this->info('Legacy status breakdown');
            $statusRows = [];

            foreach ($verify['legacy_by_status'] as $status => $count) {
                $statusRows[] = [$status, $count];
            }

            $this->table(['Status', 'Count'], $statusRows);
        }

        return self::SUCCESS;
    }
}
