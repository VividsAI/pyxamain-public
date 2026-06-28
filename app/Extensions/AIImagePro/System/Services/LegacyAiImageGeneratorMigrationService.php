<?php

namespace App\Extensions\AIImagePro\System\Services;

use App\Enums\AiImageStatusEnum;
use App\Models\OpenAIGenerator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class LegacyAiImageGeneratorMigrationService
{
    public const METADATA_LEGACY_ID_KEY = 'legacy_user_openai_id';

    public const METADATA_SOURCE_KEY = 'migrated_from';

    public const SOURCE_VALUE = 'ai_image_generator';

    public const DEFAULT_OPENAI_ID = 32;

    public const DEFAULT_SLUG = 'ai_image_generator';

    public const DEFAULT_STORAGE = 'r2';

    /** @var array<int, true> */
    private array $migratedLegacyIds = [];

    private bool $migratedIdsLoaded = false;

    /**
     * @return array{
     *     openai_id: int|null,
     *     slug: string,
     *     error: string|null
     * }
     */
    public function resolveOpenaiGenerator(?int $openaiId = null, ?string $slug = null): array
    {
        $slug = $slug ?: self::DEFAULT_SLUG;
        $openaiId = $openaiId ?? self::DEFAULT_OPENAI_ID;

        $generator = OpenAIGenerator::query()->where('slug', $slug)->first(['id', 'slug']);

        if ($generator) {
            return [
                'openai_id' => (int) $generator->id,
                'slug'      => (string) ($generator->slug ?? $slug),
                'error'     => null,
            ];
        }

        if ($openaiId > 0 && DB::table('openai')->where('id', $openaiId)->exists()) {
            return [
                'openai_id' => $openaiId,
                'slug'      => $slug,
                'error'     => null,
            ];
        }

        return [
            'openai_id' => null,
            'slug'      => $slug,
            'error'     => "OpenAI generator not found for slug [{$slug}] or id [{$openaiId}].",
        ];
    }

    /**
     * @param  array{
     *     openai_id: int,
     *     include_trashed?: bool,
     *     include_fashion_studio?: bool,
     *     user_id?: int|null,
     *     from_id?: int|null,
     *     to_id?: int|null,
     *     completed_only?: bool
     * }  $options
     */
    public function buildLegacyQuery(array $options): Builder
    {
        $query = DB::table('user_openai')
            ->where('openai_id', $options['openai_id'])
            ->orderBy('id');

        if ($options['completed_only'] ?? true) {
            $this->applyCompletedStatusFilter($query);
        }

        if (! ($options['include_trashed'] ?? false) && Schema::hasColumn('user_openai', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        if (! ($options['include_fashion_studio'] ?? false) && Schema::hasColumn('user_openai', 'is_fashion_studio')) {
            $query->where(function (Builder $builder) {
                $builder->where('is_fashion_studio', false)
                    ->orWhereNull('is_fashion_studio');
            });
        }

        if (! empty($options['user_id'])) {
            $query->where('user_id', (int) $options['user_id']);
        }

        if (! empty($options['from_id'])) {
            $query->where('id', '>=', (int) $options['from_id']);
        }

        if (! empty($options['to_id'])) {
            $query->where('id', '<=', (int) $options['to_id']);
        }

        return $query;
    }

    public function ensureTargetTableExists(): bool
    {
        return Schema::hasTable('ai_image_pro');
    }

    public function loadMigratedLegacyIds(bool $forceReload = false): void
    {
        if ($this->migratedIdsLoaded && ! $forceReload) {
            return;
        }

        $this->migratedLegacyIds = [];
        $this->migratedIdsLoaded = true;

        if (! $this->ensureTargetTableExists()) {
            return;
        }

        DB::table('ai_image_pro')
            ->select(['id', 'metadata'])
            ->whereNotNull('metadata')
            ->orderBy('id')
            ->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    $legacyId = $this->extractLegacyIdFromMetadata($row->metadata);

                    if ($legacyId !== null) {
                        $this->migratedLegacyIds[$legacyId] = true;
                    }
                }
            }, 'id');
    }

    public function markLegacyIdMigrated(int $legacyId): void
    {
        $this->migratedLegacyIds[$legacyId] = true;
    }

    public function isLegacyIdMigrated(int $legacyId): bool
    {
        return isset($this->migratedLegacyIds[$legacyId]);
    }

    /**
     * @param  array{
     *     openai_id: int,
     *     include_trashed?: bool,
     *     include_fashion_studio?: bool,
     *     user_id?: int|null,
     *     from_id?: int|null,
     *     to_id?: int|null,
     *     include_without_output?: bool
     * }  $options
     * @return array{
     *     legacy_total: int,
     *     legacy_with_output: int,
     *     legacy_without_output: int,
     *     migrated_total: int,
     *     pending_migration: int,
     *     pending_eligible: int,
     *     pending_skipped: int,
     *     legacy_by_status: array<string, int>
     * }
     */
    public function verify(array $options): array
    {
        $this->loadMigratedLegacyIds(true);

        $legacyQuery = $this->buildLegacyQuery($options);
        $legacyTotal = (clone $legacyQuery)->count();

        $legacyWithOutput = (clone $legacyQuery)
            ->whereNotNull('output')
            ->where('output', '!=', '')
            ->where('output', 'not like', '%loading.svg%')
            ->count();

        $legacyWithoutOutput = max(0, $legacyTotal - $legacyWithOutput);

        $legacyIds = (clone $legacyQuery)->pluck('id')->map(fn ($id) => (int) $id);
        $pending = $legacyIds->filter(fn (int $id) => ! $this->isLegacyIdMigrated($id))->count();

        $eligibleIds = (clone $legacyQuery)
            ->whereNotNull('user_id')
            ->where('user_id', '!=', 0)
            ->whereNotNull('output')
            ->where('output', '!=', '')
            ->where('output', 'not like', '%loading.svg%')
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        $pendingEligible = $eligibleIds
            ->filter(fn (int $id) => ! $this->isLegacyIdMigrated($id))
            ->count();

        $pendingSkipped = max(0, $pending - $pendingEligible);

        $migratedInScope = $legacyIds
            ->filter(fn (int $id) => $this->isLegacyIdMigrated($id))
            ->count();

        $legacyByStatus = $this->buildLegacyQuery($options)
            ->reorder()
            ->selectRaw('COALESCE(status, "UNKNOWN") as status_label, COUNT(*) as total')
            ->groupBy('status_label')
            ->pluck('total', 'status_label')
            ->map(fn ($count) => (int) $count)
            ->all();

        return [
            'legacy_total'           => $legacyTotal,
            'legacy_with_output'     => $legacyWithOutput,
            'legacy_without_output'  => $legacyWithoutOutput,
            'migrated_total'         => count($this->migratedLegacyIds),
            'migrated_in_scope'      => $migratedInScope,
            'pending_migration'      => $pending,
            'pending_eligible'       => $pendingEligible,
            'pending_skipped'        => $pendingSkipped,
            'legacy_by_status'       => $legacyByStatus,
        ];
    }

    /**
     * @param  object  $row  stdClass from user_openai query
     * @param  array{include_without_output?: bool, dry_run?: bool}  $options
     * @return array{
     *     action: string,
     *     legacy_id: int,
     *     reason?: string,
     *     insert?: array<string, mixed>
     * }
     */
    public function processLegacyRow(object $row, array $options = []): array
    {
        $legacyId = (int) $row->id;

        if ($this->isLegacyIdMigrated($legacyId)) {
            return [
                'action'    => 'skipped',
                'legacy_id' => $legacyId,
                'reason'    => 'already_migrated',
            ];
        }

        if (empty($row->user_id)) {
            return [
                'action'    => 'skipped',
                'legacy_id' => $legacyId,
                'reason'    => 'missing_user_id',
            ];
        }

        if (($options['completed_only'] ?? true) && ! $this->isCompletedLegacyStatus($row->status ?? null)) {
            return [
                'action'    => 'skipped',
                'legacy_id' => $legacyId,
                'reason'    => 'not_completed',
            ];
        }

        $outputUrl = $this->normalizeOutputUrl($row->output ?? null);
        $hasOutput = $outputUrl !== null;

        if (! $hasOutput && ! ($options['include_without_output'] ?? false)) {
            return [
                'action'    => 'skipped',
                'legacy_id' => $legacyId,
                'reason'    => 'empty_output',
            ];
        }

        $payload = $this->decodeJsonColumn($row->payload ?? null);
        $status = ($options['completed_only'] ?? true)
            ? AiImageStatusEnum::COMPLETED->value
            : $this->mapStatus($row->status ?? null, $hasOutput);
        $model = $this->resolveModel($row, $payload);
        $creditCost = $this->resolveCreditCost($row);

        $insert = [
            'user_id'                   => (int) $row->user_id,
            'guest_ip'                  => null,
            'model'                     => $model,
            'engine'                    => $this->nullableString($row->engine ?? null),
            'model_credit_cost'         => $creditCost,
            'is_unlimited_model'        => (bool) ($row->is_unlimited_model ?? false),
            'image_credits_restored_at' => $this->resolveImageCreditsRestoredAt($row),
            'prompt'                    => $this->resolvePrompt($row, $payload),
            'params'                    => json_encode($this->buildParams($row, $payload), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status'                    => $status,
            'error_message'             => $this->resolveErrorMessage($row, $status),
            'generated_images'          => $hasOutput
                ? json_encode([$outputUrl], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : null,
            'metadata'                  => json_encode($this->buildMetadata($row), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'started_at'                => $this->resolveStartedAt($row, $status),
            'completed_at'              => $this->resolveCompletedAt($row, $status),
            'created_at'                => $row->created_at ?? now(),
            'updated_at'                => $row->updated_at ?? now(),
        ];

        if ($options['dry_run'] ?? false) {
            return [
                'action'    => 'dry_run',
                'legacy_id' => $legacyId,
                'insert'    => $insert,
            ];
        }

        try {
            DB::table('ai_image_pro')->insert($insert);
            $this->markLegacyIdMigrated($legacyId);

            return [
                'action'    => 'migrated',
                'legacy_id' => $legacyId,
            ];
        } catch (Throwable $e) {
            Log::error('Legacy AI image migration failed for user_openai row', [
                'legacy_user_openai_id' => $legacyId,
                'user_id'               => $row->user_id,
                'error'                 => $e->getMessage(),
            ]);

            return [
                'action'    => 'error',
                'legacy_id' => $legacyId,
                'reason'    => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  iterable<int, object>  $rows
     * @param  array{include_without_output?: bool, dry_run?: bool}  $options
     * @return array{
     *     migrated: int,
     *     skipped: int,
     *     errors: int,
     *     dry_run: int,
     *     reasons: array<string, int>
     * }
     */
    public function processLegacyRows(iterable $rows, array $options = []): array
    {
        $stats = [
            'migrated' => 0,
            'skipped'  => 0,
            'errors'   => 0,
            'dry_run'  => 0,
            'reasons'  => [],
        ];

        foreach ($rows as $row) {
            $result = $this->processLegacyRow($row, $options);
            $action = $result['action'];

            if ($action === 'migrated') {
                $stats['migrated']++;
                continue;
            }

            if ($action === 'dry_run') {
                $stats['dry_run']++;
                continue;
            }

            if ($action === 'error') {
                $stats['errors']++;
                $reason = 'error:' . ($result['reason'] ?? 'unknown');
                $stats['reasons'][$reason] = ($stats['reasons'][$reason] ?? 0) + 1;
                continue;
            }

            $stats['skipped']++;
            $reason = $result['reason'] ?? 'skipped';
            $stats['reasons'][$reason] = ($stats['reasons'][$reason] ?? 0) + 1;
        }

        return $stats;
    }

    private function extractLegacyIdFromMetadata(mixed $metadata): ?int
    {
        $decoded = $this->decodeJsonColumn($metadata);

        if (! is_array($decoded)) {
            return null;
        }

        $legacyId = $decoded[self::METADATA_LEGACY_ID_KEY] ?? null;

        return is_numeric($legacyId) ? (int) $legacyId : null;
    }

    private function applyCompletedStatusFilter(Builder $query): void
    {
        $query->whereRaw('UPPER(TRIM(COALESCE(status, ""))) IN (?, ?, ?)', [
            'COMPLETED',
            'COMPLETE',
            'SUCCESS',
        ]);
    }

    private function isCompletedLegacyStatus(mixed $status): bool
    {
        $normalized = strtoupper(trim((string) $status));

        return in_array($normalized, ['COMPLETED', 'COMPLETE', 'SUCCESS'], true);
    }

    private function decodeJsonColumn(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizeOutputUrl(?string $output): ?string
    {
        if ($output === null) {
            return null;
        }

        $output = trim($output);

        if ($output === '' || str_contains($output, 'loading.svg')) {
            return null;
        }

        if (str_starts_with($output, 'http://') || str_starts_with($output, 'https://')) {
            return $output;
        }

        if (str_starts_with($output, '/')) {
            return $output;
        }

        return url($output);
    }

    private function mapStatus(?string $status, bool $hasOutput): string
    {
        $normalized = strtoupper(trim((string) $status));

        if (in_array($normalized, ['FAILED', 'FAIL', 'ERROR'], true)) {
            return AiImageStatusEnum::FAILED->value;
        }

        if (in_array($normalized, ['IN_PROGRESS', 'IN_QUEUE', 'PROCESSING', 'PENDING'], true)) {
            return $hasOutput
                ? AiImageStatusEnum::COMPLETED->value
                : AiImageStatusEnum::PROCESSING->value;
        }

        if (in_array($normalized, ['COMPLETED', 'COMPLETE', 'SUCCESS'], true)) {
            return $hasOutput
                ? AiImageStatusEnum::COMPLETED->value
                : AiImageStatusEnum::FAILED->value;
        }

        return $hasOutput
            ? AiImageStatusEnum::COMPLETED->value
            : AiImageStatusEnum::FAILED->value;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function resolveModel(object $row, ?array $payload): ?string
    {
        $model = $this->nullableString($row->model ?? null);

        if ($model !== null) {
            return $model;
        }

        $payloadModel = $payload['model'] ?? null;

        return is_string($payloadModel) && $payloadModel !== ''
            ? $payloadModel
            : null;
    }

    private function resolveCreditCost(object $row): int
    {
        if (isset($row->model_credit_cost) && is_numeric($row->model_credit_cost)) {
            return max(0, (int) $row->model_credit_cost);
        }

        if (isset($row->credits) && is_numeric($row->credits)) {
            return max(0, (int) $row->credits);
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function resolvePrompt(object $row, ?array $payload): string
    {
        $input = trim((string) ($row->input ?? ''));

        if ($input !== '') {
            return $input;
        }

        $payloadPrompt = $payload['description'] ?? $payload['prompt'] ?? null;

        if (is_string($payloadPrompt) && trim($payloadPrompt) !== '') {
            return trim($payloadPrompt);
        }

        $title = trim((string) ($row->title ?? ''));

        return $title !== '' ? $title : 'Legacy AI image';
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function buildParams(object $row, ?array $payload): array
    {
        $params = is_array($payload) ? $payload : [];

        return array_merge($params, [
            'image_count'             => 1,
            self::METADATA_SOURCE_KEY => self::SOURCE_VALUE,
            self::METADATA_LEGACY_ID_KEY => (int) $row->id,
            'legacy_slug'             => $this->nullableString($row->slug ?? null),
            'legacy_storage'          => $this->nullableString($row->storage ?? null),
            'legacy_team_id'          => isset($row->team_id) ? (int) $row->team_id : null,
            'legacy_folder_id'        => isset($row->folder_id) ? (int) $row->folder_id : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMetadata(object $row): array
    {
        return [
            self::METADATA_LEGACY_ID_KEY => (int) $row->id,
            self::METADATA_SOURCE_KEY    => self::SOURCE_VALUE,
            'migrated_at'                => now()->toIso8601String(),
            'legacy_openai_id'           => isset($row->openai_id) ? (int) $row->openai_id : null,
            'legacy_status'              => $this->nullableString($row->status ?? null),
            'legacy_request_id'          => $this->nullableString($row->request_id ?? null),
            'legacy_hash'                => $this->nullableString($row->hash ?? null),
            'legacy_title'               => $this->nullableString($row->title ?? null),
            'legacy_response'            => $this->nullableString($row->response ?? null),
            'preserve_legacy_row'        => true,
        ];
    }

    private function resolveErrorMessage(object $row, string $mappedStatus): ?string
    {
        if ($mappedStatus !== AiImageStatusEnum::FAILED->value) {
            return null;
        }

        $failMsg = $this->nullableString($row->fail_msg ?? null);

        if ($failMsg !== null) {
            return $failMsg;
        }

        $legacyStatus = strtoupper(trim((string) ($row->status ?? '')));

        if (in_array($legacyStatus, ['FAILED', 'FAIL', 'ERROR'], true)) {
            return 'Legacy generation failed.';
        }

        return 'Legacy record had no output at migration time.';
    }

    private function resolveImageCreditsRestoredAt(object $row): ?string
    {
        if (Schema::hasColumn('ai_image_pro', 'image_credits_restored_at')) {
            $restoredAt = $row->image_credits_restored_at ?? $row->video_credits_restored_at ?? null;

            return $this->formatDateTime($restoredAt);
        }

        return null;
    }

    private function resolveStartedAt(object $row, string $mappedStatus): ?string
    {
        if ($mappedStatus === AiImageStatusEnum::PENDING->value) {
            return null;
        }

        return $this->formatDateTime($row->created_at ?? null);
    }

    private function resolveCompletedAt(object $row, string $mappedStatus): ?string
    {
        if (! in_array($mappedStatus, [AiImageStatusEnum::COMPLETED->value, AiImageStatusEnum::FAILED->value], true)) {
            return null;
        }

        return $this->formatDateTime($row->updated_at ?? $row->created_at ?? null);
    }

    private function formatDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->toDateTimeString();
        }

        try {
            return Carbon::parse((string) $value)->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }
}
