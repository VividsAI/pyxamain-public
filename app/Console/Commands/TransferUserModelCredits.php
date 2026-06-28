<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Entity\Enums\EntityEnum;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TransferUserModelCredits extends Command
{
    protected $signature = 'credits:transfer-users
                            {--dry-run : Preview changes without saving}
                            {--chunk=500 : Users per batch}';

    protected $description = 'Transfer user entity_credits between models (edit TRANSFERS constant)';

    /**
     * Configure transfers here, then run: php artisan credits:transfer-users
     *
     * @var array<int, array{from: EntityEnum, to: EntityEnum}>
     */
    private const TRANSFERS = [
        [
            'from' => EntityEnum::DEEPSEEK_REASONER,
            'to'   => EntityEnum::DEEPSEEK_V4_PRO,
        ],
    ];

    private string $engine;

    private string $sourceKey;

    private string $targetKey;

    private string $sourceDotKey;

    private string $targetDotKey;

    public function handle(): int
    {
        if (self::TRANSFERS === []) {
            $this->error('No transfers configured. Edit TRANSFERS in ' . self::class);

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));

        if ($dryRun) {
            $this->warn('DRY RUN enabled — no data will be written.');
        }

        $this->printConfiguredTransfers();

        $totals = ['updated' => 0, 'transferred' => 0, 'unlimited' => 0];

        foreach (self::TRANSFERS as $index => $transfer) {
            try {
                $this->resolveTransferKeys($transfer['from'], $transfer['to']);
            } catch (RuntimeException $e) {
                $this->error('Transfer #' . ($index + 1) . ': ' . $e->getMessage());

                return self::FAILURE;
            }

            $this->newLine();
            $this->info('Running user transfer #' . ($index + 1));
            $this->line("  Engine : {$this->engine}");
            $this->line("  From   : {$this->sourceKey} ({$this->sourceDotKey})");
            $this->line("  To     : {$this->targetKey} ({$this->targetDotKey})");

            $stats = $this->migrateUsers($dryRun, $chunk);
            $totals['updated'] += $stats['updated'];
            $totals['transferred'] += $stats['transferred'];
            $totals['unlimited'] += $stats['unlimited'];

            $this->table(
                ['Scanned', 'Updated', 'Credits moved', 'Unlimited transferred'],
                [[$stats['scanned'], $stats['updated'], $stats['transferred'], $stats['unlimited']]]
            );
        }

        $this->newLine();
        $this->info('User transfer completed.');
        $this->line("  Users updated    : {$totals['updated']}");
        $this->line("  Credits moved    : {$totals['transferred']}");
        $this->line("  Unlimited copied : {$totals['unlimited']}");

        return self::SUCCESS;
    }

    private function printConfiguredTransfers(): void
    {
        $this->info('Configured transfers:');
        $this->table(
            ['#', 'Engine', 'From', 'To'],
            collect(self::TRANSFERS)->values()->map(function (array $transfer, int $index) {
                $from = $transfer['from'];
                $to = $transfer['to'];

                return [
                    $index + 1,
                    $from->engine()->slug(),
                    $from->slug() . ' (' . $from->value . ')',
                    $to->slug() . ' (' . $to->value . ')',
                ];
            })->all()
        );
    }

    /**
     * @throws RuntimeException
     */
    private function resolveTransferKeys(EntityEnum $from, EntityEnum $to): void
    {
        if ($from === $to) {
            throw new RuntimeException('Source and target model must be different.');
        }

        if ($from->engine()->slug() !== $to->engine()->slug()) {
            throw new RuntimeException(
                'Models belong to different engines (' . $from->engine()->slug() . ' vs ' . $to->engine()->slug() . ').'
            );
        }

        $this->engine = $from->engine()->slug();
        $this->sourceKey = $from->slug();
        $this->targetKey = $to->slug();
        $this->sourceDotKey = $from->value;
        $this->targetDotKey = $to->value;
    }

    /**
     * @return array{scanned: int, updated: int, transferred: int, unlimited: int}
     */
    private function migrateUsers(bool $dryRun, int $chunk): array
    {
        $scanned = 0;
        $updated = 0;
        $transferred = 0;
        $unlimited = 0;

        User::query()
            ->select(['id', 'entity_credits'])
            ->chunkById($chunk, function ($users) use ($dryRun, &$scanned, &$updated, &$transferred, &$unlimited) {
                DB::transaction(function () use ($users, $dryRun, &$scanned, &$updated, &$transferred, &$unlimited) {
                    foreach ($users as $user) {
                        $scanned++;

                        $credits = $this->getStoredCredits($user, 'entity_credits');
                        if ($credits === []) {
                            continue;
                        }

                        [$changed, $moved, $madeUnlimited] = $this->transferCredits($credits);

                        if (! $changed) {
                            continue;
                        }

                        $updated++;
                        $transferred += $moved;
                        if ($madeUnlimited) {
                            $unlimited++;
                        }

                        if (! $dryRun) {
                            $this->persistStoredCredits('users', $user->id, 'entity_credits', $credits);
                        }
                    }
                });
            });

        return compact('scanned', 'updated', 'transferred', 'unlimited');
    }

    /**
     * @return array{0: bool, 1: int, 2: bool} [changed, creditsMoved, unlimitedTransferred]
     */
    private function transferCredits(array &$bucket): array
    {
        if (! isset($bucket[$this->engine]) || ! is_array($bucket[$this->engine])) {
            return [false, 0, false];
        }

        $engine = &$bucket[$this->engine];

        $this->mergeLegacyKey($engine, $this->sourceDotKey, $this->sourceKey);
        $this->mergeLegacyKey($engine, $this->targetDotKey, $this->targetKey);

        if (! isset($engine[$this->sourceKey]) || ! is_array($engine[$this->sourceKey])) {
            return [false, 0, false];
        }

        $source = $engine[$this->sourceKey];
        $amount = (int) ($source['credit'] ?? 0);
        $sourceUnlimited = ($source['isUnlimited'] ?? false) === true;
        $targetExists = isset($engine[$this->targetKey]) && is_array($engine[$this->targetKey]);

        if ($amount <= 0 && ! $sourceUnlimited && $targetExists) {
            return [false, 0, false];
        }

        $engine[$this->targetKey] ??= [
            'credit'      => 0,
            'isUnlimited' => false,
        ];

        if ($amount > 0) {
            $engine[$this->targetKey]['credit'] = (int) ($engine[$this->targetKey]['credit'] ?? 0) + $amount;
            $engine[$this->sourceKey]['credit'] = 0;
        }

        $madeUnlimited = false;
        if ($sourceUnlimited) {
            $engine[$this->targetKey]['isUnlimited'] = true;
            $engine[$this->sourceKey]['isUnlimited'] = false;
            $madeUnlimited = true;
        }

        if ($this->sourceDotKey !== $this->sourceKey) {
            unset($engine[$this->sourceDotKey]);
        }

        if ($this->targetDotKey !== $this->targetKey) {
            unset($engine[$this->targetDotKey]);
        }

        return [true, $amount, $madeUnlimited];
    }

    private function mergeLegacyKey(array &$engine, string $dotKey, string $slugKey): void
    {
        if ($dotKey === $slugKey || ! isset($engine[$dotKey]) || ! is_array($engine[$dotKey])) {
            return;
        }

        $engine[$slugKey] ??= ['credit' => 0, 'isUnlimited' => false];
        $legacy = $engine[$dotKey];
        $engine[$slugKey]['credit'] = (float) ($engine[$slugKey]['credit'] ?? 0)
            + (float) ($legacy['credit'] ?? 0);

        if (($legacy['isUnlimited'] ?? false) === true) {
            $engine[$slugKey]['isUnlimited'] = true;
        }

        unset($engine[$dotKey]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getStoredCredits(object $model, string $column): array
    {
        $raw = $model->getRawOriginal($column);

        if ($raw === null) {
            $raw = $model->getAttributes()[$column] ?? null;
        }

        return $this->decodeStoredJson($raw);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistStoredCredits(string $table, int $id, string $column, array $payload): void
    {
        DB::table($table)
            ->where('id', $id)
            ->update([
                $column => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeStoredJson(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
