<?php

namespace App\Extensions\SocialMedia\System\Enums;

use App\Extensions\SocialMedia\System\Support\PlatformPublishingCapability;

enum PostTypeEnum: string
{
    case Post = 'post';

    case Story = 'story';

    case Reel = 'reel';

    case Spotlight = 'spotlight';

    case Video = 'video';

    case Shorts = 'shorts';

    public function label(): string
    {
        return match ($this) {
            self::Post      => 'Post',
            self::Story     => 'Story',
            self::Reel      => 'Reel',
            self::Spotlight => 'Spotlight',
            self::Video     => 'Video',
            self::Shorts    => 'Shorts',
        };
    }

    public function labelForPlatform(?string $platformSlug = null): string
    {
        return PlatformPublishingCapability::publishingTypeLabel($this->value, $platformSlug);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    /**
     * Platforms that support story publishing via Zernio.
     *
     * @return array<PlatformEnum>
     */
    public static function storyPlatforms(): array
    {
        return PlatformPublishingCapability::storyPlatforms();
    }

    /**
     * @return array<PlatformEnum>
     */
    public static function reelPlatforms(): array
    {
        return PlatformPublishingCapability::reelPlatforms();
    }

    /**
     * @return array<PlatformEnum>
     */
    public static function spotlightPlatforms(): array
    {
        return PlatformPublishingCapability::spotlightPlatforms();
    }

    public static function platformSupportsStory(PlatformEnum $platform): bool
    {
        return PlatformPublishingCapability::supportsStoryPublishing($platform->value);
    }

    public static function platformSupportsReel(PlatformEnum $platform): bool
    {
        return PlatformPublishingCapability::supportsReelPublishing($platform->value);
    }

    public static function platformSupportsSpotlight(PlatformEnum $platform): bool
    {
        return PlatformPublishingCapability::supportsSpotlightPublishing($platform->value);
    }

    public static function platformSupportsVideo(PlatformEnum $platform): bool
    {
        return PlatformPublishingCapability::supportsVideoPublishing($platform->value);
    }

    public static function platformSupportsShorts(PlatformEnum $platform): bool
    {
        return PlatformPublishingCapability::supportsShortsPublishing($platform->value);
    }
}
