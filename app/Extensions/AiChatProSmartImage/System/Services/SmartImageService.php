<?php

declare(strict_types=1);

namespace App\Extensions\AiChatProSmartImage\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity as EntityFacade;
use App\Extensions\AiChatProSmartImage\System\Models\ChatSmartImage;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\PlanHelper;
use App\Models\Usage;
use Illuminate\Support\Facades\Log;
use Throwable;

class SmartImageService
{
    public static function isEnabled(): bool
    {
        if (! (bool) setting('ai_chat_pro_smart_image_enabled', true)) {
            return false;
        }

        $plan = PlanHelper::userPlan();

        if ($plan && ! PlanHelper::planMenuCheck($plan, 'ai_chat_pro_smart_image')) {
            return false;
        }

        return true;
    }

    public static function getMaxImages(): int
    {
        return (int) setting('ai_chat_pro_smart_image_max_images', 5);
    }

    /**
     * Search for images and return formatted result for the stream.
     * Called by AiChatProService::callFunction('search_images', ...).
     */
    public static function searchAndFormat(string $query, int $num = 5): string
    {
        if (! self::isEnabled()) {
            return '';
        }

        if (Helper::appIsDemo()) {
            return '';
        }

        try {
            $provider = setting('default_realtime', 'serper');

            // Check credit balance before searching
            if ($provider === 'serper') {
                $driver = EntityFacade::driver(EntityEnum::SERPER);
                // $driver->redirectIfNoCreditBalance(); leave the credit check off for now
            } elseif ($provider === 'openai') {
                $model = setting('openai_realtime_model', EntityEnum::GPT_4_O_SEARCH_PREVIEW->value);
                $driver = EntityFacade::driver(EntityEnum::fromSlug($model));
                // $driver->redirectIfNoCreditBalance(); leave the credit check off for now
            }

            $images = app(ImageSearchService::class)->search($query, $num);

            if (empty($images)) {
                return '';
            }

            // Deduct credits after successful search
            if (isset($driver)) {
                // $driver->input($query)->calculateCredit()->decreaseCredit();
                // Usage::getSingle()->updateWordCounts($driver->calculate());
            }

            return ':::smart-images' . "\n" . json_encode($images) . "\n" . ':::';
        } catch (Throwable $e) {
            Log::error('SmartImage: searchAndFormat failed', ['error' => $e->getMessage()]);

            return '';
        }
    }

    /**
     * Save smart images to the database for a given message.
     */
    public static function saveForMessage(int $messageId, ?int $userId, string $query, array $images): ?ChatSmartImage
    {
        if (empty($images)) {
            return null;
        }

        return ChatSmartImage::create([
            'user_id'    => $userId,
            'message_id' => $messageId,
            'query'      => $query,
            'images'     => $images,
        ]);
    }

    /**
     * Tool definition for the search_images function calling (Gemini format).
     */
    public static function geminiToolDefinition(): array
    {
        return [
            'functionDeclarations' => [
                [
                    'name'        => 'search_images',
                    'description' => 'Search for and display relevant images alongside your response. You MUST call this for any visual topic: travel, hotels, movies, TV shows, artists, celebrities, architecture, interior design, flowers, plants, fashion, animals, people, historical events, food, products, cars, sports, art, landmarks, cities, nature, landscapes. Also call when user says "show me", "examples", "inspiration", or "what does it look like". Only exception: do NOT call if user asks to generate/create/draw a new image (use generate_image for that). Do NOT call for coding, math, translation, or purely text tasks.',
                    'parameters'  => [
                        'type'       => 'object',
                        'properties' => [
                            'query' => [
                                'type'        => 'string',
                                'description' => 'The search query to find relevant images. Should be concise and descriptive.',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
        ];
    }

    /**
     * Tool definition for the search_images function calling (OpenAI format).
     */
    public static function toolDefinition(): array
    {
        return [
            'type'        => 'function',
            'name'        => 'search_images',
            'description' => 'Search for and display relevant images alongside your response. You MUST call this for any visual topic: travel, hotels, movies, TV shows, artists, celebrities, architecture, interior design, flowers, plants, fashion, animals, people, historical events, food, products, cars, sports, art, landmarks, cities, nature, landscapes. Also call when user says "show me", "examples", "inspiration", or "what does it look like". Only exception: do NOT call if user asks to generate/create/draw a new image (use generate_image for that). Do NOT call for coding, math, translation, or purely text tasks.',
            'parameters'  => [
                'type'       => 'object',
                'properties' => [
                    'query' => [
                        'type'        => 'string',
                        'description' => 'The search query to find relevant images. Should be concise and descriptive.',
                    ],
                ],
                'required' => ['query'],
            ],
        ];
    }

    /**
     * System prompt addition when smart image is enabled.
     */
    public static function systemPromptAddition(): string
    {
        return 'CRITICAL RULE — search_images: You MUST call the search_images function whenever the user\'s query involves a visual topic. Visual topics include but are not limited to: travel destinations, hotels, resorts, movies, TV shows, artists, musicians, celebrities, architecture, interior design, flowers, plants, gardens, fashion, outfits, clothing, animals, people, historical events, food, recipes, products, cars, sports, art, paintings, landmarks, cities, countries, nature, landscapes. Also call search_images when the user says "show me", "examples", "inspiration", "what does it look like", or "compare visually". You MUST call search_images BEFORE writing your text response — do not skip it. The ONLY image-related exception: if the user explicitly asks to CREATE, GENERATE, DRAW, or MAKE a new image, use generate_image instead. For non-visual queries (coding, math, debugging, translation, copywriting, definitions, technical setup, Jira tasks), do NOT call search_images. If the user says "no images" or "text only", do NOT call search_images. NEVER mention the function call in your response — images are displayed automatically by the system.';
    }
}
