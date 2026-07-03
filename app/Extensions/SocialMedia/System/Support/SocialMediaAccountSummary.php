<?php

namespace App\Extensions\SocialMedia\System\Support;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use App\Models\User;
use Illuminate\Support\Collection;

class SocialMediaAccountSummary
{
    /**
     * @return array{
     *     profile_limit: int,
     *     total_accounts: int|null,
     *     active_accounts: int,
     *     inactive_accounts: int|null,
     *     connected_records: int
     * }
     */
    public static function forUser(User $user, bool $lateUnlimited = false): array
    {
        $platforms = SocialMediaPlatform::query()
            ->where('user_id', $user->id)
            ->get();

        return self::fromPlatforms($user, $platforms, $lateUnlimited);
    }

    /**
     * @param  Collection<int, SocialMediaPlatform>  $platforms
     * @return array{
     *     profile_limit: int,
     *     total_accounts: int|null,
     *     active_accounts: int,
     *     inactive_accounts: int|null,
     *     connected_records: int
     * }
     */
    public static function fromPlatforms(User $user, Collection $platforms, bool $lateUnlimited = false): array
    {
        $activeAccounts = $platforms->filter(
            fn (SocialMediaPlatform $platform) => $platform->isConnected()
        )->count();

        $profileCount = $user->relationLoaded('lateProfiles')
            ? $user->lateProfiles->count()
            : $user->lateProfiles()->count();
        $platformTypeCount = count(PlatformEnum::all());
        $totalSlots = $profileCount * $platformTypeCount;

        if ($lateUnlimited) {
            return [
                'profile_limit'       => $profileCount,
                'total_accounts'      => null,
                'active_accounts'     => $activeAccounts,
                'inactive_accounts'   => null,
                'connected_records'   => $platforms->count(),
            ];
        }

        return [
            'profile_limit'       => $profileCount,
            'total_accounts'      => $totalSlots,
            'active_accounts'     => $activeAccounts,
            'inactive_accounts'   => max(0, $totalSlots - $activeAccounts),
            'connected_records'   => $platforms->count(),
        ];
    }
}
