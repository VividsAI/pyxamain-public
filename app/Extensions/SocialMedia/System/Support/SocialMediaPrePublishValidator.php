<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Support;

use App\Services\LateManager;

class SocialMediaPrePublishValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: true}|array{
     *     ok: false,
     *     status: string,
     *     message: string,
     *     http_status: int,
     *     validation_errors?: array<int, array<string, mixed>>,
     *     warnings?: array<int, array<string, mixed>>
     * }
     */
    public static function validate(LateManager $late, array $payload, ?string $mediaUrl, ?string $baseUrl = null): array
    {
        $payload = PlatformContentValidator::absolutizePayloadMedia($payload, $baseUrl);

        $mediaUrls = PlatformContentValidator::collectPayloadMediaUrls($payload);

        if ($mediaUrl !== null && $mediaUrl !== '') {
            $mediaUrls[] = $mediaUrl;
        }

        foreach (array_unique($mediaUrls) as $url) {
            $localMediaError = PlatformContentValidator::validateMediaUrl($url, $baseUrl);

            if ($localMediaError !== null) {
                return self::fail('error', $localMediaError, 422);
            }
        }

        $validation = $late->validatePostContent($payload);

        if (! ($validation['success'] ?? false)) {
            $status = (int) ($validation['status'] ?? 0);

            if ($status === 429) {
                return self::fail(
                    'rate_limit',
                    $validation['message'] ?? __('Rate limit exceeded. Please wait a moment and try again.'),
                    429
                );
            }

            if ($status === 0 || $status >= 500) {
                return ['ok' => true];
            }

            return self::fail(
                'error',
                $validation['message'] ?? __('Post validation failed.'),
                422
            );
        }

        if (($validation['valid'] ?? true) === false) {
            $errors = is_array($validation['errors'] ?? null) ? $validation['errors'] : [];

            return [
                'ok'                => false,
                'status'            => 'error',
                'message'           => PlatformContentValidator::formatZernioValidationErrors($errors),
                'http_status'       => 422,
                'validation_errors' => $errors,
                'warnings'          => $validation['warnings'] ?? [],
            ];
        }

        return ['ok' => true];
    }

    /**
     * @return array{ok: false, status: string, message: string, http_status: int}
     */
    private static function fail(string $status, string $message, int $httpStatus): array
    {
        return [
            'ok'          => false,
            'status'      => $status,
            'message'     => $message,
            'http_status' => $httpStatus,
        ];
    }
}
