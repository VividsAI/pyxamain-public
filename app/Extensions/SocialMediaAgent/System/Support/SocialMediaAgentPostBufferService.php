<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgentPost;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SocialMediaAgentPostBufferService
{
    /**
     * @param  mixed  $rawDays
     * @return array<int, string>
     */
    public function resolveScheduleDays($rawDays): array
    {
        $map = [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];

        $normalized = [];

        foreach ((array) $rawDays as $day) {
            $label = null;

            if (is_numeric($day)) {
                $label = $map[(int) $day] ?? null;
            } elseif (is_string($day)) {
                $day = trim($day);
                foreach ($map as $name) {
                    if (strcasecmp($name, $day) === 0) {
                        $label = $name;

                        break;
                    }
                }

                if (! $label) {
                    try {
                        $label = Carbon::parse($day)->format('l');
                    } catch (Exception) {
                        $label = null;
                    }
                }
            }

            if ($label) {
                $normalized[] = $label;
            }
        }

        if ($normalized === []) {
            $normalized[] = 'Monday';
        }

        return array_values(array_unique($normalized));
    }

    public function targetPostsPerPlatform(SocialMediaAgent $agent): int
    {
        $scheduleDays = $this->resolveScheduleDays($agent->schedule_days ?? []);
        $dailyPostCount = max(1, (int) $agent->daily_post_count);
        $daysSelected = max(1, count($scheduleDays));
        $planType = strtolower((string) data_get($agent->settings, 'plan_type', 'weekly'));

        $multiplier = $planType === 'monthly' ? 4 : 1;

        return $dailyPostCount * $daysSelected * $multiplier;
    }

    public function needsMorePosts(SocialMediaAgent $agent): bool
    {
        return $this->agentNeedsMorePosts($agent, $this->bufferedPostCountsForAgent($agent));
    }

    public function hasIncompleteScheduledSharedSlots(SocialMediaAgent $agent): bool
    {
        if (! $this->usesSharedContent($agent)) {
            return false;
        }

        $platformIds = array_map('intval', $agent->platform_ids ?? []);

        return $this->countIncompleteScheduledSharedSlots($agent, $platformIds) > 0;
    }

    protected function usesSharedContent(SocialMediaAgent $agent): bool
    {
        return count($agent->platform_ids ?? []) > 1;
    }

    /**
     * @param  Collection<int, SocialMediaAgent>  $agents
     * @return Collection<int, int>
     */
    public function filterAgentIdsNeedingPosts(Collection $agents): Collection
    {
        if ($agents->isEmpty()) {
            return collect();
        }

        $countsByAgent = $this->bufferedPostCountsByAgentAndPlatform(
            $agents->keys()->map(static fn ($id) => (int) $id)->all()
        );

        return $agents
            ->filter(function (SocialMediaAgent $agent) use ($countsByAgent): bool {
                return $this->agentNeedsMorePosts(
                    $agent,
                    $countsByAgent[(int) $agent->id] ?? []
                );
            })
            ->keys()
            ->map(static fn ($id) => (int) $id)
            ->values();
    }

    /**
     * @return array<int, int>
     */
    public function postsNeededByPlatform(SocialMediaAgent $agent): array
    {
        $targetPerPlatform = $this->targetPostsPerPlatform($agent);
        $countsByPlatform = $this->bufferedPostCountsForAgent($agent);
        $platformIds = array_map('intval', $agent->platform_ids ?? []);

        if ($this->usesSharedContent($agent)) {
            if ($this->hasIncompleteScheduledSharedSlots($agent)) {
                return [];
            }

            $slotsNeeded = max(0, $targetPerPlatform - $this->bufferedSlotsForAgent($agent, $countsByPlatform));

            if ($slotsNeeded === 0) {
                return [];
            }

            $needs = [];

            foreach ($platformIds as $platformId) {
                $needs[$platformId] = $slotsNeeded;
            }

            return $needs;
        }

        $needs = [];

        foreach ($platformIds as $platformId) {
            $existing = $countsByPlatform[$platformId] ?? 0;
            $needed = $targetPerPlatform - $existing;

            if ($needed > 0) {
                $needs[$platformId] = $needed;
            }
        }

        return $needs;
    }

    public function countExistingPostsForPlatform(SocialMediaAgent $agent, int $platformId): int
    {
        return $this->bufferedPostCountsForAgent($agent)[$platformId] ?? 0;
    }

    /**
     * @return array<int, int>
     */
    protected function bufferedPostCountsForAgent(SocialMediaAgent $agent): array
    {
        return $this->bufferedPostCountsByAgentAndPlatform([(int) $agent->id])[(int) $agent->id] ?? [];
    }

    /**
     * @param  array<int, int>  $countsByPlatform
     */
    protected function bufferedSlotsForAgent(SocialMediaAgent $agent, array $countsByPlatform): int
    {
        $platformIds = array_map('intval', $agent->platform_ids ?? []);

        if ($platformIds === []) {
            return 0;
        }

        if ($this->usesSharedContent($agent)) {
            return $this->countCompleteSharedSlots($agent, $platformIds);
        }

        return $countsByPlatform[$platformIds[0]] ?? 0;
    }

    /**
     * @param  array<int, int>  $countsByPlatform
     */
    protected function agentNeedsMorePosts(SocialMediaAgent $agent, array $countsByPlatform): bool
    {
        $targetPerPlatform = $this->targetPostsPerPlatform($agent);

        if ($this->usesSharedContent($agent)) {
            return $this->bufferedSlotsForAgent($agent, $countsByPlatform) < $targetPerPlatform;
        }

        foreach ($agent->platform_ids ?? [] as $platformId) {
            if (($countsByPlatform[(int) $platformId] ?? 0) < $targetPerPlatform) {
                return true;
            }
        }

        return false;
    }

    /**
     * Complete schedule slots where every connected platform has a draft post.
     *
     * @param  array<int, int>  $platformIds
     */
    protected function countCompleteSharedSlots(SocialMediaAgent $agent, array $platformIds): int
    {
        $requiredPlatforms = count($platformIds);

        if ($requiredPlatforms === 0) {
            return 0;
        }

        $posts = $this->getBufferedDrafts($agent->id, $platformIds);

        $platformsBySchedule = [];

        foreach ($posts as $post) {
            $key = $post->scheduled_at?->toDateTimeString() ?? 'unscheduled';
            $platformsBySchedule[$key][(int) $post->platform_id] = true;
        }

        $completeSlots = 0;

        foreach ($platformsBySchedule as $platformsPresent) {
            if (count($platformsPresent) >= $requiredPlatforms) {
                $completeSlots++;
            }
        }

        return $completeSlots;
    }

    /**
     * Scheduled slots that have a real draft on at least one platform but not every platform.
     *
     * @param  array<int, int>  $platformIds
     */
    protected function countIncompleteScheduledSharedSlots(SocialMediaAgent $agent, array $platformIds): int
    {
        $requiredPlatforms = count($platformIds);

        if ($requiredPlatforms === 0) {
            return 0;
        }

        $posts = $this->getBufferedDrafts($agent->id, $platformIds)
            ->filter(static fn (SocialMediaAgentPost $post) => $post->scheduled_at !== null);

        $platformsBySchedule = [];

        foreach ($posts as $post) {
            $key = $post->scheduled_at?->toDateTimeString();

            if ($key === null) {
                continue;
            }

            $platformsBySchedule[$key][(int) $post->platform_id] = true;
        }

        $incompleteSlots = 0;

        foreach ($platformsBySchedule as $platformsPresent) {
            $presentCount = count($platformsPresent);

            if ($presentCount > 0 && $presentCount < $requiredPlatforms) {
                $incompleteSlots++;
            }
        }

        return $incompleteSlots;
    }

    /**
     * @param  array<int, int>  $agentIds
     * @return array<int, array<int, int>>
     */
    protected function bufferedPostCountsByAgentAndPlatform(array $agentIds): array
    {
        $agentIds = array_values(array_unique(array_map('intval', $agentIds)));

        if ($agentIds === []) {
            return [];
        }

        $counts = [];

        SocialMediaAgentPost::query()
            ->whereIn('agent_id', $agentIds)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT)
            ->excludeManualDuplicates()
            ->get(['agent_id', 'platform_id'])
            ->each(function (SocialMediaAgentPost $post) use (&$counts): void {
                $counts[(int) $post->agent_id][(int) $post->platform_id] = ($counts[(int) $post->agent_id][(int) $post->platform_id] ?? 0) + 1;
            });

        return $counts;
    }

    /**
     * @param  array<int, int>  $platformIds
     * @return \Illuminate\Support\Collection<int, SocialMediaAgentPost>
     */
    protected function getBufferedDrafts(int $agentId, array $platformIds): \Illuminate\Support\Collection
    {
        return SocialMediaAgentPost::query()
            ->where('agent_id', $agentId)
            ->whereIn('platform_id', $platformIds)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT)
            ->excludeManualDuplicates()
            ->get();
    }

    /**
     * @param  array<int, int>  $platformIds
     */
    protected function bufferedPostsQuery(int $agentId, array $platformIds)
    {
        return SocialMediaAgentPost::query()
            ->where('agent_id', $agentId)
            ->whereIn('platform_id', $platformIds)
            ->where('status', SocialMediaAgentPost::STATUS_DRAFT);
    }
}
