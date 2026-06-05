<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetClipModelsUnlimitedFromMidjourney extends Command
{
    protected $signature = 'credits:set-clip-unlimited-from-midjourney
                            {--dry-run : Preview changes without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Migrate unlimited piapi midjourney to clip/ad models, then disable midjourney unlimited';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $chunk  = (int) $this->option('chunk');

        $gateEngine = 'piapi';
        $gateModel  = 'midjourney';

        $targetModels = $this->targetModels();

        $this->info('Migrating unlimited piapi midjourney to clip/ad models...');
        $this->line("Gate: {$gateEngine}.{$gateModel}.isUnlimited = true → clip models unlimited, midjourney unlimited = false");

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $scanned = 0;
        $matched = 0;
        $updated = 0;

        User::chunkById($chunk, function ($users) use (
            $dryRun,
            $gateEngine,
            $gateModel,
            $targetModels,
            &$scanned,
            &$matched,
            &$updated,
        ) {
            DB::transaction(function () use (
                $users,
                $dryRun,
                $gateEngine,
                $gateModel,
                $targetModels,
                &$scanned,
                &$matched,
                &$updated,
            ) {
                foreach ($users as $user) {
                    $scanned++;

                    $credits = $user->entity_credits;
                    if (! is_array($credits)) {
                        continue;
                    }

                    $midjourneyUnlimited = filter_var(
                        data_get($credits, "{$gateEngine}.{$gateModel}.isUnlimited"),
                        FILTER_VALIDATE_BOOLEAN
                    );

                    if (! $midjourneyUnlimited) {
                        continue;
                    }

                    $matched++;
                    $changed = false;

                    foreach ($targetModels as $engine => $models) {
                        foreach ($models as $model) {
                            if (! isset($credits[$engine][$model])) {
                                continue;
                            }

                            if ($credits[$engine][$model]['isUnlimited'] !== true) {
                                $credits[$engine][$model]['isUnlimited'] = true;
                                $changed = true;
                            }
                        }
                    }

                    if (isset($credits[$gateEngine][$gateModel]) && $credits[$gateEngine][$gateModel]['isUnlimited'] !== false) {
                        $credits[$gateEngine][$gateModel]['isUnlimited'] = false;
                        $changed = true;
                    }

                    if ($changed) {
                        $updated++;

                        if (! $dryRun) {
                            $user->updateQuietly([
                                'entity_credits' => $credits,
                            ]);
                        }
                    }
                }
            });
        });

        $this->newLine();
        $this->info("Users scanned : {$scanned}");
        $this->info("Users with unlimited midjourney : {$matched}");
        $this->info("Users updated : {$updated}");

        return self::SUCCESS;
    }

    /**
     * Models to set isUnlimited=true when the gate model is unlimited.
     *
     * @return array<string, list<string>>
     */
    private function targetModels(): array
    {
        return [
            'open_router' => [
                'perplexity/llama-3__1-sonar-small-128k-chat',
            ],
            'topview' => [
                'ad-marketing-video-topview',
            ],
            'vizard' => [
                'ai-clip-vizard',
            ],
            'klap' => [
                'ai-clip-klap',
            ],
        ];
    }
}
