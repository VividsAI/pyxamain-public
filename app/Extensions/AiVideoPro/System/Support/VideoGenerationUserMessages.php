<?php

declare(strict_types=1);

namespace App\Extensions\AiVideoPro\System\Support;

/**
 * Maps provider / API error strings to user-facing video generation messages.
 */
class VideoGenerationUserMessages
{
    public static function map(?string $technicalError): string
    {
        if ($technicalError === null || trim($technicalError) === '') {
            return __('Video generation failed. Please try again.');
        }

        $message = self::sanitize(trim($technicalError));

        foreach (self::patternRules() as $pattern => $friendlyMessage) {
            if (preg_match($pattern, $message)) {
                return $friendlyMessage;
            }
        }

        if (preg_match('/^PUBLIC_ERROR_/i', $message) || preg_match('/\bPUBLIC_ERROR_/i', $message)) {
            return self::mapPublicErrorCode($message);
        }

        if (preg_match('/^[A-Z][A-Z0-9_]{10,}$/', $message)) {
            return self::withCreditsRefunded(__('Video generation was blocked by the provider. Please try a different prompt or image.'));
        }

        if (preg_match('/[a-z]/', $message) && ! preg_match('/^[A-Z0-9_]+$/', $message)) {
            return $message;
        }

        return __('Video generation failed. Please try again or contact support.');
    }

    private static function sanitize(string $message): string
    {
        $message = preg_replace('/\s*\([A-Z]?\d+\)(?:\s*\([^)]+\))?\s*$/', '', $message) ?? $message;

        foreach ([
            '/^Prediction failed:\s*/i',
            '/^Async prediction failed:\s*/i',
            '/^ModelError:\s*/i',
        ] as $pattern) {
            $message = preg_replace($pattern, '', $message) ?? $message;
        }

        return trim($message);
    }

    public static function withCreditsRefunded(string $message): string
    {
        if (self::messageMentionsCreditsRefunded($message)) {
            return $message;
        }

        return rtrim($message, '.') . '. ' . self::creditsRefundedLabel();
    }

    public static function creditsRefundedLabel(): string
    {
        return __('No credits deducted.');
    }

    public static function messageMentionsCreditsRefunded(string $message): bool
    {
        return (bool) preg_match('/no\s+credits?\s+deducted/i', $message);
    }

    private static function mapPublicErrorCode(string $code): string
    {
        $upper = strtoupper($code);

        if (str_contains($upper, 'PROMINENT_PEOPLE') || str_contains($upper, 'CELEBRITY')) {
            return self::withCreditsRefunded(
                __('This request was blocked because the image or prompt may depict a recognizable public figure. Please use a different image or prompt.')
            );
        }

        if (str_contains($upper, 'CHILD') || str_contains($upper, 'MINOR')) {
            return self::withCreditsRefunded(
                __('This request was blocked by the provider safety filters. Please use a different image or prompt.')
            );
        }

        if (
            str_contains($upper, 'SEXUAL')
            || str_contains($upper, 'VIOLENCE')
            || str_contains($upper, 'VIOLENT')
            || str_contains($upper, 'TOXIC')
            || str_contains($upper, 'PROHIBITED')
            || str_contains($upper, 'SAFETY')
            || str_contains($upper, 'POLICY')
            || str_contains($upper, 'MODERATION')
            || str_contains($upper, 'HARM')
        ) {
            return self::withCreditsRefunded(
                __('Your content was rejected by the provider safety filters. Please modify your prompt or use different media.')
            );
        }

        return self::withCreditsRefunded(
            __('Video generation was blocked by the provider. Please try a different prompt or image.')
        );
    }

    /**
     * @return array<string, string>
     */
    private static function patternRules(): array
    {
        return [
            '/internal\s+error.*try\s+again\s+later/i' => __('Due to high demand, the AI model provider is temporarily not available. Please try again shortly. No credits deducted.'),
            '/no available client with a paid subscription/i' => __('Connection was not established.'),
            '/subscription/i' => __('Connection was not established.'),
            '/account.*issues/i' => __('Connection was not established.'),
            '/account.*not.*active/i' => __('Connection was not established.'),
            '/connection.*failed/i' => __('Connection was not established. Please try again.'),
            '/timeout/i' => __('Request timed out. Please try again.'),
            '/rate.*limit/i' => __('Too many requests. Please wait a moment and try again.'),
            '/quota.*exceeded/i' => __('Service quota exceeded. Please try again later.'),
            '/unauthorized/i' => __('Authentication failed. Please check your API configuration.'),
            '/invalid.*key/i' => __('Authentication failed. Please check your API configuration.'),
            '/forbidden/i' => __('Access denied. Please check your permissions.'),
            '/prompt.*not.*allowed/i' => self::withCreditsRefunded(__('Your prompt was rejected. Please try a different prompt.')),
            '/flagged.*violat.*(?:content\s+)?polic/i' => self::withCreditsRefunded(__('Your prompt was flagged as violating content policies. Please try a different prompt.')),
            '/violat.*content.*polic/i' => self::withCreditsRefunded(__('Your content violates policy. Please modify your prompt.')),
            '/content.*policy/i' => self::withCreditsRefunded(__('Content violates policy. Please modify your prompt.')),
            '/moderation.*failed/i' => self::withCreditsRefunded(__('Content violates policy. Please modify your prompt.')),
            '/prediction\s+failed|modelerror|async\s+prediction\s+failed/i' => self::withCreditsRefunded(__('The input was invalid. Please try a different prompt or image.')),
            '/input was invalid/i' => self::withCreditsRefunded(__('The input was invalid. Please try a different prompt or image.')),
            '/field required/i' => __('Video generation request failed. Please try again later.'),
            '/body.*prompt.*required/i' => __('Video generation request failed. Please try again later.'),
            '/internal.*server.*error/i' => __('Service temporarily unavailable. Please try again later.'),
            '/service.*unavailable/i' => __('Service temporarily unavailable. Please try again later.'),
            '/video generation completed but no video url/i' => __('Generation completed but no video was returned. Please try again.'),
        ];
    }
}
