<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Support;

use App\Extensions\SocialMedia\System\Enums\PlatformEnum;
use App\Extensions\SocialMedia\System\Enums\PostTypeEnum;

class PlatformContentValidator
{
    /**
     * @var list<string>
     */
    private const BLOCKED_MEDIA_URL_FRAGMENTS = [
        'drive.google.com',
        'docs.google.com',
        'dropbox.com',
        'dl.dropboxusercontent.com',
        '1drv.ms',
        'onedrive.live.com',
        'sharepoint.com',
        'icloud.com',
    ];

    public static function normalizeContent(string $content): string
    {
        return str_replace(["\\r\\n", "\\n", "\\r"], ["\r\n", "\n", "\r"], $content);
    }

    public static function measureLength(string $content): int
    {
        $normalized = self::normalizeContent($content);

        return function_exists('mb_strlen')
            ? mb_strlen($normalized)
            : strlen($normalized);
    }

    public static function characterLimit(string $platformSlug, string $publishingType = 'post'): int
    {
        $platform = PlatformEnum::tryFrom(strtolower($platformSlug));

        if ($platform === null) {
            return 2000;
        }

        return $platform->contentCharacterLimit($publishingType);
    }

    public static function contentRequired(string $platformSlug, string $publishingType = 'post'): bool
    {
        $publishingType = strtolower($publishingType);

        if (in_array($publishingType, ['story', 'reel', 'spotlight', 'video', 'shorts'], true)) {
            return false;
        }

        if (strtolower($platformSlug) === 'snapchat' && $publishingType === PostTypeEnum::Post->value) {
            return false;
        }

        return true;
    }

    public static function validateContentLength(
        string $content,
        string $platformSlug,
        string $publishingType = 'post'
    ): ?string {
        $limit = self::characterLimit($platformSlug, $publishingType);
        $length = self::measureLength($content);

        if ($limit <= 0) {
            if ($length === 0 && self::contentRequired($platformSlug, $publishingType)) {
                return __('Please enter post content.');
            }

            return null;
        }

        if ($length > $limit) {
            $platform = PlatformEnum::tryFrom(strtolower($platformSlug));

            return __('Content may not be greater than :limit characters for :platform. Current length: :length.', [
                'limit'    => $limit,
                'platform' => $platform?->label() ?? $platformSlug,
                'length'   => $length,
            ]);
        }

        if ($length === 0 && self::contentRequired($platformSlug, $publishingType)) {
            return __('Please enter post content.');
        }

        return null;
    }

    /**
     * @param  iterable<int, mixed>  $platforms
     */
    public static function validateContentForPlatforms(
        string $content,
        iterable $platforms,
        string $publishingType = 'post'
    ): ?string {
        $strictestLimit = null;
        $strictestPlatform = null;

        foreach ($platforms as $platform) {
            $slug = is_array($platform)
                ? (string) ($platform['platform'] ?? '')
                : (string) ($platform->platform ?? '');

            if ($slug === '') {
                continue;
            }

            $error = self::validateContentLength($content, $slug, $publishingType);

            if ($error !== null) {
                return $error;
            }

            $limit = self::characterLimit($slug, $publishingType);

            if ($limit > 0 && ($strictestLimit === null || $limit < $strictestLimit)) {
                $strictestLimit = $limit;
                $strictestPlatform = $slug;
            }
        }

        if ($strictestLimit !== null && self::measureLength($content) > $strictestLimit) {
            $platform = PlatformEnum::tryFrom((string) $strictestPlatform);

            return __('Content exceeds the :limit character limit required for :platform.', [
                'limit'    => $strictestLimit,
                'platform' => $platform?->label() ?? $strictestPlatform,
            ]);
        }

        return null;
    }

    public static function validateMixedMedia(string $platformSlug, bool $hasImage, bool $hasVideo): ?string
    {
        if (! $hasImage || ! $hasVideo) {
            return null;
        }

        if (! PlatformPublishingCapability::prohibitsMixedImageAndVideo($platformSlug)) {
            return null;
        }

        $platform = PlatformEnum::tryFrom(strtolower($platformSlug));

        return __(':platform does not allow images and video in the same post.', [
            'platform' => $platform?->label() ?? $platformSlug,
        ]);
    }

    public static function normalizeMediaReference(string $url): string
    {
        $url = trim($url);

        if ($url !== '' && ! str_starts_with($url, '/') && ! str_contains($url, '://')) {
            if (str_starts_with($url, 'uploads/') || str_starts_with($url, 'storage/')) {
                return '/'.$url;
            }
        }

        return $url;
    }

    public static function isAppRelativeMediaPath(string $url): bool
    {
        $url = self::normalizeMediaReference($url);

        return str_starts_with($url, '/')
            && ! str_contains($url, '://')
            && ! str_contains($url, '..');
    }

    public static function absolutizeMediaUrl(string $url, ?string $baseUrl = null): string
    {
        $url = self::normalizeMediaReference($url);

        if (! self::isAppRelativeMediaPath($url)) {
            return $url;
        }

        $base = rtrim($baseUrl ?? (string) config('app.url'), '/');

        return $base !== '' ? $base.$url : $url;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function absolutizePayloadMedia(array $payload, ?string $baseUrl = null): array
    {
        $mediaItems = data_get($payload, 'mediaItems');

        if (! is_array($mediaItems)) {
            return $payload;
        }

        $payload['mediaItems'] = array_map(function ($item) use ($baseUrl) {
            if (! is_array($item) || empty($item['url']) || ! is_string($item['url'])) {
                return $item;
            }

            $item['url'] = self::absolutizeMediaUrl($item['url'], $baseUrl);

            return $item;
        }, $mediaItems);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    public static function collectPayloadMediaUrls(array $payload): array
    {
        $urls = [];

        foreach (data_get($payload, 'mediaItems', []) as $item) {
            if (is_array($item) && is_string($item['url'] ?? null) && $item['url'] !== '') {
                $urls[] = $item['url'];
            }
        }

        return $urls;
    }

    public static function validateMediaUrl(?string $url, ?string $baseUrl = null): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = self::normalizeMediaReference($url);

        if (self::isAppRelativeMediaPath($url)) {
            return null;
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return __('Media URL must be a valid URL.');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return __('Media URL must use HTTPS.');
        }

        if ($scheme !== 'https') {
            return __('Media URL must use HTTPS.');
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach (self::BLOCKED_MEDIA_URL_FRAGMENTS as $fragment) {
            if (str_contains($host, $fragment)) {
                return __('This media URL is not supported. Use a direct HTTPS link to your image or video file.');
            }
        }

        return null;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public static function limitsByPlatform(): array
    {
        $limits = [];

        foreach (PlatformEnum::cases() as $platform) {
            $limits[$platform->value] = [];

            foreach (PlatformPublishingCapability::publishingTypes() as $type) {
                $limits[$platform->value][$type] = $platform->contentCharacterLimit($type);
            }
        }

        return $limits;
    }

    /**
     * @param  array<int, array{platform?: string, error?: string}>  $errors
     */
    public static function formatZernioValidationErrors(array $errors): string
    {
        if ($errors === []) {
            return __('The post could not be validated.');
        }

        return collect($errors)
            ->map(function (array $error): string {
                $platform = trim((string) ($error['platform'] ?? ''));
                $message = trim((string) ($error['error'] ?? $error['message'] ?? ''));

                if ($platform !== '' && $message !== '') {
                    return sprintf('%s: %s', ucfirst($platform), $message);
                }

                return $message !== '' ? $message : __('Validation failed.');
            })
            ->filter()
            ->implode(' ');
    }
}
