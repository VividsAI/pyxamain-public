<?php

namespace App\Extensions\SocialMedia\System\Services;

use Illuminate\Support\Str;

class SocialMediaLogMessageFormatter
{
    /**
     * @return array{title: string, summary: string, will_retry: bool, platform_errors: array<int, array{platform: string, message: string, status: ?string}>}
     */
    public function format(mixed $response): array
    {
        if (is_string($response)) {
            $response = ['message' => $response];
        }

        if (! is_array($response)) {
            return $this->defaultFormat();
        }

        $platformErrors = $this->collectPlatformErrors($response);
        $willRetry = $this->detectWillRetry($response, $platformErrors);

        return [
            'title'           => $this->resolveTitle($response),
            'summary'         => $this->resolveSummary($response, $platformErrors, $willRetry),
            'will_retry'      => $willRetry,
            'platform_errors' => $platformErrors,
        ];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<int, array{platform: string, message: string, status: ?string}>
     */
    private function collectPlatformErrors(array $response): array
    {
        $errors = [];
        $seen = [];

        foreach (data_get($response, 'platformResults', []) as $result) {
            if (! is_array($result)) {
                continue;
            }

            $platform = (string) data_get($result, 'platform', '');
            $technical = (string) (data_get($result, 'error') ?? data_get($result, 'errorMessage') ?? '');
            $platformError = data_get($result, 'platformError');

            if ($technical === '' && is_array($platformError)) {
                $technical = (string) (
                    $platformError['error_user_msg']
                    ?? $platformError['message']
                    ?? $platformError['error']
                    ?? ''
                );
            }

            if ($platform === '' || $technical === '') {
                continue;
            }

            $key = strtolower($platform);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $errors[] = [
                'platform' => $this->platformLabel($platform),
                'message'  => $this->humanizeError($technical, $platform),
                'status'   => data_get($result, 'status'),
            ];
        }

        $platforms = data_get($response, 'post.platforms', []);
        if (is_array($platforms)) {
            foreach ($platforms as $platform => $details) {
                if (! is_array($details)) {
                    continue;
                }

                $technical = (string) (data_get($details, 'errorMessage') ?? data_get($details, 'error') ?? '');
                if ($technical === '') {
                    continue;
                }

                $key = strtolower((string) $platform);
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $errors[] = [
                    'platform' => $this->platformLabel((string) $platform),
                    'message'  => $this->humanizeError($technical, (string) $platform),
                    'status'   => data_get($details, 'status'),
                ];
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<int, array{platform: string, message: string, status: ?string}>  $platformErrors
     */
    private function resolveTitle(array $response): string
    {
        $message = trim((string) (data_get($response, 'message') ?? ''));

        return match (true) {
            str_contains(strtolower($message), 'post created but publishing failed') => __('Couldn\'t publish your post'),
            str_contains(strtolower($message), 'platform is not connected') => __('Account not connected'),
            str_contains(strtolower($message), 'media not found') => __('Media missing'),
            str_contains(strtolower($message), 'post dont scheduled'), str_contains(strtolower($message), 'post don\'t scheduled') => __('Post wasn\'t scheduled'),
            $message !== '' && ! $this->isTechnicalMessage($message) => $message,
            default => __('Publishing failed'),
        };
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<int, array{platform: string, message: string, status: ?string}>  $platformErrors
     */
    private function resolveSummary(array $response, array $platformErrors, bool $willRetry): string
    {
        $error = trim((string) (data_get($response, 'error') ?? ''));
        if ($error !== '' && ! $this->isTechnicalMessage($error)) {
            return $error;
        }

        $message = trim((string) (data_get($response, 'message') ?? ''));
        if ($message !== '' && ! $this->isTechnicalMessage($message)) {
            return $message;
        }

        if ($platformErrors !== []) {
            if (count($platformErrors) === 1) {
                return $platformErrors[0]['message'];
            }

            return __('Your post could not be published to one or more platforms. See details below.');
        }

        if ($error !== '') {
            return $this->humanizeError($error);
        }

        if ($message !== '') {
            return $this->humanizeError($message);
        }

        if ($willRetry) {
            return __('Something went wrong while publishing. We\'ll try again automatically.');
        }

        return __('Something went wrong while publishing your post. Please try again or contact support if the issue continues.');
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<int, array{platform: string, message: string, status: ?string}>  $platformErrors
     */
    private function detectWillRetry(array $response, array $platformErrors): bool
    {
        $haystack = strtolower(implode(' ', [
            (string) data_get($response, 'error', ''),
            (string) data_get($response, 'message', ''),
        ]));

        if (str_contains($haystack, 'retried automatically') || str_contains($haystack, 'try again automatically')) {
            return true;
        }

        foreach ($platformErrors as $platformError) {
            if (in_array(strtolower((string) ($platformError['status'] ?? '')), ['pending', 'retrying'], true)) {
                return true;
            }
        }

        foreach (data_get($response, 'platformResults', []) as $result) {
            if (is_array($result) && strtolower((string) data_get($result, 'status', '')) === 'pending') {
                return true;
            }
        }

        return false;
    }

    private function humanizeError(string $technical, ?string $platform = null): string
    {
        $technical = trim($technical);
        if ($technical === '') {
            return __('Something went wrong. Please try again.');
        }

        $platformLabel = $platform ? $this->platformLabel($platform) : __('the platform');
        $lower = strtolower($technical);

        $patterns = [
            '/media upload failed.*fetch failed|fetch failed.*media upload/i' => __('We had trouble uploading your media to :platform. This is usually temporary — we\'ll try again shortly.', ['platform' => $platformLabel]),
            '/media upload failed/i' => __('We couldn\'t upload your media to :platform. Please check your image or video and try again.', ['platform' => $platformLabel]),
            '/fetch failed|network error|connection refused|econnreset|etimedout/i' => __('A connection problem occurred while reaching :platform. We\'ll try again shortly.', ['platform' => $platformLabel]),
            '/rate limit|too many requests/i' => __(':platform is receiving too many requests right now. Please wait a few minutes and try again.', ['platform' => $platformLabel]),
            '/token.*expired|expired.*token|invalid.*token|unauthorized|authentication|auth failed|forbidden/i' => __('Your :platform account connection may have expired. Reconnect it from your connected accounts.', ['platform' => $platformLabel]),
            '/not connected|platform is not connected/i' => __(':platform is not connected. Connect your account to publish.', ['platform' => $platformLabel]),
            '/media not found/i' => __('No media was found for this post. Add an image or video and try again.'),
            '/post limit|plan limit|quota/i' => __('You\'ve reached your publishing limit. Upgrade your plan or try again later.'),
            '/validation|invalid parameter|bad request/i' => __(':platform rejected this post. Check your content, media, or post settings and try again.', ['platform' => $platformLabel]),
            '/timeout|timed out/i' => __('The request to :platform timed out. Please try again.', ['platform' => $platformLabel]),
            '/internal server|service unavailable|502|503|504/i' => __(':platform is temporarily unavailable. Please try again later.', ['platform' => $platformLabel]),
        ];

        foreach ($patterns as $pattern => $friendlyMessage) {
            if (preg_match($pattern, $lower)) {
                return $friendlyMessage;
            }
        }

        if (! $this->isTechnicalMessage($technical)) {
            return $technical;
        }

        return __('Something went wrong while publishing to :platform. Please try again.', ['platform' => $platformLabel]);
    }

    private function isTechnicalMessage(string $message): bool
    {
        $lower = strtolower($message);

        if (str_contains($message, '{') || str_contains($message, 'http://') || str_contains($message, 'https://')) {
            return true;
        }

        $technicalMarkers = [
            'fetch failed',
            'econn',
            'exception',
            'stack trace',
            'undefined',
            'null pointer',
            'sqlstate',
            'curl error',
            'media upload failed:',
        ];

        foreach ($technicalMarkers as $marker) {
            if (str_contains($lower, $marker)) {
                return true;
            }
        }

        return preg_match('/^[a-z]+:\s/i', $message) === 1;
    }

    private function platformLabel(string $platform): string
    {
        $normalized = str_replace('_', '-', strtolower(trim($platform)));

        $labels = [
            'facebook'  => 'Facebook',
            'instagram' => 'Instagram',
            'x'         => 'X',
            'linkedin'  => 'LinkedIn',
            'tiktok'    => 'TikTok',
            'youtube'   => 'YouTube',
            'pinterest' => 'Pinterest',
            'threads'   => 'Threads',
            'reddit'    => 'Reddit',
            'bluesky'   => 'Bluesky',
            'snapchat'  => 'Snapchat',
            'googlebusiness' => 'Google Business',
        ];

        return $labels[$normalized] ?? Str::headline(str_replace('-', ' ', $normalized));
    }

    /**
     * @return array{title: string, summary: string, will_retry: bool, platform_errors: array<int, array{platform: string, message: string, status: ?string}>}
     */
    private function defaultFormat(): array
    {
        return [
            'title'           => __('Publishing failed'),
            'summary'         => __('Something went wrong while publishing your post. Please try again.'),
            'will_retry'      => false,
            'platform_errors' => [],
        ];
    }
}
