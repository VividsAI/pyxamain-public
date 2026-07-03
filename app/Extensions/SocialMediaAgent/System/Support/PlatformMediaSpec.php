<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

class PlatformMediaSpec
{
    /**
     * Recommended Kie GPT Image 2 aspect ratio for a platform + publishing type.
     */
    public static function imageAspectRatio(?string $platformSlug, string $publishingType = 'post'): string
    {
        $platform = strtolower(trim((string) $platformSlug));
        $publishingType = strtolower(trim($publishingType));

        if ($publishingType === 'story') {
            return match ($platform) {
                'facebook', 'instagram', 'tiktok', 'snapchat' => '9:16',
                default => '9:16',
            };
        }

        return match ($platform) {
            'pinterest' => '2:3',
            'instagram', 'threads' => '4:5',
            'snapchat' => '9:16',
            'googlebusiness' => '4:3',
            'facebook', 'linkedin', 'bluesky', 'reddit' => '1:1',
            'x' => '16:9',
            default => '1:1',
        };
    }

    /**
     * Recommended Kie Veo aspect ratio for a platform + publishing type.
     */
    public static function videoAspectRatio(?string $platformSlug, string $publishingType = 'post'): string
    {
        $platform = strtolower(trim((string) $platformSlug));
        $publishingType = strtolower(trim($publishingType));

        if ($publishingType === 'story') {
            return match ($platform) {
                'facebook', 'instagram', 'tiktok', 'snapchat' => '9:16',
                default => '9:16',
            };
        }

        if ($publishingType === 'shorts' || ($publishingType === 'video' && $platform === 'youtube')) {
            return $publishingType === 'shorts' ? '9:16' : '16:9';
        }

        return match ($platform) {
            'youtube', 'facebook', 'linkedin', 'x' => '16:9',
            'pinterest' => '2:3',
            'tiktok', 'instagram', 'threads', 'reddit', 'snapchat' => '9:16',
            default => '9:16',
        };
    }

    /**
     * Best shared image aspect ratio when the same asset must work on every selected platform.
     */
    public static function compatibleImageAspectRatio(array $platformSlugs, string $publishingType = 'post'): string
    {
        $slugs = array_values(array_filter(array_map(
            static fn ($slug) => strtolower(trim((string) $slug)),
            $platformSlugs
        )));

        if ($slugs === []) {
            return '1:1';
        }

        if ($publishingType === 'story') {
            return '9:16';
        }

        if (in_array($publishingType, ['reel', 'spotlight'], true)) {
            return '9:16';
        }

        $ratios = array_map(
            static fn (string $slug) => self::imageAspectRatio($slug, $publishingType),
            $slugs
        );

        $unique = array_values(array_unique($ratios));

        if (count($unique) === 1) {
            return $unique[0];
        }

        // 1:1 is widely accepted (Pinterest, Facebook, Instagram feed, etc.)
        if (in_array('1:1', $unique, true)) {
            return '1:1';
        }

        return self::imageAspectRatio($slugs[0], $publishingType);
    }

    /**
     * Best shared video aspect ratio when the same asset must work on every selected platform.
     */
    public static function compatibleVideoAspectRatio(array $platformSlugs, string $publishingType = 'post'): string
    {
        $slugs = array_values(array_filter(array_map(
            static fn ($slug) => strtolower(trim((string) $slug)),
            $platformSlugs
        )));

        if ($slugs === []) {
            return '9:16';
        }

        if ($publishingType === 'story') {
            return '9:16';
        }

        if (in_array($publishingType, ['reel', 'spotlight', 'shorts'], true)) {
            return '9:16';
        }

        if ($publishingType === 'video' && count($slugs) === 1 && $slugs[0] === 'youtube') {
            return '16:9';
        }

        $ratios = array_map(
            static fn (string $slug) => self::videoAspectRatio($slug, $publishingType),
            $slugs
        );

        $unique = array_values(array_unique($ratios));

        if (count($unique) === 1) {
            return $unique[0];
        }

        $hasLandscape = (bool) array_intersect($unique, ['16:9', '2:3']);
        $hasVertical = in_array('9:16', $unique, true);

        if ($hasLandscape && $hasVertical) {
            // Mixed short-form + landscape platforms: prefer vertical for broader social reach.
            return '9:16';
        }

        return self::videoAspectRatio($slugs[0], $publishingType);
    }

    public static function imagePromptGuidance(?string $platformSlug, string $publishingType = 'post'): string
    {
        $platform = strtolower(trim((string) $platformSlug));
        $publishingType = strtolower(trim($publishingType));
        $aspectRatio = self::imageAspectRatio($platform, $publishingType);

        $platformLabel = $platform !== '' ? ucfirst(str_replace('-', ' ', $platform)) : 'social media';

        return "Optimize the visual composition for {$platformLabel} {$publishingType} format (aspect ratio {$aspectRatio}).";
    }

    /**
     * @param  array<int, string>  $platformSlugs
     */
    public static function multiPlatformImageGuidance(array $platformSlugs, string $publishingType = 'post'): string
    {
        $slugs = array_values(array_filter(array_map(
            static fn ($slug) => strtolower(trim((string) $slug)),
            $platformSlugs
        )));

        if ($slugs === []) {
            return '';
        }

        if (count($slugs) === 1) {
            return self::imagePromptGuidance($slugs[0], $publishingType);
        }

        $labels = array_map(
            static fn (string $slug) => ucfirst(str_replace('-', ' ', $slug)),
            $slugs
        );

        $aspectRatio = self::compatibleImageAspectRatio($slugs, $publishingType);

        return 'Design imagery that works across ' . implode(', ', $labels)
            . " (shared aspect ratio {$aspectRatio}). Keep key subjects centered and avoid edge-heavy composition.";
    }

    /**
     * @return array<int, string>
     */
    public static function platformSlugsForAgent(mixed $agent): array
    {
        if (! is_object($agent) || ! method_exists($agent, 'platforms')) {
            return [];
        }

        return $agent->platforms()
            ->pluck('platform')
            ->filter()
            ->map(static fn ($slug) => strtolower((string) $slug))
            ->values()
            ->all();
    }
}
