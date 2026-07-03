<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Extensions\SocialMedia\System\Models\SocialMediaAnalysis;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Extensions\SocialMediaAgent\System\Notifications\InsufficientCreditsNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SocialMediaAgentInsufficientCreditsNotifier
{
    private const CACHE_PREFIX = 'social_media_agent:insufficient_credits:';

    public function notifyIfAllowed(SocialMediaAgent $agent, string $message): bool
    {
        $user = $agent->user;

        if ($user === null) {
            return false;
        }

        if ($this->isWithinCooldown((int) $user->id, (int) $agent->id)) {
            Log::debug('Skipping insufficient credits notification (cooldown active)', [
                'user_id'  => $user->id,
                'agent_id' => $agent->id,
            ]);

            return false;
        }

        try {
            SocialMediaAnalysis::create([
                'user_id'     => $user->id,
                'type'        => 'insufficient_credits',
                'agent_id'    => $agent->id,
                'summary'     => $message,
                'report_text' => $message,
                'created_at'  => now(),
                'read_at'     => null,
            ]);

            $user->notify(new InsufficientCreditsNotification($agent, $message));

            $this->markCooldown((int) $user->id, (int) $agent->id);

            return true;
        } catch (Throwable $exception) {
            Log::error('Failed to send insufficient credits notification', [
                'agent_id' => $agent->id,
                'user_id'  => $user->id,
                'error'    => $exception->getMessage(),
            ]);

            return false;
        }
    }

    protected function isWithinCooldown(int $userId, int $agentId): bool
    {
        return Cache::has($this->cacheKey($userId, $agentId));
    }

    protected function markCooldown(int $userId, int $agentId): void
    {
        $hours = max(1, (int) config('social-media-agent.insufficient_credits_notification_cooldown_hours', 24));

        Cache::put(
            $this->cacheKey($userId, $agentId),
            now()->toIso8601String(),
            now()->addHours($hours)
        );
    }

    protected function cacheKey(int $userId, int $agentId): string
    {
        return self::CACHE_PREFIX . $userId . ':' . $agentId;
    }
}
