<?php

namespace App\Extensions\SocialMedia\System\Enums;

use App\Extensions\SocialMedia\System\Models\SocialMediaPlatform;
use Illuminate\Support\Facades\Auth;

enum PlatformEnum: string
{
    case facebook = 'facebook';

    case x = 'x';

    case instagram = 'instagram';

    case linkedin = 'linkedin';

    case tiktok = 'tiktok';

    case youtube = 'youtube';

    case pinterest = 'pinterest';

    case threads = 'threads';

    case reddit = 'reddit';

    case bluesky = 'bluesky';

    case snapchat = 'snapchat';

    case googlebusiness = 'googlebusiness';

    public function contentCharacterLength(?string $publishingType = null): int
    {
        return $this->contentCharacterLimit($publishingType ?? PostTypeEnum::Post->value);
    }

    public function contentCharacterLimit(string $publishingType = 'post'): int
    {
        $publishingType = strtolower($publishingType);

        if ($this === self::snapchat) {
            return match ($publishingType) {
                PostTypeEnum::Story->value => 0,
                PostTypeEnum::Post->value => 45,
                PostTypeEnum::Spotlight->value => 160,
                default => 160,
            };
        }

        if ($this === self::reddit && $publishingType === PostTypeEnum::Post->value) {
            return 300;
        }

        return match ($this) {
            self::facebook  => 63206,
            self::instagram => 2200,
            self::x         => 280,
            self::linkedin  => 3000,
            self::tiktok    => 2200,
            self::youtube   => 5000,
            self::pinterest => 500,
            self::threads   => 500,
            self::bluesky   => 300,
            self::googlebusiness => 1500,
            default => 2000,
        };
    }

    public static function toArray(): array
    {
        return [
            self::facebook->value,
            self::instagram->value,
            self::x->value,
            self::linkedin->value,
            self::tiktok->value,
            self::youtube->value,
            self::pinterest->value,
            self::threads->value,
            self::reddit->value,
            self::bluesky->value,
            self::snapchat->value,
            self::googlebusiness->value,
        ];
    }

    public static function all(): array
    {
        return [
            self::facebook,
            self::instagram,
            self::x,
            self::linkedin,
            self::tiktok,
            self::youtube,
            self::pinterest,
            self::threads,
            self::reddit,
            self::bluesky,
            self::snapchat,
            self::googlebusiness,
        ];
    }

    public function platform()
    {
        $platforms = SocialMediaPlatform::query()
            ->where('user_id', Auth::id())
            ->whereIn('platform', array_values(self::all()))
            ->orderByDesc('expires_at')
            ->get();

        return match ($this) {
            self::facebook  => $platforms->where('platform', self::facebook->value)->first(),
            self::instagram => $platforms->where('platform', self::instagram->value)->first(),
            self::x         => $platforms->where('platform', self::x->value)->first(),
            self::linkedin  => $platforms->where('platform', self::linkedin->value)->first(),
            self::tiktok    => $platforms->where('platform', self::tiktok->value)->first(),
            self::youtube   => $platforms->where('platform', self::youtube->value)->first(),
            self::pinterest => $platforms->where('platform', self::pinterest->value)->first(),
            self::threads   => $platforms->where('platform', self::threads->value)->first(),
            self::reddit    => $platforms->where('platform', self::reddit->value)->first(),
            self::bluesky   => $platforms->where('platform', self::bluesky->value)->first(),
            self::snapchat  => $platforms->where('platform', self::snapchat->value)->first(),
            self::googlebusiness => $platforms->where('platform', self::googlebusiness->value)->first(),
        };
    }

    public function credentials(): array
    {
        return match ($this) {
            self::facebook => [
                'facebook_app_id'         => setting('FACEBOOK_APP_ID'),
                'facebook_app_secret'     => setting('FACEBOOK_APP_SECRET'),
                //                'facebook_webhook_secret' => setting('FACEBOOK_WEBHOOK_SECRET', 'default-password'),
            ],
            self::instagram => [
                'instagram_app_id'         => setting('INSTAGRAM_APP_ID'),
                'instagram_app_secret'     => setting('INSTAGRAM_APP_SECRET'),
                'instagram_webhook_secret' => setting('INSTAGRAM_WEBHOOK_SECRET', 'default-password'),
            ],
            self::x => [
                //                'x_app_id'              => setting('X_APP_ID'),
                'x_api_key'             => setting('X_API_KEY'),
                'x_api_secret'          => setting('X_API_SECRET'),
                'x_access_token'        => setting('X_ACCESS_TOKEN'),
                'x_access_token_secret' => setting('X_ACCESS_TOKEN_SECRET'),
                'x_client_id'           => setting('X_CLIENT_ID'),
                'x_client_secret'       => setting('X_CLIENT_SECRET'),
            ],
            self::linkedin => [
                'linkedin_app_id'     => setting('LINKEDIN_APP_ID'),
                'linkedin_app_secret' => setting('LINKEDIN_APP_SECRET'),
            ],
            self::tiktok => [
                'tiktok_app_id'       => setting('TIKTOK_APP_ID'),
                'tiktok_app_key'      => setting('TIKTOK_APP_KEY'),
                'tiktok_app_secret'   => setting('TIKTOK_APP_SECRET'),
            ],
            self::youtube => [
                'youtube_client_id'     => setting('YOUTUBE_CLIENT_ID'),
                'youtube_client_secret' => setting('YOUTUBE_CLIENT_SECRET'),
            ],
            self::pinterest => [
                'pinterest_app_id'     => setting('PINTEREST_APP_ID'),
                'pinterest_app_secret' => setting('PINTEREST_APP_SECRET'),
            ],
            self::threads => [
                'threads_app_id'     => setting('THREADS_APP_ID'),
                'threads_app_secret' => setting('THREADS_APP_SECRET'),
            ],
            self::reddit => [
                'reddit_app_id'     => setting('REDDIT_APP_ID'),
                'reddit_app_secret' => setting('REDDIT_APP_SECRET'),
            ],
            self::bluesky => [
                'bluesky_app_id'     => setting('BLUESKY_APP_ID'),
                'bluesky_app_secret' => setting('BLUESKY_APP_SECRET'),
            ],
            self::snapchat => [
                'snapchat_app_id'     => setting('SNAPCHAT_APP_ID'),
                'snapchat_app_secret' => setting('SNAPCHAT_APP_SECRET'),
            ],
            self::googlebusiness => [
                'googlebusiness_client_id'     => setting('GOOGLEBUSINESS_CLIENT_ID'),
                'googlebusiness_client_secret' => setting('GOOGLEBUSINESS_CLIENT_SECRET'),
            ],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::facebook  => 'Facebook',
            self::instagram => 'Instagram',
            self::x         => 'X',
            self::linkedin  => 'LinkedIn',
            self::tiktok    => 'TikTok',
            self::youtube   => 'YouTube',
            self::pinterest => 'Pinterest',
            self::threads   => 'Threads',
            self::reddit    => 'Reddit',
            self::bluesky   => 'Bluesky',
            self::snapchat  => 'Snapchat',
            self::googlebusiness => 'Google Business',
        };
    }
}
