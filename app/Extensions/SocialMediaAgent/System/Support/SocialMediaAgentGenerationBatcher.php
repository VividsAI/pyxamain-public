<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMediaAgent\System\Jobs\GenerateAgentPostsForAgentJob;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SocialMediaAgentGenerationBatcher
{
    private const CACHE_CURSOR_KEY = 'social_media_agent:schedule:generate_posts:cursor';

    private const DEFAULT_BATCH_SIZE = 75;

    private const MAX_BATCH_SIZE = 500;

    public function __construct(
        protected SocialMediaAgentPostBufferService $bufferService
    ) {}

    /**
     * Dispatch per-agent generation jobs for active agents whose post buffer is not full.
     *
     * @return array{scanned: int, dispatched: int, skipped_buffer_full: int, cursor: int, batch_size: int}
     */
    public function dispatchNextBatch(): array
    {
        $batchSize = $this->resolveBatchSize();
        $cursor = (int) Cache::get(self::CACHE_CURSOR_KEY, 0);
        $candidateIds = $this->resolveAgentIds($cursor, $batchSize);

        $newCursor = $candidateIds->isNotEmpty() ? (int) $candidateIds->last() : $cursor;

        if ($candidateIds->isNotEmpty()) {
            Cache::put(self::CACHE_CURSOR_KEY, $newCursor, now()->addDay());
        }

        $dispatchIds = $this->filterAgentsNeedingPosts($candidateIds);

        foreach ($dispatchIds as $agentId) {
            GenerateAgentPostsForAgentJob::dispatch((int) $agentId)->onQueue('social-media-agent');
        }

        $stats = [
            'scanned'            => $candidateIds->count(),
            'dispatched'         => $dispatchIds->count(),
            'skipped_buffer_full'=> $candidateIds->count() - $dispatchIds->count(),
            'cursor'             => $newCursor,
            'batch_size'         => $batchSize,
        ];

        Log::info('social-media-agent:generate-posts batch dispatched', $stats);

        return $stats;
    }

    /**
     * @param  Collection<int, int>  $agentIds
     * @return Collection<int, int>
     */
    protected function filterAgentsNeedingPosts(Collection $agentIds): Collection
    {
        if ($agentIds->isEmpty()) {
            return collect();
        }

        if (! $this->shouldFilterByBuffer()) {
            return $agentIds->values();
        }

        $agents = SocialMediaAgent::query()
            ->whereIn('id', $agentIds->all())
            ->get()
            ->keyBy('id');

        return $this->bufferService->filterAgentIdsNeedingPosts($agents);
    }

    /**
     * @return Collection<int, int>
     */
    protected function resolveAgentIds(int $cursor, int $batchSize): Collection
    {
        $agentIds = SocialMediaAgent::query()
            ->active()
            ->where('id', '>', $cursor)
            ->orderBy('id')
            ->limit($batchSize)
            ->pluck('id');

        if ($agentIds->count() >= $batchSize) {
            return $agentIds->values();
        }

        $remaining = $batchSize - $agentIds->count();

        if ($remaining <= 0) {
            return $agentIds->values();
        }

        $wrapIds = SocialMediaAgent::query()
            ->active()
            ->where('id', '<=', $cursor)
            ->orderBy('id')
            ->limit($remaining)
            ->pluck('id');

        return $agentIds->concat($wrapIds)->values();
    }

    protected function shouldFilterByBuffer(): bool
    {
        return (bool) config('social-media-agent.generation.only_needing_buffer', true);
    }

    protected function resolveBatchSize(): int
    {
        $configured = (int) config('social-media-agent.generation.batch_size', self::DEFAULT_BATCH_SIZE);

        return max(1, min(self::MAX_BATCH_SIZE, $configured));
    }
}
