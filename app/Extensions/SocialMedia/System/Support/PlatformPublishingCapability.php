<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Support;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;

class PlatformPublishingCapability
{
    /**
     * @return list<string>
     */
    public static function publishingTypes(): array
    {
        return PostTypeEnum::values();
    }

    /**
     * @return array<string, array<string, array<string, bool>>>
     */
    public static function matrix(): array
    {
        $matrix = [];

        foreach (PlatformEnum::cases() as $platform) {
            $slug = $platform->value;
            $matrix[$slug] = [];

            foreach (self::publishingTypes() as $publishingType) {
                $matrix[$slug]['image'][$publishingType] = self::supportsImage($slug, $publishingType);
                $matrix[$slug]['video'][$publishingType] = self::supportsVideo($slug, $publishingType);
                $matrix[$slug]['text'][$publishingType] = self::supportsText($slug, $publishingType);
            }
        }

        return $matrix;
    }

    public static function supports(string $platformSlug, string $mediaType, string $publishingType): bool
    {
        $platformSlug = strtolower($platformSlug);
        $mediaType = strtolower($mediaType);
        $publishingType = strtolower($publishingType);

        if (! in_array($mediaType, ['image', 'video', 'text'], true)) {
            return false;
        }

        if (! in_array($publishingType, self::publishingTypes(), true)) {
            return false;
        }

        return self::matrix()[$platformSlug][$mediaType][$publishingType] ?? false;
    }

    public static function supportsImage(string $platformSlug, string $publishingType = 'post'): bool
    {
        return match (strtolower($publishingType)) {
            'story' => self::supportsImageStory($platformSlug),
            'reel', 'spotlight', 'video', 'shorts' => false,
            default => self::supportsImagePost($platformSlug),
        };
    }

    public static function supportsVideo(string $platformSlug, string $publishingType = 'post'): bool
    {
        return match (strtolower($publishingType)) {
            'story' => self::supportsVideoStory($platformSlug),
            'reel' => self::supportsVideoReel($platformSlug),
            'spotlight' => self::supportsVideoSpotlight($platformSlug),
            'video', 'shorts' => self::supportsYoutubePublishing($platformSlug),
            default => self::supportsVideoPost($platformSlug),
        };
    }

    public static function supportsText(string $platformSlug, string $publishingType = 'post'): bool
    {
        return match (strtolower($publishingType)) {
            'story', 'reel', 'spotlight', 'video', 'shorts' => false,
            default => self::supportsTextPost($platformSlug),
        };
    }

    public static function resolveMediaType(bool $hasImage, bool $hasVideo): string
    {
        if ($hasImage) {
            return 'image';
        }

        if ($hasVideo) {
            return 'video';
        }

        return 'text';
    }

    public static function isVideoOnlyPublishingType(string $publishingType): bool
    {
        return in_array(strtolower($publishingType), ['reel', 'spotlight', 'video', 'shorts'], true);
    }

