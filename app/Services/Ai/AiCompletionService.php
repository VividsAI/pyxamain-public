<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Engine\Services\AnthropicService;
use App\Domains\Engine\Services\GeminiService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\OpenAiParamHelper;
use GuzzleHttp\Client;
use OpenAI as OpenAIMain;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class AiCompletionService
{
    public function completeUserOnly(string $userContent, ?EngineEnum $engine = null): string
    {
        return $this->complete('You are a helpful assistant.', $userContent, $engine);
    }

    public function complete(string $systemPrompt, string $userContent, ?EngineEnum $engine = null): string
    {
        $engine ??= Helper::defaultEngine();

        return match ($engine) {
            EngineEnum::ANTHROPIC => $this->viaAnthropic($systemPrompt, $userContent),
            EngineEnum::GEMINI    => $this->viaGemini($systemPrompt, $userContent, $engine),
            EngineEnum::DEEP_SEEK => $this->viaDeepSeek($systemPrompt, $userContent, $engine),
            EngineEnum::X_AI      => $this->viaXAi($systemPrompt, $userContent, $engine),
            default               => $this->viaOpenAi($systemPrompt, $userContent),
        };
    }

    private function viaOpenAi(string $systemPrompt, string $userContent): string
    {
        ApiHelper::setOpenAiKey();

        $model = Helper::defaultWordModel();

        if ($this->shouldUseOpenAiResponsesApi($model)) {
            return $this->viaOpenAiResponses($systemPrompt, $userContent, $model);
        }

        try {
            $result = OpenAI::chat()->create(OpenAiParamHelper::sanitizeChatParams([
                'model'    => $model->value,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userContent],
                ],
            ]));

            return $result->choices[0]->message->content ?? '';
        } catch (Throwable $e) {
            if ($this->shouldFallbackToOpenAiResponses($e)) {
                return $this->viaOpenAiResponses($systemPrompt, $userContent, $model);
            }

            throw $e;
        }
    }

    private function shouldUseOpenAiResponsesApi(EntityEnum $model): bool
    {
        return $model->isReasoningModel() && ! str_contains($model->value, '-search');
    }

    private function shouldFallbackToOpenAiResponses(Throwable $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'not a chat model')
            || str_contains($message, 'v1/completions');
    }

    private function viaOpenAiResponses(string $systemPrompt, string $userContent, EntityEnum $model): string
    {
        $response = OpenAI::responses()->create(array_merge([
            'model' => $model->value,
            'input' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ], OpenAiParamHelper::reasoningEffortOptions($model)));

        return $this->extractOpenAiResponsesText($response);
    }

    private function extractOpenAiResponsesText(mixed $response): string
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
                    return (string) $text;
                }
            }
        }

        return '';
    }

    private function viaAnthropic(string $systemPrompt, string $userContent): string
    {
        $client = app(AnthropicService::class);

        $response = $client
            ->setSystem($systemPrompt)
            ->setMessages([
                ['role' => 'user', 'content' => $userContent],
            ])
            ->setStream(false)
            ->stream();

        $body = $response->json();

        return collect($body['content'] ?? [])
            ->where('type', 'text')
            ->pluck('text')
            ->implode('');
    }

    private function viaGemini(string $systemPrompt, string $userContent, EngineEnum $engine): string
    {
        $model = $engine->getDefaultWordModel(null);

        $client = app(GeminiService::class);

        $response = $client
            ->setHistory([
                ['role' => 'user', 'parts' => [['text' => $systemPrompt . "\n\n" . $userContent]]],
            ])
            ->generateContent($model->value);

        $body = $response->json();

        return collect($body['candidates'] ?? [])
            ->pluck('content.parts')
            ->flatten(1)
            ->pluck('text')
            ->implode('');
    }

    private function viaDeepSeek(string $systemPrompt, string $userContent, EngineEnum $engine): string
    {
        ApiHelper::setDeepseekKey();

        $model = $engine->getDefaultWordModel(null);
        $apiKey = config('deepseek.api_key');

        $response = (new Client([
            'connect_timeout' => 30,
            'timeout'         => (int) config('deepseek.request_timeout', 300),
        ]))->post('https://api.deepseek.com/chat/completions', [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => "Bearer {$apiKey}",
            ],
            'json' => [
                'model'    => $model->value,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userContent],
                ],
                'stream' => false,
            ],
        ]);

        $body = json_decode($response->getBody()->getContents(), true);

        return $body['choices'][0]['message']['content'] ?? '';
    }

    private function viaXAi(string $systemPrompt, string $userContent, EngineEnum $engine): string
    {
        $apiKey = ApiHelper::setXAiKey();
        $model = $engine->getDefaultWordModel(null);

        $client = OpenAIMain::factory()
            ->withApiKey($apiKey)
            ->withBaseUri('https://api.x.ai/v1')
            ->make();

        $result = $client->chat()->create([
            'model'    => $model->value,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ]);

        return $result->choices[0]->message->content ?? '';
    }
}
