<?php

declare(strict_types=1);

namespace App\Extensions\SocialMediaAgent\System\Support;

use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\OpenAiParamHelper;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class OpenAiChatClient
{
    public const DEFAULT_MODEL = EntityEnum::GPT_5_4_MINI;

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{success: bool, content?: string, error?: string}
     */
    public static function complete(
        array $messages,
        ?EntityEnum $model = null,
        ?int $maxTokens = null,
        ?float $temperature = null,
        int $timeout = 60,
        ?User $user = null
    ): array {
        $model ??= self::DEFAULT_MODEL;

        if ($user !== null && ! SocialMediaAgentCreditService::hasTextCredits($user, $model)) {
            return [
                'success' => false,
                'error'   => __('You have no credits left. Please consider upgrading your plan.'),
            ];
        }

        try {
            ApiHelper::setOpenAiKey();

            $params = self::buildParams($model, $messages, $maxTokens, $temperature);

            if (self::shouldUseResponsesApi($model)) {
                $content = self::completeViaResponses($params['messages'], $model);

                if ($content === '') {
                    return [
                        'success' => false,
                        'error'   => 'Empty response from OpenAI.',
                    ];
                }

                return self::finalizeSuccess($content, $user, $model);
            }

            $content = self::completeViaChatCompletions($params, $timeout);

            if ($content === '') {
                return [
                    'success' => false,
                    'error'   => 'Empty response from OpenAI.',
                ];
            }

            return self::finalizeSuccess($content, $user, $model);
        } catch (Throwable $exception) {
            if (! self::shouldUseResponsesApi($model) && self::shouldFallbackToResponses($exception)) {
                try {
                    $params = self::buildParams($model, $messages, $maxTokens, $temperature);
                    $content = self::completeViaResponses($params['messages'], $model);

                    if ($content !== '') {
                        return self::finalizeSuccess($content, $user, $model);
                    }
                } catch (Throwable $fallbackException) {
                    Log::error('OpenAiChatClient Responses fallback failed', [
                        'model'   => $model->value,
                        'message' => $fallbackException->getMessage(),
                    ]);
                }
            }

            Log::error('OpenAiChatClient failed', [
                'model'   => $model->value,
                'message' => $exception->getMessage(),
            ]);

            return [
                'success' => false,
                'error'   => $exception->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array<string, mixed>
     */
    private static function buildParams(
        EntityEnum $model,
        array $messages,
        ?int $maxTokens,
        ?float $temperature
    ): array {
        $payload = [
            'model'    => $model->value,
            'messages' => $messages,
        ];

        if ($maxTokens !== null) {
            $payload['max_tokens'] = $maxTokens;
        }

        if ($temperature !== null) {
            $payload['temperature'] = $temperature;
        }

        return OpenAiParamHelper::sanitizeChatParams($payload);
    }

    private static function shouldUseResponsesApi(EntityEnum $model): bool
    {
        return $model->isReasoningModel() && ! str_contains($model->value, '-search');
    }

    private static function shouldFallbackToResponses(Throwable $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'not a chat model')
            || str_contains($message, 'v1/completions')
            || str_contains($message, 'Unsupported parameter');
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private static function completeViaResponses(array $messages, EntityEnum $model): string
    {
        $response = OpenAI::responses()->create(array_merge([
            'model' => $model->value,
            'input' => $messages,
        ], OpenAiParamHelper::reasoningEffortOptions($model)));

        return self::extractResponsesText($response);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private static function completeViaChatCompletions(array $params, int $timeout): string
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . ApiHelper::setOpenAiKey(),
            'Content-Type'  => 'application/json',
        ])->timeout($timeout)->post('https://api.openai.com/v1/chat/completions', $params);

        if ($response->failed()) {
            throw new \RuntimeException('OpenAI chat request failed: ' . $response->body());
        }

        return trim((string) data_get($response->json(), 'choices.0.message.content', ''));
    }

    private static function extractResponsesText(mixed $response): string
    {
        foreach ($response->output ?? [] as $item) {
            $type = is_array($item) ? ($item['type'] ?? '') : ($item->type ?? '');

            if ($type !== 'message') {
                continue;
            }

            $content = is_array($item) ? ($item['content'] ?? []) : ($item->content ?? []);

            foreach ($content as $block) {
                $blockType = is_array($block) ? ($block['type'] ?? '') : ($block->type ?? '');

                if ($blockType !== 'output_text') {
                    continue;
                }

                $text = is_array($block) ? ($block['text'] ?? '') : ($block->text ?? '');

                if ($text !== '') {
                    return trim((string) $text);
                }
            }
        }

        return '';
    }

    /**
     * @return array{success: bool, content: string}
     */
    private static function finalizeSuccess(string $content, ?User $user, EntityEnum $model): array
    {
        if ($user !== null) {
            $charge = SocialMediaAgentCreditService::chargeTextCredits($user, $content, $model);

            if (! $charge['success']) {
                return [
                    'success' => false,
                    'error'   => $charge['error'] ?? __('You have no credits left. Please consider upgrading your plan.'),
                ];
            }
        }

        return [
            'success' => true,
            'content' => $content,
        ];
    }
}