    public static function supportsImagePost(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'facebook', 'instagram', 'pinterest', 'threads', 'reddit', 'bluesky', 'snapchat', 'googlebusiness',
            'linkedin', 'x', 'tiktok' => true,
            default => false,
        };
    }

    public static function supportsImageStory(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'facebook', 'instagram', 'snapchat' => true,
            default => false,
        };
    }

    public static function supportsVideoPost(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'facebook', 'instagram', 'tiktok', 'pinterest', 'threads', 'reddit',
            'snapchat', 'linkedin', 'x', 'bluesky' => true,
            default => false,
        };
    }

    public static function supportsVideoStory(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'facebook', 'instagram', 'snapchat' => true,
            default => false,
        };
    }

    public static function supportsVideoReel(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'facebook', 'instagram' => true,
            default => false,
        };
    }

    public static function supportsVideoSpotlight(string $platformSlug): bool
    {
        return strtolower($platformSlug) === 'snapchat';
    }

    public static function supportsTextPost(string $platformSlug): bool
    {
        return match (strtolower($platformSlug)) {
            'snapchat', 'tiktok', 'pinterest', 'youtube', 'instagram' => false,
            default => true,
        };
    }

    public static function supportsSavedStoryPublishing(string $platformSlug): bool
    {
        return strtolower($platformSlug) === 'snapchat';
    }

    public static function supportsStoryPublishing(string $platformSlug): bool
    {
        $slug = strtolower($platformSlug);

        return self::supportsImageStory($slug) || self::supportsVideoStory($slug);
    }

    public static function supportsReelPublishing(string $platformSlug): bool
    {
        return self::supportsVideoReel($platformSlug);
    }

    public static function supportsSpotlightPublishing(string $platformSlug): bool
    {
        return self::supportsVideoSpotlight($platformSlug);
    }

    public static function supportsVideoPublishing(string $platformSlug): bool
    {
        return self::supportsYoutubePublishing($platformSlug);
    }

    public static function supportsShortsPublishing(string $platformSlug): bool
    {
        return self::supportsYoutubePublishing($platformSlug);
    }

    public static function supportsYoutubePublishing(string $platformSlug): bool
    {
        return strtolower($platformSlug) === 'youtube';
    }

    public static function supportsPublishingType(string $platformSlug, string $publishingType): bool
    {
        $publishingType = strtolower($publishingType);

        return match ($publishingType) {
            PostTypeEnum::Story->value => self::supportsStoryPublishing($platformSlug),
            PostTypeEnum::Reel->value => self::supportsReelPublishing($platformSlug),
            PostTypeEnum::Spotlight->value => self::supportsSpotlightPublishing($platformSlug),
            PostTypeEnum::Video->value, PostTypeEnum::Shorts->value => self::supportsYoutubePublishing($platformSlug),
            PostTypeEnum::Post->value => self::supportsFeedPublishing($platformSlug),
            default => false,
        };
    }

    public static function supportsFeedPublishing(string $platformSlug): bool
    {
        $slug = strtolower($platformSlug);

        if ($slug === 'youtube') {
            return false;
        }

        if ($slug === 'snapchat') {
            return self::supportsSavedStoryPublishing($slug);
        }

        return self::supportsTextPost($slug)
            || self::supportsImagePost($slug)
            || self::supportsVideoPost($slug);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function publishingTypesByPlatform(): array
    {
        $map = [];

        foreach (PlatformEnum::cases() as $platform) {
            $map[$platform->value] = self::supportedPublishingTypes($platform->value);
        }

        return $map;
    }

    public static function requiresMediaForPost(string $platformSlug): bool
    {
        return ! self::supportsTextPost($platformSlug);
    }

    /**
     * @return list<string>
     */
    public static function supportedPublishingTypes(string $platformSlug): array
    {
        return array_values(array_filter(
            self::publishingTypes(),
            static fn (string $type) => self::supportsPublishingType($platformSlug, $type)
        ));
    }

    public static function publishingTypeLabel(string $publishingType, ?string $platformSlug = null): string
    {
        $type = PostTypeEnum::tryFrom(strtolower($publishingType));

        if ($type === null) {
            return str($publishingType)->headline()->toString();
        }

        if ($type === PostTypeEnum::Post && strtolower((string) $platformSlug) === 'snapchat') {
            return __('Saved Story');
        }

        return __($type->label());
    }

    /**
     * Zernio `platformSpecificData.contentType` for a platform + publishing type.
     */
    public static function lateContentType(string $platformSlug, string $publishingType): ?string
    {
        $slug = strtolower($platformSlug);
        $publishingType = strtolower($publishingType);

        return match ($publishingType) {
            PostTypeEnum::Story->value => 'story',
            PostTypeEnum::Reel->value => match ($slug) {
                'instagram' => 'reels',
                'facebook' => 'reel',
                default => null,
            },
            PostTypeEnum::Spotlight->value => $slug === 'snapchat' ? 'spotlight' : null,
            PostTypeEnum::Post->value => $slug === 'snapchat' ? 'saved_story' : null,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function storyPlatformSlugs(): array
    {
        return self::platformSlugsFor(static fn (string $slug) => self::supportsStoryPublishing($slug));
    }

    /**
     * @return list<PlatformEnum>
     */
    public static function storyPlatforms(): array
    {
        return self::platformsFor(static fn (string $slug) => self::supportsStoryPublishing($slug));
    }

    /**
     * @return list<PlatformEnum>
     */
    public static function reelPlatforms(): array
    {
        return self::platformsFor(static fn (string $slug) => self::supportsReelPublishing($slug));
    }

    /**
     * @return list<PlatformEnum>
     */
    public static function spotlightPlatforms(): array
    {
        return self::platformsFor(static fn (string $slug) => self::supportsSpotlightPublishing($slug));
    }

    /**
     * @return list<PlatformEnum>
     */
    private static function platformsFor(callable $predicate): array
    {
        return array_values(array_filter(
            PlatformEnum::cases(),
            static fn (PlatformEnum $platform) => $predicate($platform->value)
        ));
    }

    /**
     * @return list<string>
     */
    private static function platformSlugsFor(callable $predicate): array
    {
        return array_map(
            static fn (PlatformEnum $platform) => $platform->value,
            self::platformsFor($predicate)
        );
    }

    public static function publishingTypeSupported(
        string $platformSlug,
        string $publishingType,
        ?string $mediaType = null
    ): bool {
        if (! self::supportsPublishingType($platformSlug, $publishingType)) {
            return false;
        }

        if ($mediaType === null) {
            return true;
        }

        return self::supports($platformSlug, $mediaType, $publishingType);
    }

    public static function prohibitsMixedImageAndVideo(string $platformSlug): bool
    {
        return in_array(strtolower($platformSlug), ['x', 'twitter', 'tiktok', 'linkedin', 'facebook'], true);
    }

    public static function mixedMediaValidationError(string $platformSlug, bool $hasImage, bool $hasVideo): ?string
    {
        if (! $hasImage || ! $hasVideo) {
            return null;
        }

        if (! self::prohibitsMixedImageAndVideo($platformSlug)) {
            return null;
        }

        return PlatformContentValidator::validateMixedMedia($platformSlug, $hasImage, $hasVideo);
    }

    public static function mediaValidationError(
        string $platformSlug,
        ?string $mediaType,
        bool $hasMedia,
        string $publishingType = 'post'
    ): ?string {
        $publishingType = strtolower($publishingType);

        if (! self::supportsPublishingType($platformSlug, $publishingType)) {
            return __('This platform does not support the selected publishing type.');
        }

        $allowsImage = self::supports($platformSlug, 'image', $publishingType);
        $allowsVideo = self::supports($platformSlug, 'video', $publishingType);
        $allowsText = self::supports($platformSlug, 'text', $publishingType);

        if ($mediaType === 'image' && ! $allowsImage) {
            return __('This platform does not support images for this publishing type.');
        }

        if ($mediaType === 'video' && ! $allowsVideo) {
            return __('This platform does not support video for this publishing type.');
        }

        if (self::isVideoOnlyPublishingType($publishingType) && ! $hasMedia) {
            return __('This publishing type requires a video.');
        }

        if (! $hasMedia && ! $allowsText) {
            return __('This platform requires an image or video.');
        }

        if ($publishingType === 'story' && ! $hasMedia) {
            return __('Stories require an image or video.');
        }

        if ($allowsVideo && ! $allowsImage && ! $hasMedia) {
            return __('This platform requires a video.');
        }

        if ($allowsVideo && ! $allowsImage && $hasMedia && $mediaType !== 'video') {
            return __('This platform requires a video.');
        }

        return null;
    }

    /**
     * @return array{image: string, video: string}
     */
    public static function mediaFieldRules(string $platformSlug, string $publishingType = 'post'): array
    {
        $allowsVideo = self::supports($platformSlug, 'video', $publishingType);
        $allowsImage = self::supports($platformSlug, 'image', $publishingType);

        return [
            'image' => $allowsImage ? 'sometimes' : 'prohibited',
            'video' => ! $allowsVideo
                ? 'prohibited'
                : ((! $allowsImage && $allowsVideo) ? 'required' : 'sometimes'),
        ];
    }

    /**
     * @param  array<int>  $platformIds
     * @param  iterable<int, mixed>  $platforms
     */
    public static function validatePlatformSelection(
        array $platformIds,
        iterable $platforms,
        bool $hasImage,
        bool $hasVideo,
        string $publishingType
    ): bool {
        if (! in_array(strtolower($publishingType), self::publishingTypes(), true)) {
            return false;
        }

        $mediaType = self::resolveMediaType($hasImage, $hasVideo);
        $platformMap = collect($platforms)->keyBy('id');

        foreach ($platformIds as $platformId) {
            $platform = $platformMap->get($platformId);

            if (! $platform) {
                return false;
            }

            $slug = is_array($platform)
                ? ($platform['platform'] ?? '')
                : ($platform->platform ?? '');

            if (! self::supportsPublishingType((string) $slug, $publishingType)) {
                return false;
            }

            if ($mediaType !== 'text' && ! self::supports((string) $slug, $mediaType, $publishingType)) {
                return false;
            }

            if ($mediaType === 'text' && ! self::supports((string) $slug, 'text', $publishingType)) {
                return false;
            }
        }

        return true;
    }
}
