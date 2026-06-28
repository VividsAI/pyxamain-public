<?php

namespace App\Services\Stream;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Engine\Services\AnthropicService;
use App\Domains\Engine\Services\GeminiService;
use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Enums\BedrockEngine;
use App\Enums\AiImageStatusEnum;
use App\Extensions\AIChatPro\System\Services\AiChatProService;
use App\Extensions\AiChatProEntityHighlight\System\Services\EntityHighlightService;
use App\Extensions\AIChatProFileChat\System\Services\AIFileChatService;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Extensions\AiChatProImageChat\System\Services\AIChatImageService;
use App\Extensions\AIChatProSkills\System\Services\SkillToolService;
use App\Extensions\AiChatProSmartImage\System\Services\SmartImageService;
use App\Extensions\MultiModel\System\Services\MultiModelCreditService;
use App\Extensions\AzureOpenai\System\Services\AzureOpenaiService;
use App\Extensions\OpenRouter\System\Services\RouterAiService;
use App\Extensions\SocialMediaAgent\System\Services\Chat\SocialMediaAgentChatService;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\MarketplaceHelper;
use App\Helpers\Classes\OpenAiParamHelper;
use App\Http\Controllers\AIController;
use App\Models\Setting;
use App\Models\SettingTwo;
use App\Models\Usage;
use App\Models\User;
use App\Models\UserOpenai;
use App\Models\UserOpenaiChat;
use App\Models\UserOpenaiChatMessage;
use App\Services\Ai\AiCompletionService;
use App\Services\Ai\OpenAI\FileSearchService;
use App\Services\Assistant\AssistantService;
use App\Services\Bedrock\BedrockRuntimeService;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use JsonException;
use OpenAI as OpenAIMain;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\Responses\CreateResponse;
use OpenAI\Responses\Responses\Streaming\Error as OpenAiStreamError;
use OpenAI\Responses\Responses\Output\OutputFunctionToolCall;
use OpenAI\Responses\Responses\Streaming\OutputTextDone;
use OpenAI\Responses\Responses\Output\OutputMessage;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StreamService
{
    public bool $guest = false;

    private string $tempChatSessionKey = 'temp_chat_history_';

    public bool $tempChatActive = false;

    public bool $isFirstMessage = false;

    public bool $shouldGenerateSuggestions = false;

    private bool $entityHighlightsEnabled = false;

    private bool $isCouncilSubRequest = false;

    private bool $entityBlockSuppressed = false;

    private bool $titleEmitted = false;

    private string $titleBuffer = '';

    private string $suggestionsBuffer = '';

    private Collection $autoSkills;

    private array $usedSkills = [];

    /** @var list<string> Registered use_skill_* tool names preempted because instructions were injected */
    private array $skillsInjectedViaInstructions = [];

    public function __construct(
        Setting $setting,
        SettingTwo $settingTwo,
    ) {
        $this->autoSkills = collect();
        match (setting('default_ai_engine', EngineEnum::OPEN_AI->value)) {
            EngineEnum::ANTHROPIC->value => ApiHelper::setAnthropicKey($setting),
            EngineEnum::GEMINI->value    => ApiHelper::setGeminiKey($setting),
            EngineEnum::X_AI->value      => ApiHelper::setXAiKey($setting),
            default                      => ApiHelper::setOpenAiKey($setting),
        };
    }

    public function prepareStreamEnvironment(): void
    {
        if (function_exists('ini_set')) {
            @ini_set('output_buffering', 'off');
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');
        }

        if (function_exists('ob_implicit_flush')) {
            ob_implicit_flush(true);
        }

        while (ob_get_level() > 0) {
            if (! @ob_end_flush()) {
                break;
            }
        }
    }

    public function safeFlush(): void
    {
        if (function_exists('ob_flush')) {
            @ob_flush();
        }
        if (function_exists('flush')) {
            @flush();
        }
    }

    /**
     * Emit the skills_used SSE event if any skills were used.
     */
    private bool $skillsEmitted = false;

    private function emitUsedSkills(): void
    {
        if (empty($this->usedSkills) || $this->skillsEmitted) {
            return;
        }

        $this->skillsEmitted = true;

        echo PHP_EOL;
        echo "event: skills_used\n";
        echo 'data: ' . json_encode(['skills' => $this->usedSkills]);
        echo "\n\n";
        $this->safeFlush();
    }

    /**
     * Skills that still need use_skill_* tool registration (instructions not injected preemptively).
     */
    private function skillsCollectionForToolCalls(): Collection
    {
        if ($this->autoSkills->isEmpty()) {
            return $this->autoSkills;
        }

        if ($this->skillsInjectedViaInstructions === []) {
            return $this->autoSkills;
        }

        return $this->autoSkills->filter(function ($skill): bool {
            $slug = trim((string) ($skill->slug ?? ''));
            if ($slug === '') {
                return true;
            }

            return ! in_array(SkillToolService::slugToFunctionName($slug), $this->skillsInjectedViaInstructions, true);
        })->values();
    }

    /**
     * Emit a stream data chunk, filtering out title/suggestions JSON.
     * Entity-highlight blocks are streamed through and stripped by the frontend.
     */
    private function emitStreamChunk(string $messageFix): void
    {
        if (! $this->titleEmitted && $this->isFirstMessage) {
            $this->titleBuffer .= $messageFix;

            if (preg_match('/\{"title"\s*:\s*"[^"]*"[^}]*\}/', $this->titleBuffer)) {
                $this->titleEmitted = true;
                $clean = preg_replace('/^\s*(```[\w]*\s*(<br\s*\/?>|\s)*)?\{"title"\s*:\s*"[^"]*"[^}]*\}\s*(```\s*)?(<br\s*\/?>|\s)*/i', '', $this->titleBuffer);
                $this->titleBuffer = '';
                if ($clean === '') {
                    return;
                }
                $messageFix = $clean;
            } else {
                return;
            }
        }

        // Once we've entered an entity block (:::entity-highlights), suppress ALL chunks
        // until the closing ::: arrives, then continue suppressing through suggestions JSON.
        if ($this->entityBlockSuppressed) {
            $this->suggestionsBuffer .= $messageFix;

            // Check for closing ::: followed by suggestions JSON completing
            if (preg_match('/:::[^:]*\{[^{]*"suggestions"\s*:.*\}\s*$/s', $this->suggestionsBuffer)) {
                $this->suggestionsBuffer = '';
                $this->entityBlockSuppressed = false;

                return;
            }

            // Check for closing ::: with no more content expected (no suggestions)
            if (! $this->shouldGenerateSuggestions && preg_match('/\]\s*(<br\s*\/?>|\n)*\s*:::\s*(<br\s*\/?>|\s)*$/s', $this->suggestionsBuffer)) {
                $this->suggestionsBuffer = '';
                $this->entityBlockSuppressed = false;

                return;
            }

            return;
        }

        if ($this->shouldGenerateSuggestions || $this->entityHighlightsEnabled) {
            // Buffer content that might be a suggestions heading or JSON block.
            $this->suggestionsBuffer .= $messageFix;

            // Check if buffer contains ::: entity-highlights marker — enter suppression mode
            if (str_contains($this->suggestionsBuffer, ':::') && (str_contains($this->suggestionsBuffer, 'entity') || preg_match('/"text"\s*:/', $this->suggestionsBuffer))) {
                $clean = (string) preg_replace('/\s*(<br\s*\/?>|\n)*\s*:::[\s\S]*$/si', '', $this->suggestionsBuffer);
                $this->entityBlockSuppressed = true;
                $this->suggestionsBuffer = '';
                if ($clean === '') {
                    return;
                }
                $messageFix = $clean;
            }
            // Check if buffer contains a complete JSON-like block ending with } — strip it
            elseif (preg_match('/\{\s*"[^"]+"/s', $this->suggestionsBuffer) && str_contains($this->suggestionsBuffer, '}')) {
                $clean = (string) preg_replace('/\s*(<br\s*\/?>|\n)*\s*,*\s*(```[\w]*\s*(<br\s*\/?>|\s)*)?\[?\s*\{[\s\S]*\}\s*\]?\s*,*\s*(```\s*)?(<br\s*\/?>|\s)*$/si', '', $this->suggestionsBuffer);
                $this->suggestionsBuffer = '';
                if ($clean === '') {
                    return;
                }
                $messageFix = $clean;
            }
            // Check if buffer ends with potential suggestions/entities heading, partial metadata JSON, or ::: block — keep buffering
            elseif (preg_match('/(?:^|<br\s*\/?>|\n)\s*(?:#{1,3}\s*)?(?:\*{0,2})Entit(?:y|ies)\s*\S*\s*$/i', $this->suggestionsBuffer)
                || $this->shouldHoldSuggestionsMetadataBuffer($this->suggestionsBuffer)
                || preg_match('/:::\s*$/s', $this->suggestionsBuffer)
                || preg_match('/:::(?!.*:::)[\s\S]{0,500}$/s', $this->suggestionsBuffer)) {
                [$prefix, $suffix] = $this->splitSuggestionsMetadataBuffer($this->suggestionsBuffer);
                if ($prefix !== '') {
                    $this->suggestionsBuffer = $suffix;
                    $this->emitStreamChunkPayload($prefix);

                    return;
                }

                return;
            }
            // No suggestions pattern detected — flush buffer as normal content
            else {
                $messageFix = $this->suggestionsBuffer;
                $this->suggestionsBuffer = '';
            }
        }

        echo PHP_EOL;
        echo "event: data\n";
        echo 'data: ' . $messageFix;
        echo "\n\n";
        $this->safeFlush();
    }

    private function emitStreamChunkPayload(string $messageFix): void
    {
        if ($messageFix === '') {
            return;
        }

        echo PHP_EOL;
        echo "event: data\n";
        echo 'data: ' . $messageFix;
        echo "\n\n";
        $this->safeFlush();
    }

    /**
     * Hold only when the tail looks like machine-parsed title/suggestions metadata, not any lone "{".
     */
    private function shouldHoldSuggestionsMetadataBuffer(string $buffer): bool
    {
        if (! preg_match('/\{\s*"(?:suggestions|title)"\s*:/s', $buffer)) {
            return false;
        }

        return ! preg_match('/\{\s*"(?:suggestions|title)"\s*:[\s\S]*\}\s*$/s', $buffer);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitSuggestionsMetadataBuffer(string $buffer): array
    {
        if (preg_match('/^(.*?)(\{\s*"(?:suggestions|title)"\s*:[\s\S]*)$/s', $buffer, $matches)) {
            return [$matches[1], $matches[2]];
        }

        return [$buffer, ''];
    }

    /**
     * Extract text from Anthropic SSE content_block_delta events.
     */
    private function extractAnthropicStreamText(object $jsonData): ?string
    {
        if (isset($jsonData->delta->text) && is_string($jsonData->delta->text) && $jsonData->delta->text !== '') {
            return $jsonData->delta->text;
        }

        return null;
    }

    /**
     * Chat replies need a higher floor than workbook/short tasks; admin setting is often set too low.
     */
    private function anthropicChatMaxTokens(): int
    {
        return max(4096, (int) setting('anthropic_max_output_length', 4096));
    }

    /**
     * Stream a chat data chunk with first-message title JSON filtering.
     */
    public function emitStreamDataChunk(string $messageFix): void
    {
        $this->emitStreamChunk($messageFix);
    }

    private function resetStreamChunkState(): void
    {
        $this->titleEmitted = false;
        $this->titleBuffer = '';
        $this->suggestionsBuffer = '';
        $this->entityBlockSuppressed = false;
    }

    /**
     * Build a history string limited to $maxChars by keeping the newest messages.
     */
    private function buildHistoryStringLimited(array $history, int $maxChars = 12000): string
    {
        if (empty($history)) {
            return '';
        }

        $parts = [];
        $len = 0;
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $msg = $history[$i];
            $role = $msg['role'] ?? 'user';
            $content = is_array($msg['content']) ? json_encode($msg['content']) : (string) ($msg['content'] ?? '');

            $piece = strtoupper($role) . ': ' . trim($content) . "\n\n";

            $pieceLen = mb_strlen($piece);

            if ($pieceLen > $maxChars) {
                $piece = strtoupper($role) . ': ' . mb_substr(trim($content), -intdiv($maxChars, 2));
                $pieceLen = mb_strlen($piece);
            }

            if ($len + $pieceLen > $maxChars) {
                break;
            }

            $parts[] = $piece;
            $len += $pieceLen;
        }

        $parts = array_reverse($parts);

        $historyString = implode('', $parts);

        if (mb_strlen($historyString) > $maxChars) {
            $historyString = '[TRUNCATED] ...' . mb_substr($historyString, -$maxChars);
        }

        return $historyString;
    }

    public function createDriver(EntityEnum $model): ?BaseDriver
    {
        if ($this->guest) {
            return Entity::driverForGuest($model);
        }

        return Entity::driver($model);
    }

    /**
     * @throws Exception
     * @throws GuzzleException
     */
    public function ChatStream(string $chat_bot, $history, $main_message, $chatParams, $ai_engine = null): ?StreamedResponse
    {
        $chat_type = $chatParams['chat_type'];
        $contain_images = $chatParams['contain_images'];
        $assistant = $chatParams['assistant'];
        $openRouter = $chatParams['openRouter'];

        // Initialize skill tracking
        $this->skillsInjectedViaInstructions = [];
        $this->autoSkills = collect($chatParams['auto_skills'] ?? []);
        $this->usedSkills = $chatParams['used_skills'] ?? [];

        // Inject instructions for every active skill tied to this request (composer selection + Auto Use).
        // Relying on tool calls alone fails silently when models don't invoke use_skill_*.
        if ($this->autoSkills->isNotEmpty()) {
            $instructionBlocks = [];
            foreach ($this->autoSkills->unique('id') as $skill) {
                $name = trim((string) ($skill->name ?? 'Skill'));
                $instructions = trim((string) ($skill->instructions ?? ''));
                if ($instructions === '') {
                    continue;
                }

                $instructionBlocks[] = "[Skill: {$name}]\n{$instructions}";
                $this->usedSkills[] = [
                    'name' => $name,
                    'slug' => (string) ($skill->slug ?? ''),
                ];

                $slug = trim((string) ($skill->slug ?? ''));
                if ($slug !== '') {
                    $this->skillsInjectedViaInstructions[] = SkillToolService::slugToFunctionName($slug);
                }
            }

            if ($instructionBlocks !== []) {
                array_unshift($history, [
                    'role'    => 'system',
                    'content' => "Apply the following skill instructions while responding:\n\n" . implode("\n\n", $instructionBlocks),
                ]);
            }
        }


        if (! $ai_engine) {
            $ai_engine = setting('default_ai_engine', EngineEnum::OPEN_AI->value);
        }

        $this->isFirstMessage = ! empty($chatParams['is_first_message']) && ! $this->tempChatActive && ! $this->guest;

        if ($this->isFirstMessage) {
            $history = $this->injectTitleInstruction($history);
        }

        $isCouncilSubRequest = (bool) request()?->input('council_sub_request', false);
        $this->isCouncilSubRequest = $isCouncilSubRequest;
        $generateImageButton = (bool) ($chatParams['generate_image_button'] ?? false);

        $this->shouldGenerateSuggestions = $chat_type === 'chatPro'
            && MarketplaceHelper::isRegistered('ai-chat-pro')
            && ! $this->tempChatActive
            && ! $isCouncilSubRequest;

        if ($this->shouldGenerateSuggestions) {
            $history = $this->injectSuggestionsInstruction($history);
        }

        // Add a focused quality instruction for Grok 4.3 in Chat Pro.
        if (
            $chat_type === 'chatPro'
            && ! $isCouncilSubRequest
            && $ai_engine === EngineEnum::X_AI->value
            && $chat_bot === EntityEnum::GROK_4_3->slug()
        ) {
            $history = $this->injectGrok43QualityInstruction($history);
        }

        // Inject smart image system prompt when feature is enabled (OpenAI and Gemini)
        if ($chat_type === 'chatPro'
            && ! $isCouncilSubRequest
            && in_array($ai_engine, [EngineEnum::OPEN_AI->value, EngineEnum::GEMINI->value], true)
            && MarketplaceHelper::isRegistered('ai-chat-pro-smart-image')
            && SmartImageService::isEnabled()) {
            $history = $this->injectSmartImageInstruction($history);
        }

        // Inject entity highlight system prompt when feature is enabled
        if ($chat_type === 'chatPro'
            && ! $isCouncilSubRequest
            && MarketplaceHelper::isRegistered('ai-chat-pro-entity-highlight')
            && EntityHighlightService::isEnabled()) {
            $history = $this->injectEntityHighlightInstruction($history);
            $this->entityHighlightsEnabled = true;
        }

        $this->resetStreamChunkState();

        if ($chat_bot === EntityEnum::AZURE_OPENAI->slug() && MarketplaceHelper::isRegistered('azure-openai')) {
            return AzureOpenaiService::azureOpenaiStream($chat_bot, $history, $main_message, $chat_type, $contain_images);
        }

        // Pre-build skill function tools early so they can be merged with extension tools
        $earlySkillTools = [];
        $skillsForTools = $this->skillsCollectionForToolCalls();
        if ($skillsForTools->isNotEmpty() && class_exists(SkillToolService::class)) {
            if ($ai_engine === EngineEnum::OPEN_AI->value) {
                $earlySkillTools = SkillToolService::openAiTools($skillsForTools);
            }
        }

      
        // File search flow for OpenAI when vector store ID is present, or user explicitly toggles file search (and it's enabled in settings)
        $fileChat = false;
        if ($chat_type === 'chatPro' && MarketplaceHelper::isRegistered('ai-chat-pro') && !($chatParams['retry_vector'] ?? false)) {
            if (! auth()->check()) {
                $this->guest = true;
            }

            $pass = false;
            if (
                MarketplaceHelper::isRegistered('ai-chat-pro-file-chat')
                && ((int) setting('chatpro_file_chat_allowed', 1) === 1)
                && (($chatParams['file_search_button'] ?? false))
            ) {
                $service = new AIFileChatService(
                    request()?->input('pdfpath'),
                    request()?->input('chat_id'),
                    request()?->input('pdfname')
                );

                $fileChat = $service->validateAndAnalyzeFile();
            }

        }

      
        if (
            (
                ($chatParams['file_search_button'] ?? false)
                && $fileChat
            )
            || ($chatParams['retry_vector'] ?? false)
        ) {
            return $this->openaiFileChat($history, $main_message);
        }

        if ($chat_type === 'chatPro-image' && MarketplaceHelper::isRegistered('ai-chat-pro-image-chat')) {
            return AIChatImageService::chatImageStream($chat_bot, $history, $main_message, $chatParams, $this);
        }

        if ($chat_type === 'socialMediaAgent' && MarketplaceHelper::isRegistered('social-media-agent')) {
            $mergedTools = array_merge(SocialMediaAgentChatService::tools(), $earlySkillTools);

            return $this->openaiChatStream($chat_bot, $history, $main_message, $chat_type, $contain_images, tools: $mergedTools, generateImageButton: $generateImageButton);
        }

        

        if (! is_null($assistant)) {
            return $this->assistantStream($chat_bot, $history, $main_message, $assistant);
        }

        if (! is_null($openRouter) && setting('open_router_status') == 1) {
            return $this->openRouterChatStream($chat_bot, $history, $main_message, $contain_images, $openRouter);
        }

        // Build skill tools for skills whose instructions were not fully injected upfront
        $skillTools = [];
        if ($skillsForTools->isNotEmpty() && class_exists(SkillToolService::class)) {
            $skillTools = match ($ai_engine) {
                EngineEnum::OPEN_AI->value   => SkillToolService::openAiTools($skillsForTools),
                EngineEnum::ANTHROPIC->value => SkillToolService::anthropicTools($skillsForTools),
                EngineEnum::GEMINI->value    => SkillToolService::geminiTools($skillsForTools),
                default                      => [],
            };
        }

        return match ($ai_engine) {
            EngineEnum::OPEN_AI->value   => $this->openaiChatStream($chat_bot, $history, $main_message, $chat_type, $contain_images, tools: ! empty($skillTools) ? $skillTools : [], generateImageButton: $generateImageButton),
            EngineEnum::ANTHROPIC->value => $this->anthropicChatStream($chat_bot, $history, $main_message, $chat_type, $contain_images),
            EngineEnum::GEMINI->value    => $this->geminiChatStream($chat_bot, $history, $main_message, $chat_type, $contain_images),
            EngineEnum::DEEP_SEEK->value => $this->deepseekChatStream($chat_bot, $history, $main_message, $contain_images),
            EngineEnum::X_AI->value      => $this->xAiChatStream($chat_bot, $history, $main_message, $chat_type, $contain_images),
            default                      => throw new Exception('Invalid AI Engine'),
        };
    }

    public function streamGeneratedImageResponse($main_message, array $chatParams): StreamedResponse
    {
        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($main_message, $chatParams) {
            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";
            $this->safeFlush();

            $prompt = trim((string) ($chatParams['prompt'] ?? ''));
            if ($prompt === '') {
                echo "event: data\n";
                echo 'data: ' . __('You must provide a prompt');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return;
            }

            try {
                $generatedOutput = (string) app(AIController::class)->generateImageWithFluxSchnell($prompt);
                if ($generatedOutput === '') {
                    $generatedOutput = (string) __('Image generation failed');
                }

                $main_message->response = $generatedOutput;
                $main_message->output = $generatedOutput;
                $main_message->words = countWords(strip_tags($generatedOutput));
                $main_message->save();

                $this->persistGeneratedImageToAiImagePro($main_message, $prompt, $generatedOutput);
            } catch (Throwable $e) {
                Log::error('streamGeneratedImageResponse failed', [
                    'message_id' => $main_message->id ?? null,
                    'chat_id' => $main_message->user_openai_chat_id ?? null,
                    'error' => $e->getMessage(),
                ]);

                $generatedOutput = (string) __('Image generation failed. Please try again.');
            }

            echo "event: data\n";
            echo 'data: ' . $generatedOutput;
            echo "\n\n";
            $this->safeFlush();

            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    private function persistGeneratedImageToAiImagePro($main_message, string $prompt, string $generatedOutput): void
    {
        if (! MarketplaceHelper::isRegistered('ai-image-pro')) {
            return;
        }

        if (! class_exists(AiImageProModel::class) || ! Schema::hasTable('ai_image_pro')) {
            return;
        }

        $images = $this->extractGeneratedImageUrls($generatedOutput);
        if (empty($images)) {
            return;
        }

        try {
            AiImageProModel::query()->create([
                'user_id'          => $main_message->user_id ?? Auth::id(),
                'guest_ip'         => request()->ip(),
                'model'            => EntityEnum::FLUX_SCHNELL->value,
                'engine'           => EngineEnum::FAL_AI->value,
                'prompt'           => $prompt,
                'params'           => [
                    'image_count' => count($images),
                    'source'      => 'chat_pro_stream_generated_image_response',
                    'chat_id'     => $main_message->user_openai_chat_id ?? null,
                    'message_id'  => $main_message->id ?? null,
                ],
                'status'           => AiImageStatusEnum::COMPLETED->value,
                'generated_images' => $images,
                'metadata'         => [
                    'source'    => 'chat_pro_stream',
                    'message_id'=> $main_message->id ?? null,
                ],
                'completed_at'     => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to persist stream-generated image into ai_image_pro', [
                'message_id' => $main_message->id ?? null,
                'chat_id'    => $main_message->user_openai_chat_id ?? null,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function extractGeneratedImageUrls(string $generatedOutput): array
    {
        $images = [];

        if (preg_match_all('/!\[[^\]]*]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $generatedOutput, $markdownMatches)) {
            $images = array_merge($images, $markdownMatches[1] ?? []);
        }

        if (preg_match_all('/\bhttps?:\/\/[^\s<>"\')]+/i', $generatedOutput, $urlMatches)) {
            $images = array_merge($images, $urlMatches[0] ?? []);
        }

        if (preg_match_all('/(?:^|[\s(])((?:\/)?uploads\/[^\s<>"\')]+)/i', $generatedOutput, $localMatches)) {
            $images = array_merge($images, $localMatches[1] ?? []);
        }

        return collect($images)
            ->map(static fn ($url) => trim((string) $url, " \t\n\r\0\x0B'\""))
            ->map(static fn ($url) => html_entity_decode($url, ENT_QUOTES))
            ->filter(static fn ($url) => $url !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function openRouterChatStream($chat_bot, $history, $main_message, $contain_images, $openRouter)
    {
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';

        if ($contain_images) {
            $driver = $this->createDriver(EntityEnum::GPT_5_4_MINI);
        } else {
            $driver = $this->createDriver(EntityEnum::fromSlug($openRouter));
        }

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($openRouter, $driver, $chat_bot, $history, &$total_used_tokens, &$output, &$responsedText, $main_message, $contain_images) {

            $chat_id = $main_message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            if (! $contain_images) {
                $historyMessages = array_filter($history, function ($item) {
                    return $item['role'] != 'system';
                });

                $service = new RouterAiService;
                $response = $service->response(last($historyMessages)['content'], $openRouter);

                foreach (explode("\n", $response) as $line) {
                    if (str_starts_with($line, 'data:')) {
                        $data = trim(substr($line, 5));
                        if ($data === '[DONE]') {
                            break;
                        }

                        $json = json_decode($data, true);

                        if (isset($json['choices'][0]['delta']['content'])) {
                            $content = $json['choices'][0]['delta']['content'];

                            if (! empty($content)) {
                                $output .= $content;
                                $responsedText .= $content;
                                $total_used_tokens += str_word_count($content);

                                $content = str_replace(["\r\n", "\r", "\n"], '<br/>', $content);
                                $this->emitStreamChunk($content);

                                if (connection_aborted()) {
                                    break;
                                }
                            }
                        }
                    }
                }
            } else {
                ApiHelper::setOpenAiKey();
                $chat_bot = EntityEnum::GPT_5_4_MINI->value;
                $stream = OpenAI::responses()->createStreamed([
                    'model'             => $chat_bot,
                    'input'             => $history,
                    'temperature'       => 1.0,
                    'stream'            => true,
                ]);
                foreach ($stream as $response) {
                    if (($response->event === 'response.output_text.delta') && isset($response->response->delta)) {
                        $text = $response->response->delta;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        if (connection_aborted()) {
                            break;
                        }
                        $this->emitStreamChunk($messageFix);
                    }
                }
            }

            $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    public function fixMessageHistory(array $history): array
    {
        $fixedHistory = [];
        $firstMessage = null;
        foreach ($history as $message) {
            if ($firstMessage === null) {
                $firstMessage = $message;
            } else {
                if ($firstMessage['role'] === $message['role']) {
                    if (is_array($message['content'])) {
                        $firstMessage['content'] = $message['content'];
                    } else {
                        $firstMessage['content'] .= ' ' . $message['content'];
                    }
                } else {
                    // Add the current message to the fixed history
                    $fixedHistory[] = $firstMessage;
                    // Start a new message
                    $firstMessage = $message;
                }
            }
        }
        if ($firstMessage !== null) {
            $fixedHistory[] = $firstMessage;
        }

        return $fixedHistory;
    }

    private function shouldExposeDeepseekReasoning(string $chatBot): bool
    {
        return $chatBot === EntityEnum::DEEPSEEK_REASONER->value;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDeepseekChatRequestBody(string $chatBot, array $history): array
    {
        $body = [
            'messages'        => $history,
            'model'           => $chatBot,
            'max_tokens'      => (int) setting('deepseek_max_output_length', 200),
            'response_format' => [
                'type' => 'text',
            ],
            'stop'           => null,
            'stream'         => true,
            'stream_options' => null,
            'temperature'    => 1,
            'top_p'          => 1,
            'tools'          => null,
            'tool_choice'    => 'none',
            'logprobs'       => false,
            'top_logprobs'   => null,
        ];

        if (! $this->shouldExposeDeepseekReasoning($chatBot)) {
            $body['thinking'] = ['type' => 'disabled'];
        }

        return $body;
    }

    private function prepareDeepseekStreamLimits(): void
    {
        ini_set('max_execution_time', '3000');
        set_time_limit(3000);
    }

    private function createDeepseekStreamClient(): Client
    {
        $streamTimeout = config('deepseek.stream_timeout', 0);

        return new Client([
            'connect_timeout' => 30,
            // 0 disables the transfer timeout so long streamed replies are not cut off.
            'timeout'         => $streamTimeout === '' || $streamTimeout === null ? 0.0 : (float) $streamTimeout,
        ]);
    }

    /**
     * DeepSeek chat/completions is text-only — keep prompts from multimodal history, drop images.
     */
    private function stripImagesFromHistoryForDeepseek(array $history): array
    {
        return array_values(array_map(static function (array $message): array {
            $content = $message['content'] ?? '';

            if (! is_array($content)) {
                return $message;
            }

            $textParts = [];

            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }

                $type = (string) ($part['type'] ?? '');

                if (in_array($type, ['input_text', 'text'], true)) {
                    $text = trim((string) ($part['text'] ?? ''));

                    if ($text !== '') {
                        $textParts[] = $text;
                    }
                }
            }

            $message['content'] = $textParts !== [] ? implode("\n", $textParts) : '';

            return $message;
        }, $history));
    }

    private function emitDeepseekStreamError(Throwable $e): void
    {
        Log::error('[deepseekChatStream] Request failed', [
            'exception' => $e::class,
            'message'   => $e->getMessage(),
        ]);

        $userMessage = match (true) {
            str_contains($e->getMessage(), 'Could not resolve host') => __('Could not reach the DeepSeek API. Please check your internet connection and try again.'),
            str_contains($e->getMessage(), 'unknown variant `image_url`') => __('DeepSeek does not support images. A vision model was required but the request could not be completed.'),
            str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'Operation timed out') => __('The DeepSeek response took too long and was interrupted. Please try again or use a shorter prompt.'),
            default => __('Something went wrong. Please try again later.'),
        };

        echo PHP_EOL;
        echo "event: data\n";
        echo 'data: ' . $userMessage;
        echo "\n\n";
        $this->safeFlush();
        echo "event: stop\n";
        echo 'data: [DONE]';
        echo "\n\n";
        $this->safeFlush();
    }

    private function deepseekChatStream($chat_bot, $history, $main_message, $contain_images): StreamedResponse
    {
        $this->prepareDeepseekStreamLimits();

        // DeepSeek API is text-only; vision fallback only when the user uploads an image now.
        if ($contain_images) {
           
            $history = $this->fixMessageHistory($history);
            $driver = $this->createDriver(EntityEnum::GPT_5_4_MINI);
        } else {
          
            $history = $this->fixMessageHistory($this->stripImagesFromHistoryForDeepseek($history));
            $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));
        }

        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';

        $this->prepareStreamEnvironment();

        return response()->stream(
            function () use ($driver, $chat_bot, $history, $main_message, $contain_images, &$total_used_tokens, &$output, &$responsedText) {
                $chat_id = $main_message->user_openai_chat_id;
                $chat = UserOpenaiChat::whereId($chat_id)->first();
                echo "event: message\n";
                echo 'data: ' . $main_message->id . "\n\n";
                if (! $driver->hasCreditBalance()) {
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }

                $this->prepareDeepseekStreamLimits();

                if ($contain_images) {
                    try {
                        ApiHelper::setOpenAiKey();
                        $stream = OpenAI::responses()->createStreamed([
                            'model'       => EntityEnum::GPT_5_4_MINI->value,
                            'input'       => $history,
                            'temperature' => 1.0,
                            'stream'      => true,
                        ]);

                        foreach ($stream as $response) {
                            if (($response->event === 'response.output_text.delta') && isset($response->response->delta)) {
                                $text = $response->response->delta;
                                $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                                $output .= $messageFix;
                                $responsedText .= $text;
                                $total_used_tokens += countWords($text);
                                if (connection_aborted()) {
                                    break;
                                }
                                $this->emitStreamChunk($messageFix);
                            }
                        }

                        $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
                    } catch (Throwable $e) {
                        $this->emitDeepseekStreamError($e);
                    }

                    return null;
                }

                try {
                    ApiHelper::setDeepseekKey();
                    $client = $this->createDeepseekStreamClient();
                    $url = 'https://api.deepseek.com/chat/completions';
                    $apikey = config('deepseek.api_key');
                    $headers = [
                        'Content-Type'  => 'application/json',
                        'Accept'        => 'application/json',
                        'Authorization' => "Bearer $apikey",
                    ];

                    $body = $this->buildDeepseekChatRequestBody($chat_bot, $history);
                    $exposeReasoning = $this->shouldExposeDeepseekReasoning($chat_bot);
                    $response = $client->post($url, [
                        'headers' => $headers,
                        'json'    => $body,
                    ]);
                $bodyStream = $response->getBody();
                $buffer = '';
                $emptyLinesAdded = false;
                while (! $bodyStream->eof()) {
                    $chunk = $bodyStream->read(1024);
                    $buffer .= $chunk;

                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $line = substr($buffer, 0, $pos);
                        $buffer = substr($buffer, $pos + 1);

                        if (str_starts_with(trim($line), 'data: ')) {
                            $json = trim(substr($line, 5)); // Remove "data: "
                            if (! empty($json)) {
                                $decoded = json_decode($json, true);
                                if (json_last_error() === JSON_ERROR_NONE) {
                                    $delta = $decoded['choices'][0]['delta'] ?? [];

                                    // Handle reasoning content (only expose for deepseek-reasoner)
                                    if ($exposeReasoning && isset($delta['reasoning_content']) && $delta['reasoning_content'] !== null) {
                                        // Add start signal if this is the first reasoning content
                                        if (! isset($reasoningStarted)) {
                                            $reasoningStarted = true;
                                            $startSignal = '[START_REASONING]';
                                            $output .= $startSignal;
                                            $responsedText .= '[START_REASONING]';

                                            echo PHP_EOL;
                                            echo "event: data\n";
                                            echo 'data: ' . $startSignal;
                                            echo "\n\n";
                                            $this->safeFlush();
                                        }

                                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $delta['reasoning_content']);
                                        $output .= $messageFix;
                                        $responsedText .= $messageFix;
                                        // $total_used_tokens += countWords($messageFix); do we calculate reasoning content?

                                        echo PHP_EOL;
                                        echo "event: data\n";
                                        echo 'data: ' . $messageFix;
                                        echo "\n\n";
                                        $this->safeFlush();
                                    }

                                    // Handle regular content
                                    if (isset($delta['content']) && $delta['content'] !== null) {
                                        // Add end signal if we were in reasoning mode
                                        if (isset($reasoningStarted)) {
                                            $endSignal = '[END_REASONING]<br/><br/>';
                                            $output .= $endSignal;
                                            $responsedText .= "[END_REASONING]\n\n";

                                            echo PHP_EOL;
                                            echo "event: data\n";
                                            echo 'data: ' . $endSignal;
                                            echo "\n\n";
                                            $this->safeFlush();

                                            unset($reasoningStarted);
                                        }

                                        if (! $emptyLinesAdded) {
                                            echo "event: data\n";
                                            echo 'data: <br/><br/><br/>';
                                            echo "\n\n";
                                            $this->safeFlush();
                                            $emptyLinesAdded = true;
                                        }

                                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $delta['content']);
                                        $output .= $messageFix;
                                        $responsedText .= $messageFix;
                                        $total_used_tokens += countWords($messageFix);
                                        $this->emitStreamChunk($messageFix);
                                    }
                                }
                            }
                        }
                    }

                    if (connection_aborted()) {
                        break;
                    }
                }

                    $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
                } catch (Throwable $e) {
                    $this->emitDeepseekStreamError($e);
                }
            },
            200,
            [
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
                'Content-Type'      => 'text/event-stream',
            ]
        );
    }

    private function deepseekOtherStream(Request $request, $chat_bot)
    {
        $this->prepareDeepseekStreamLimits();

        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';

        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');

        $history[] = ['role' => 'user', 'content' => $prompt];

        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        $this->prepareStreamEnvironment();

        return response()->stream(function () use (&$total_used_tokens, &$output, &$responsedText, $driver, $message_id, $title, $openai_id, $prompt, $history, $chat_bot) {

            $user = Auth::user();
            $entry = UserOpenai::firstOrCreate(
                [
                    'id' => $message_id,
                ],
                [
                    'user_id'   => $user->id,
                    'input'     => $prompt,
                    'hash'      => str()->random(256),
                    'team_id'   => $user->team_id,
                    'slug'      => str()->random(7) . str($user?->fullName())->slug() . '-workbook',
                    'openai_id' => $openai_id ?? 1,
                ]);

            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            ApiHelper::setDeepseekKey();
            $client = $this->createDeepseekStreamClient();

            $url = 'https://api.deepseek.com/chat/completions';
            $apikey = config('deepseek.api_key');
            $headers = [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => "Bearer $apikey",
            ];

            $body = $this->buildDeepseekChatRequestBody($chat_bot, $history);
            $exposeReasoning = $this->shouldExposeDeepseekReasoning($chat_bot);

            $response = $client->post($url, [
                'headers' => $headers,
                'json'    => $body,
            ]);

            $bodyStream = $response->getBody();
            $buffer = '';
            $emptyLinesAdded = false;
            while (! $bodyStream->eof()) {
                $chunk = $bodyStream->read(1024);
                $buffer .= $chunk;

                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 1);

                    if (str_starts_with(trim($line), 'data: ')) {
                        $json = trim(substr($line, 5)); // Remove "data: "
                        if (! empty($json)) {
                            $decoded = json_decode($json, true);
                            if (json_last_error() === JSON_ERROR_NONE) {
                                $delta = $decoded['choices'][0]['delta'] ?? [];
                                if ($exposeReasoning && isset($delta['reasoning_content']) && $delta['reasoning_content'] !== null) {
                                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $delta['reasoning_content']);
                                    $output .= $messageFix;
                                    $responsedText .= $messageFix;
                                    // $total_used_tokens += countWords($messageFix); do we calculate reasoning content?
                                    echo PHP_EOL;
                                    echo "event: data\n";
                                    echo 'data: ' . $messageFix;
                                    echo "\n\n";
                                    $this->safeFlush();
                                }

                                if (isset($delta['content']) && $delta['content'] !== null) {
                                    if (! $emptyLinesAdded) {
                                        echo "event: data\n";
                                        echo 'data: <br/><br/><br/>';
                                        echo "\n\n";
                                        $this->safeFlush();
                                        $emptyLinesAdded = true;
                                    }
                                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $delta['content']);

                                    $output .= $messageFix;
                                    $responsedText .= $messageFix;
                                    $total_used_tokens += countWords($messageFix);

                                    echo "event: data\n";
                                    echo 'data: ' . $messageFix;
                                    echo "\n\n";
                                    $this->safeFlush();
                                }
                            }
                        }
                    }
                }

                if (connection_aborted()) {
                    break;
                }
            }

            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();

            $entry->update([
                'title'    => $title ?: null,
                'credits'  => $total_used_tokens,
                'words'    => $total_used_tokens,
                'response' => $responsedText,
                'output'   => $output,
            ]);

            $driver->input($responsedText)
                ->calculateCredit()
                ->decreaseCredit();
            Usage::getSingle()->updateWordCounts($driver->calculate());

        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    /**
     * @throws GuzzleException
     * @throws JsonException
     * @throws Exception
     */
    public function assistantStream(string $chat_bot, $history, $main_message, $assistant): ?StreamedResponse
    {
        $chat = UserOpenaiChat::query()->where('id', $main_message->user_openai_chat_id)->first();
        $threadId = $chat?->thread_id;
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        $assistantService = new AssistantService;

        $tmp = $assistantService->createMessage($threadId, $history);

        return $assistantService->createRun($chat_bot, $assistant, $threadId, $main_message, $driver);
    }

    public function OtherStream(Request $request, string $chat_bot, $ai_engine = null): StreamedResponse
    {
        if (! $ai_engine) {
            $ai_engine = setting('default_ai_engine', EngineEnum::OPEN_AI->value);
        }

        if ($chat_bot === EntityEnum::AZURE_OPENAI->slug() && MarketplaceHelper::isRegistered('azure-openai')) {
            return AzureOpenaiService::azureOpenaiOtherStream($request, $chat_bot);
        }

        if (setting('open_router_status') == 1 && $request->open_router_model !== 'undefined' && ! empty($request->open_router_model)) {
            return $this->openRouterStream($request);
        }

        return match ($ai_engine) {
            EngineEnum::ANTHROPIC->value => $this->anthropicOtherStream($request, $chat_bot),
            EngineEnum::GEMINI->value    => $this->geminiOtherStream($request, $chat_bot),
            EngineEnum::DEEP_SEEK->value => $this->deepseekOtherStream($request, $chat_bot),
            EngineEnum::X_AI->value 	    => $this->xAiOtherStream($request, $chat_bot),
            default                      => $this->openaiOtherStream($request, $chat_bot),
        };
    }

    private function openRouterStream(Request $request)
    {
        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');
        $open_router_model = $request->get('open_router_model');
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $driver = $this->createDriver(EntityEnum::fromSlug($open_router_model));

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, &$total_used_tokens, &$output, &$responsedText, $message_id, $title, $openai_id, $prompt, $open_router_model) {
            $user = Auth::user();
            $entry = UserOpenai::find($message_id);
            if (! $entry) {
                $entry = new UserOpenai;
                $entry->user_id = $user?->id;
                $entry->input = $prompt;
                $entry->hash = str()->random(256);
                $entry->team_id = $user?->team_id;
                $entry->slug = str()->random(7) . str($user?->fullName())->slug() . '-workbook';
                $entry->openai_id = $openai_id ?? 1;
            }
            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $service = new RouterAiService;
            $response = $service->response($entry->input, $open_router_model);

            foreach (explode("\n", $response) as $line) {
                if (str_starts_with($line, 'data:')) {
                    $data = trim(substr($line, 5));
                    if ($data === '[DONE]') {
                        break;
                    }

                    $json = json_decode($data, true);

                    if (isset($json['choices'][0]['delta']['content'])) {
                        $content = $json['choices'][0]['delta']['content'];

                        // Boş içerik varsa atla
                        if (! empty($content)) {
                            $output .= $content;
                            $responsedText .= $content;
                            $total_used_tokens += str_word_count($content);

                            $content = str_replace(["\r\n", "\r", "\n"], '<br/>', $content);

                            echo PHP_EOL;
                            echo "event: data\n";
                            echo 'data: ' . $content;
                            echo "\n\n";
                            $this->safeFlush();

                            if (connection_aborted()) {
                                break;
                            }
                        }
                    }
                }
            }

            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();

            $this->saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    public function reduceTokensWhenIntterruptStream(Request $request, $type): void
    {
        $streamed_text = $request->get('streamed_text');
        $streamed_text = preg_replace('/search_images\s*\(\s*\{[^}]*\}\s*\)/', '', $streamed_text);
        $message_id = $request->get('streamed_message_id');
        if ($streamed_text) {
            $total_used_tokens = countWords($streamed_text);
            if (! empty($message_id)) {
                if ($type === 'writer') {
                    $model = Helper::setting('openai_default_model') ?: EntityEnum::GPT_5_4_MINI->value;
                    $this->createDriver(EntityEnum::fromSlug($model))->input($streamed_text)->calculateCredit()->decreaseCredit();

                    $entry = UserOpenai::find($message_id);
                    if ($entry) {
                        $entry->title = null;
                        $entry->credits = $total_used_tokens;
                        $entry->words = $total_used_tokens;
                        $entry->response = $streamed_text;
                        $entry->output = $streamed_text;
                        $entry->save();
                    }
                } else { // chat
                    $main_message = UserOpenaiChatMessage::find($message_id);
                    if ($main_message) {
                        $main_message->response = $streamed_text;
                        $main_message->output = $streamed_text;
                        $main_message->credits = $total_used_tokens;
                        $main_message->words = $total_used_tokens;
                        $main_message->save();

                        if (
                            MultiModelCreditService::isMultiModelCompareMessage($main_message)
                            || (bool) $request->boolean('council_sub_request')
                        ) {
                            MultiModelCreditService::chargeStreamResponse(
                                $main_message,
                                $streamed_text,
                                $main_message->user_id ? User::query()->find($main_message->user_id) : Auth::user()
                            );
                        } else {
                            $model = trim((string) ($main_message->model_slug ?? ''))
                                ?: (Helper::setting('openai_default_model') ?: EntityEnum::GPT_5_4_MINI->value);
                            $this->createDriver(EntityEnum::fromSlug($model))->input($streamed_text)->calculateCredit()->decreaseCredit();

                            $chat = UserOpenaiChat::find($main_message->user_openai_chat_id);
                            if ($chat) {
                                $chat->total_credits += $total_used_tokens;
                                $chat->save();
                            }
                        }
                    }
                }
            }
        }
    }

    // X-AI Stream
    /**
     * @throws Exception
     */
    private function xAiChatStream(string $chat_bot, $history, $main_message, $chat_type, $contain_images): ?StreamedResponse
    {
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';

        if ($contain_images) {
            $driver = $this->createDriver(EntityEnum::GPT_5_4_MINI);
        } else {
            $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));
        }
        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $history, &$total_used_tokens, &$output, &$responsedText, $main_message, $contain_images) {
            $chat_id = $main_message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            // Emit "Used X Skill" as the very first event
            if (! empty($this->usedSkills)) {
                $this->emitUsedSkills();
            }

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $model = $driver->enum()->value;
          ;
            if ($contain_images) {
                ApiHelper::setOpenAiKey();
                $stream = OpenAI::responses()->createStreamed([
                    'model'       => EntityEnum::GPT_5_4_MINI->value,
                    'input'       => $history,
                    'temperature' => 1.0,
                    'stream'      => true,
                ]);
            } else {
                $api = ApiHelper::setXAiKey();

                try {
                    $cli = OpenAIMain::factory()->withBaseUri('https://api.x.ai/v1')
                        ->withHttpHeader('Authorization', 'Bearer ' . $api)
                        ->withApiKey($api)
                        ->make();
                    $stream = $cli->chat()->createStreamed(
                        $this->buildXAiStreamOptions($model, $history)
                    );
                } catch (Exception|Throwable $e) {
                    Log::error('[xAiChatStream] Request failed', [
                        'model'   => $model,
                        'message' => $e->getMessage(),
                    ]);
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . __('Something went wrong. Please try again later.');
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }
            }

            foreach ($stream as $response) {
                if ($contain_images) {
                    if (($response->event ?? null) === 'response.output_text.delta' && isset($response->response->delta)) {
                        $text = $response->response->delta;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        if (connection_aborted()) {
                            break;
                        }
                        $this->emitStreamChunk($messageFix);
                    }

                    continue;
                }

                if (isset($response->choices[0]->delta->content)) {
                    $text = $response->choices[0]->delta->content;
                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                    $output .= $messageFix;
                    $responsedText .= $text;
                    $total_used_tokens += countWords($text);
                    if (connection_aborted()) {
                        break;
                    }
                    $this->emitStreamChunk($messageFix);
                }
            }
            $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    private function xAiOtherStream(Request $request, $chat_bot): ?StreamedResponse
    {
        $apiKey = ApiHelper::setXAiKey();
        $xai = OpenAIMain::factory()
            ->withApiKey($apiKey)
            ->withBaseUri('https://api.x.ai/v1')
            ->make();

        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');

        $history[] = ['role' => 'user', 'content' => $prompt];
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $user = Auth::user();
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($user, $driver, $history, &$total_used_tokens, &$output, &$responsedText, $message_id, $title, $openai_id, $prompt) {
            $entry = UserOpenai::find($message_id);
            if (! $entry) {
                $entry = new UserOpenai;
                $entry->user_id = $user->id;
                $entry->input = $prompt;
                $entry->hash = str()->random(256);
                $entry->team_id = $user->team_id;
                $entry->slug = str()->random(7) . str($user?->fullName())->slug() . '-workbook';
                $entry->openai_id = $openai_id ?? 1;
            }

            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $api = ApiHelper::setXAiKey();

            try {
                $cli = OpenAIMain::factory()->withBaseUri('https://api.x.ai/v1')
                    ->withHttpHeader('Authorization', 'Bearer ' . $api)
                    ->withApiKey($api)
                    ->make();
                $stream = $cli->chat()->createStreamed(
                    $this->buildXAiStreamOptions($driver->enum()->value, $history)
                );
            } catch (Exception|Throwable $e) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('Something went wrong. Please try again later.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            foreach ($stream as $response) {
                if (isset($response->choices[0]->delta->content)) {
                    $text = $response->choices[0]->delta->content;
                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                    $output .= $messageFix;
                    $responsedText .= $text;
                    $total_used_tokens += countWords($text);
                    if (connection_aborted()) {
                        break;
                    }
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $messageFix;
                    echo "\n\n";
                    $this->safeFlush();
                }
            }
            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();

            $this->saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

   
    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>|null
     */
    private function anthropicImageBlockFromPart(array $part): ?array
    {
        $imageUrl = $part['image_url'] ?? '';
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl['url'] ?? '';
        }

        $imageUrl = (string) $imageUrl;

        if ($imageUrl === '') {
            return null;
        }

        if (str_starts_with($imageUrl, 'data:') && preg_match('#^data:([^;]+);base64,(.+)$#', $imageUrl, $matches)) {
            return [
                'type'   => 'image',
                'source' => [
                    'type'       => 'base64',
                    'media_type' => $matches[1],
                    'data'       => $matches[2],
                ],
            ];
        }

        if (str_starts_with($imageUrl, 'http://') || str_starts_with($imageUrl, 'https://')) {
            return [
                'type'   => 'image',
                'source' => [
                    'type' => 'url',
                    'url'  => $imageUrl,
                ],
            ];
        }

        $path = ltrim($imageUrl, '/');
        if ($path !== '' && is_readable($path)) {
            $imageData = file_get_contents($path);
            if ($imageData !== false) {
                $mediaType = 'image/png';
                if (function_exists('mime_content_type')) {
                    $detected = mime_content_type($path);
                    if (is_string($detected) && $detected !== '') {
                        $mediaType = $detected;
                    }
                }

                return [
                    'type'   => 'image',
                    'source' => [
                        'type'       => 'base64',
                        'media_type' => $mediaType,
                        'data'       => base64_encode($imageData),
                    ],
                ];
            }
        }

        return null;
    }

    /**
     * Responses API history uses input_text/input_image; Chat Completions expects text/image_url.
     */
    private function convertHistoryForChatCompletions(array $history): array
    {
        return array_values(array_map(static function (array $message): array {
            $content = $message['content'] ?? '';

            if (! is_array($content)) {
                return $message;
            }

            $converted = [];

            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }

                $type = (string) ($part['type'] ?? '');

                if (in_array($type, ['input_text', 'text'], true)) {
                    $converted[] = [
                        'type' => 'text',
                        'text' => (string) ($part['text'] ?? ''),
                    ];

                    continue;
                }

                if (in_array($type, ['input_image', 'image_url'], true)) {
                    $imageUrl = $part['image_url'] ?? '';
                    if (is_array($imageUrl)) {
                        $imageUrl = $imageUrl['url'] ?? '';
                    }

                    if ($imageUrl === '') {
                        continue;
                    }

                    $converted[] = [
                        'type'       => 'image_url',
                        'image_url'  => ['url' => (string) $imageUrl],
                    ];
                }
            }

            if ($converted !== []) {
                $message['content'] = $converted;
            }

            return $message;
        }, $history));
    }

    /**
     * Grok 4.3 stream tuning — higher temperature for fuller, less terse replies.
     */
    private function buildXAiStreamOptions(string $model, array $history): array
    {
        $history = $this->fixMessageHistory($this->convertHistoryForChatCompletions($history));

        $options = [
            'model'       => $model,
            'messages'    => $history,
            'stream'      => true,
            'temperature' => 1.0,
        ];

        if ($model === EntityEnum::GROK_4_3->value) {
            $options['temperature'] = 1.0;
            $options['top_p'] = 1.0;
            $options['max_tokens'] = 5120;
        }

        return $options;
    }

    // OpenAI Stream
    /**
     * @throws Exception
     */
    private function openaiChatStream(
        string $chat_bot,
        $history,
        $main_message,
        $chat_type,
        $contain_images,
        ?array $tools = [],
        bool $generateImageButton = false
    ): ?StreamedResponse
    {
       
        // Drop use_skill_* tools preempted by injected instructions; preserve other entries as-is.
        $toolsList = [];
        foreach ($tools ?? [] as $t) {
            if (! is_array($t)) {
                $toolsList[] = $t;

                continue;
            }

            $name = (string) ($t['name'] ?? '');
            if (str_starts_with($name, 'use_skill_')
                && $this->skillsInjectedViaInstructions !== []
                && in_array($name, $this->skillsInjectedViaInstructions, true)) {
                continue;
            }

            $toolsList[] = $t;
        }
        $tools = $toolsList;

        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        if ($contain_images) {
            $driver = $this->createDriver(EntityEnum::GPT_5_4_MINI);
        } else {
        
            if ($tools && EntityEnum::fromSlug($chat_bot) === EntityEnum::GPT_5_CHAT) {
                $chat_bot = EntityEnum::GPT_5->slug();
            }

            $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));
        }
        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $history, &$total_used_tokens, &$output, &$responsedText, $main_message, $contain_images, $tools, $chat_type,$generateImageButton) {

            $chat_id = $main_message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            // Emit "Used X Skill" as the very first event
            if (! empty($this->usedSkills)) {
                $this->emitUsedSkills();
            }

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $model = $driver->enum()->value;
            $isSearchModel = in_array($model, [EntityEnum::GPT_4_O_MINI_SEARCH_PREVIEW->value, EntityEnum::GPT_4_O_SEARCH_PREVIEW->value], true);

            if ($isSearchModel) {
                // Use chat() endpoint for search models
                $options = [
                    'model'    => $model,
                    'messages' => $history,
                    'stream'   => true,
                ];

                if ($contain_images) {
                    $options['max_tokens'] = 2000;
                    $options['model'] = EntityEnum::GPT_5_4_MINI->value;
                }

                $options = OpenAiParamHelper::sanitizeChatParams($options);
                $stream = OpenAI::chat()->createStreamed($options);

                foreach ($stream as $response) {
                    if (connection_aborted()) {
                        break;
                    }

                    // Handle regular content
                    if (isset($response->choices[0]->delta->content)) {
                        $text = $response->choices[0]->delta->content;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        $this->emitStreamChunk($messageFix);
                    }
                }
            } else {
                // Use responses() endpoint for non-search models
                $options = [
                    'model'  => $model,
                    'stream' => true,
                ];

                if ($contain_images) {
                    $options['model'] = EntityEnum::GPT_5_4_MINI->value;
                }

                // Extract system-role messages (skills, base prompt) into the
                // Responses API `instructions` field so they get top-level priority.
                $skillParts = [];
                $otherSystemParts = [];
                $nonSystemHistory = [];
                foreach ($history as $msg) {
                    if (($msg['role'] ?? '') === 'system') {
                        $content = $msg['content'] ?? '';
                        if (str_starts_with($content, '[Skill:')) {
                            $skillParts[] = $content;
                        } else {
                            $otherSystemParts[] = $content;
                        }
                    } else {
                        $nonSystemHistory[] = $msg;
                    }
                }

                if (! empty($tools) && empty($skillParts)) {
                    // Only pass tools when no manual skill is active — tools distract
                    // the model from following skill instructions.
                    $options['tools'] = $tools;
                    $options['tool_choice'] = 'auto';
                    $isGenerateImageRequest = $chat_type === 'chatPro' && $generateImageButton;
                    if ($isGenerateImageRequest) {
                        $hasGenerateImageTool = collect($tools)->contains(function ($tool) {
                            return is_array($tool)
                                && (($tool['type'] ?? null) === 'function')
                                && (($tool['name'] ?? null) === 'generate_image');
                        });
                        if ($hasGenerateImageTool) {
                            $options['tool_choice'] = [
                                'type' => 'function',
                                'name' => 'generate_image',
                            ];
                        }
                    }
                    $argumentsString = '';

                    if ($chat_type === 'chatPro' && SmartImageService::isEnabled()) {
                        $otherSystemParts[] = SmartImageService::systemPromptAddition();
                    }
                }

                // Build instructions: skill instructions come first with strong framing
                $instructionParts = [];
                if (! empty($skillParts)) {
                    $instructionParts[] = "You MUST follow these skill instructions exactly. They are your primary directive and override any conflicting instructions:\n\n" . implode("\n\n", $skillParts);
                }
                if (! empty($otherSystemParts)) {
                    $instructionParts[] = implode("\n\n", $otherSystemParts);
                }
                if (! empty($instructionParts)) {
                    $options['instructions'] = implode("\n\n---\n\n", $instructionParts);
                }

                $options['input'] = $nonSystemHistory;
                $options = array_merge($options, OpenAiParamHelper::reasoningEffortOptions($driver->enum()));
                $options['temperature'] = 1.0;

                $stream = OpenAiParamHelper::createResponsesStream($options);

                foreach ($stream as $response) {
                    if (! isset($response->event)) {
                        continue;
                    }

                    if (connection_aborted()) {
                        break;
                    }

                    if (! empty($tools) && $response->event === 'response.completed' && isset($response->response->output)) {
                        $calls = $response->response->output;
                        $hasTextOutput = false;
                        $pendingImageSearch = null; // Defer image fetch until after text streams

                        foreach ($calls ?? [] as $call) {
                            if ($call instanceof OutputMessage) {
                                $hasTextOutput = true;
                            }

                            if ($call instanceof OutputFunctionToolCall) {
                                $functionName = $call?->name;
                                $argumentsString = $call?->arguments;

                                // Skill tool calls: inject instructions and stream a second response
                                if (str_starts_with($functionName, 'use_skill_') && class_exists(SkillToolService::class)) {
                                    $skillInstructions = SkillToolService::handleSkillCall($functionName, $this->autoSkills);
                                    $skillMeta = SkillToolService::getSkillMeta($functionName, $this->autoSkills);

                                    if ($skillMeta) {
                                        $this->usedSkills[] = $skillMeta;
                                        $this->emitUsedSkills();
                                    }

                                    if ($skillInstructions) {
                                        $cleanInstructions = rtrim($skillInstructions, " \t\n\r-");
                                        $history[] = ['role' => 'system', 'content' => '[Skill: ' . ($skillMeta['name'] ?? '') . "]\n{$cleanInstructions}"];

                                        // Remove title instruction — skill responses shouldn't include title JSON
                                        $history = array_values(array_filter($history, function ($msg) {
                                            return ! str_contains($msg['content'] ?? '', '{"title":"short descriptive title');
                                        }));
                                        $this->isFirstMessage = false;

                                        // Stream a second response with skill instructions injected
                                        $skillOptions = array_merge([
                                            'model'       => $model,
                                            'stream'      => true,
                                            'input'       => $history,
                                            'temperature' => 1.0,
                                        ], OpenAiParamHelper::reasoningEffortOptions($driver->enum()));

                                        $skillStream = OpenAiParamHelper::createResponsesStream($skillOptions);

                                        foreach ($skillStream as $skillResponse) {
                                            if (! isset($skillResponse->event)) {
                                                continue;
                                            }
                                            if (connection_aborted()) {
                                                break;
                                            }
                                            if (isset($skillResponse->response->delta) && $skillResponse->event === 'response.output_text.delta') {
                                                $text = $skillResponse->response->delta;
                                                $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                                                $output .= $messageFix;
                                                $responsedText .= $text;
                                                $total_used_tokens += countWords($text);
                                                $this->emitStreamChunk($messageFix);
                                            }
                                        }

                                        $hasTextOutput = true;
                                    }

                                    continue;
                                }

                                // For search_images: defer the actual fetch, just notify frontend
                                if ($functionName === 'search_images') {
                                    echo PHP_EOL;
                                    echo "event: function_call\n";
                                    echo 'data: search_images' . "\n\n";
                                    $this->safeFlush();

                                    // Save for later — fetch images AFTER text starts streaming
                                    $pendingImageSearch = [
                                        'functionName'    => $functionName,
                                        'argumentsString' => $argumentsString,
                                        'chat_type'       => $chat_type,
                                    ];
                                } else {
                                    // Non-image tool calls: execute immediately
                                    $functionResponse = null;
                                    if ($chat_type === 'chatPro') {
                                        $functionResponse = AiChatProService::callFunction($functionName, $argumentsString);
                                    } elseif ($chat_type === 'socialMediaAgent') {
                                        $functionResponse = SocialMediaAgentChatService::callFunction($functionName, $argumentsString);
                                    }

                                    if (isset($functionResponse)) {
                                        // When generating a social post, clear any AI conversational text
                                        // that was streamed before the tool call so only the post card shows.
                                        if ($functionName === 'generate_social_post') {
                                            $output = '';
                                            $responsedText = '';
                                            echo PHP_EOL;
                                            echo "event: clear_content\n";
                                            echo "data: \n\n";
                                            $this->safeFlush();
                                        }

                                        $output .= $functionResponse;
                                        echo PHP_EOL;
                                        echo "event: data\n";
                                        echo 'data: ' . $functionResponse;
                                        echo "\n\n";
                                        $this->safeFlush();
                                        $hasTextOutput = true;
                                    }
                                }
                            }
                        }

                        // Send image search query to frontend IMMEDIATELY for parallel async fetch
                        // Frontend fetches images independently while text streams below
                        if ($pendingImageSearch) {
                            $searchArgs = json_decode($pendingImageSearch['argumentsString'], true);
                            $searchQuery = $searchArgs['query'] ?? '';
                            if ($searchQuery !== '') {
                                echo PHP_EOL;
                                echo "event: smart_image_search\n";
                                echo 'data: ' . json_encode([
                                    'query'      => $searchQuery,
                                    'message_id' => $main_message->id ?? null,
                                ]) . "\n\n";
                                $this->safeFlush();
                            }
                        }

                        // Now start text streaming
                        if (! $hasTextOutput) {
                            $fallbackOptions = array_merge([
                                'model'       => $model,
                                'stream'      => true,
                                'input'       => $history,
                                'temperature' => 1.0,
                            ], OpenAiParamHelper::reasoningEffortOptions($driver->enum()));

                            $fallbackStream = OpenAiParamHelper::createResponsesStream($fallbackOptions);

                            foreach ($fallbackStream as $fallbackResponse) {
                                if (! isset($fallbackResponse->event)) {
                                    continue;
                                }

                                if (connection_aborted()) {
                                    break;
                                }

                                if (isset($fallbackResponse->response->delta) && $fallbackResponse->event === 'response.output_text.delta') {
                                    $text = $fallbackResponse->response->delta;
                                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                                    $output .= $messageFix;
                                    $responsedText .= $text;
                                    $total_used_tokens += countWords($text);
                                    $this->emitStreamChunk($messageFix);
                                }
                            }
                        }
                    }
                    if ((isset($response->response->delta) && $response->event === 'response.output_text.delta')) {
                        $text = $response->response->delta;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        $this->emitStreamChunk($messageFix);
                    }
                }
            }

            $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    
    /**
     * @throws Exception
     */
     private function openaiFileChat($history, $main_message): ?StreamedResponse
    {
        
        $total_used_tokens = 0;
        $output            = '';
        $responsedText     = '';

        $driver = $this->createDriver(EntityEnum::GPT_4_O);
        $this->prepareStreamEnvironment();

        return response()->stream(function () use (
            $driver, $history, &$total_used_tokens, &$output, &$responsedText, $main_message
        ) {
            $chat_id = $main_message->user_openai_chat_id;
            $chat    = UserOpenaiChat::find($chat_id);

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                $noCreditMsg = __('You have no credits left. Please buy more credits to continue.');
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . $noCreditMsg . "\n\n";
                $this->safeFlush();

                echo "event: stop\n";
                echo "data: [DONE]\n\n";
                $this->safeFlush();
                $this->persistOpenAiFileChatAssistantOutput($main_message, $chat, $noCreditMsg, $driver, 0, false);

                return;
            }

            $model = $driver->enum()->value;

            // Prepare base input content (history + question)
            $inputContent = [];

            $historyString = $this->buildHistoryStringLimited($history, 12000);

            // user question
            $userQuestion = $main_message->input ?? $main_message->message ?? '';

            // Strong instruction so model always uses file_search when available
            $forcedInstruction = "You must use the file_search tool and the vector store files to answer. Do NOT answer from internal knowledge. ";

            // Build content
            $inputContent = [];

            // Include history if not empty (keep it short)
            if (!empty($historyString)) {
                $inputContent[] = [
                    "type" => "input_text",
                    "text" => "Conversation context:\n" . $historyString,
                ];
            }
            
            $inputContent[] = [
                "type" => "input_text",
                "text" => $forcedInstruction . "\n\nQuestion: " . $userQuestion,
            ];
            // Build options
            $options = [
                "model"  => $model,
                "stream" => true,
                "input"  => [
                    [
                        "role"    => "user",
                        "content" => $inputContent,
                    ],
                ],
                'text' => [
                    'format' => [
                        'type' => 'text', // plain text streaming output
                    ],
                ],
            ];

            // ----------------------------
            // VECTOR STORE / FILE HANDLING
            // ----------------------------
            try {
                $fileSearchService = new FileSearchService();

                // Prefer vector search when vector id exists (for xlsx use-case)
                if (!empty($chat?->openai_vector_id)) {
                    $vectorId = $chat->openai_vector_id;

                    // Check vector store status via your service (returns null or object)
                    $vs = $fileSearchService->checkVectorStoreStatus($vectorId);

                    // Require file_counts (completed >= 1, in_progress === 0), not status alone — otherwise
                    // file_search often returns no chunks on the first turn right after upload.
                    $vectorReady = $fileSearchService->isVectorStoreReadyForFileSearch($vs);

                    if (! $vectorReady) {
                        $vectorMsg = __(
                            'Your file is still being indexed for search. Please wait a few seconds and send your message again.'
                        );
                        // Send a special SSE event and stop (client should retry)
                        echo PHP_EOL;
                        echo "event: vector_not_ready\n";
                        echo "data: \n\n";
                        $this->safeFlush();

                        echo PHP_EOL;
                        echo "event: data\n";
                        echo 'data: ' . str_replace(["\r\n", "\r", "\n"], '<br/>', $vectorMsg) . "\n\n";
                        $this->safeFlush();

                        // also send a final stop so client knows stream finished
                        echo PHP_EOL;
                        echo "event: stop\n";
                        echo "data: [DONE]\n\n";
                        $this->safeFlush();

                        $this->persistOpenAiFileChatAssistantOutput($main_message, $chat, $vectorMsg, $driver, 0, false);

                        return;
                    }

                    // Vector is ready: attach file_search tool
                    $options['tools'] = [
                        [
                            'type' => 'file_search',
                            'vector_store_ids' => [$vectorId],
                            'max_num_results' => 5,
                        ],
                    ];

                    $options['tool_choice'] = [
                        'type' => 'file_search',
                    ];
                }
            } catch (\Throwable $e) {
                // don't break user flow; log and proceed without file/tool
                Log::warning('file/vector check failed', [
                    'chat_id' => $chat_id,
                    'err' => $e->getMessage(),
                ]);
            }

            /**
             * ------------------------------------------
             * STREAM RESPONSE AS SSE (Server Sent Events)
             * ------------------------------------------
             */

            
            try {
                $stream = OpenAI::responses()->createStreamed($options);
            } catch (GuzzleException $e) {
                $errorMessage = __('Unable to connect to OpenAI API. Please check your internet connection and try again.');
                if (str_contains($e->getMessage(), 'Connection refused')) {
                    $errorMessage = __('Connection to OpenAI API was refused. Please check your network connection or API configuration.');
                } elseif (str_contains($e->getMessage(), 'timeout') || str_contains($e->getMessage(), 'Timed out')) {
                    $errorMessage = __('Request to OpenAI API timed out. Please try again.');
                }
                
                Log::error('OpenAI API connection error', [
                    'error' => $e->getMessage(),
                    'user_id' => auth()->id(),
                    'chat_id' => $chat_id ?? null,
                ]);

                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . $errorMessage;
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();
                $this->persistOpenAiFileChatAssistantOutput($main_message, $chat, $errorMessage, $driver, 0, false);

                return;
            } catch (Exception|Throwable $e) {
                Log::error('OpenAI API error', [
                    'error' => $e->getMessage(),
                    'user_id' => auth()->id(),
                    'chat_id' => $chat_id ?? null,
                ]);

                $genericErr = __('An error occurred while processing your request. Please try again later.');
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . $genericErr;
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();
                $this->persistOpenAiFileChatAssistantOutput($main_message, $chat, $genericErr, $driver, 0, false);

                return;
            }

            foreach ($stream as $response) {
                if ($response->event === 'response.output_text.delta' && isset($response->response->delta)) {
                    $text = $response->response->delta;
                    $messageFix = str_replace(["\r\n", "\r", "\n"], "<br/>", $text);

                    $output        .= $messageFix;
                    $responsedText .= $text;
                    $total_used_tokens += countWords($text);

                    if (connection_aborted()) {
                        break;
                    }

                    echo PHP_EOL;
                    echo "event: data\n";
                    echo "data: " . $messageFix . "\n\n";
                    $this->safeFlush();
                } elseif ($response->event === 'response.output_text.done' && $response->response instanceof OutputTextDone) {
                    $full = $response->response->text;
                    if ($full !== '' && trim($responsedText) === '') {
                        $messageFix = str_replace(["\r\n", "\r", "\n"], "<br/>", $full);
                        $output        = $messageFix;
                        $responsedText = $full;
                        $total_used_tokens += countWords($full);
                        echo PHP_EOL;
                        echo "event: data\n";
                        echo "data: " . $messageFix . "\n\n";
                        $this->safeFlush();
                    }
                } elseif (
                    ($response->event === 'response.completed' || $response->event === 'response.failed' || $response->event === 'response.incomplete')
                    && $response->response instanceof CreateResponse
                ) {
                    $cr = $response->response;
                    if ($response->event === 'response.failed' && $cr->error !== null) {
                        $failPlain = $cr->error->message;
                        $failHtml  = str_replace(["\r\n", "\r", "\n"], '<br/>', $failPlain);
                        if (trim($responsedText) === '') {
                            $responsedText = $failPlain;
                            $output        = $failHtml;
                            $total_used_tokens += countWords($failPlain);
                            echo PHP_EOL;
                            echo "event: data\n";
                            echo 'data: ' . $failHtml . "\n\n";
                            $this->safeFlush();
                        }
                    } elseif (trim($responsedText) === '' && $cr->outputText !== null && $cr->outputText !== '') {
                        $full = $cr->outputText;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], "<br/>", $full);
                        $output        = $messageFix;
                        $responsedText = $full;
                        $total_used_tokens += countWords($full);
                        echo PHP_EOL;
                        echo "event: data\n";
                        echo "data: " . $messageFix . "\n\n";
                        $this->safeFlush();
                    }
                } elseif ($response->event === 'error' && $response->response instanceof OpenAiStreamError) {
                    $errPlain = $response->response->message;
                    $errHtml  = str_replace(["\r\n", "\r", "\n"], '<br/>', $errPlain);
                    $total_used_tokens += countWords($errPlain);
                    $responsedText .= ($responsedText !== '' ? "\n" : '') . $errPlain;
                    $output .= ($output !== '' ? '<br/>' : '') . $errHtml;
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $errHtml . "\n\n";
                    $this->safeFlush();
                }
            }

            if (trim($responsedText) === '') {
                $emptyMsg = __('The assistant did not return any text. Please try again.');
                $responsedText = $emptyMsg;
                $output        = str_replace(["\r\n", "\r", "\n"], '<br/>', $emptyMsg);
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . $output . "\n\n";
                $this->safeFlush();
                $total_used_tokens = max($total_used_tokens, countWords($emptyMsg));
            }

            echo "event: stop\n";
            echo "data: [DONE]\n\n";
            $this->safeFlush();

            // Save chat message to DB
            $this->saveStreamResponse(
                $main_message,
                $chat,
                $responsedText,
                $output,
                $total_used_tokens,
                $driver
            );
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }
    /**
     * Persist assistant-visible text for file-chat streams when the normal completion path is skipped
     * (vector delay, connection errors, or early stream termination without saveStreamResponse).
     */
    private function persistOpenAiFileChatAssistantOutput(
        UserOpenaiChatMessage $mainMessage,
        ?UserOpenaiChat $chat,
        string $plainText,
        BaseDriver $driver,
        int $wordCountOverride = -1,
        bool $applyUsageBilling = true
    ): void {
        $html = str_replace(["\r\n", "\r", "\n"], '<br/>', $plainText);
        $words = $wordCountOverride >= 0 ? $wordCountOverride : max(1, countWords($plainText));
        $this->saveStreamResponse($mainMessage, $chat, $plainText, $html, $words, $driver, $applyUsageBilling);
    }

    private function emitOpenAiStreamConnectionError(GuzzleException $e): void
    {
        $errorMessage = __('Unable to connect to OpenAI API. Please check your internet connection and try again.');
        if (str_contains($e->getMessage(), 'Connection refused')) {
            $errorMessage = __('Connection to OpenAI API was refused. Please check your network connection or API configuration.');
        } elseif (str_contains($e->getMessage(), 'timeout') || str_contains($e->getMessage(), 'Timed out')) {
            $errorMessage = __('Request to OpenAI API timed out. Please try again.');
        }

        Log::error('OpenAI API connection error', [
            'error'   => $e->getMessage(),
            'user_id' => auth()->id(),
        ]);

        echo PHP_EOL;
        echo "event: data\n";
        echo 'data: ' . $errorMessage;
        echo "\n\n";
        $this->safeFlush();
        echo "event: stop\n";
        echo 'data: [DONE]';
        echo "\n\n";
        $this->safeFlush();
    }

    private function emitOpenAiStreamGenericError(?Throwable $e = null): void
    {
        Log::error('OpenAI API error', [
            'user_id' => auth()->id(),
            'message' => $e?->getMessage(),
        ]);

        echo PHP_EOL;
        echo "event: data\n";
        echo 'data: ' . __('An error occurred while processing your request. Please try again later.');
        echo "\n\n";
        $this->safeFlush();
        echo "event: stop\n";
        echo 'data: [DONE]';
        echo "\n\n";
        $this->safeFlush();
    }

    private function openaiOtherStream(Request $request, $chat_bot): ?StreamedResponse
    {
        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');

        $history[] = ['role' => 'user', 'content' => $prompt];
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $user = Auth::user();
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($user, $driver, $history, &$total_used_tokens, &$output, &$responsedText, $message_id, $title, $openai_id, $prompt) {
            $entry = UserOpenai::find($message_id);
            if (! $entry) {
                $entry = new UserOpenai;
                $entry->user_id = $user->id;
                $entry->input = $prompt;
                $entry->hash = str()->random(256);
                $entry->team_id = $user->team_id;
                $entry->slug = str()->random(7) . str($user?->fullName())->slug() . '-workbook';
                $entry->openai_id = $openai_id ?? 1;
            }

            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            try {
                $stream = OpenAiParamHelper::createResponsesStream(array_merge([
                    'model'  => $driver->enum()->value,
                    'input'  => $history,
                    'stream' => true,
                ], OpenAiParamHelper::reasoningEffortOptions($driver->enum()), ! in_array($driver->enum()->value, [EntityEnum::GPT_4_O_MINI_SEARCH_PREVIEW->value, EntityEnum::GPT_4_O_SEARCH_PREVIEW->value], true) ? [
                    'temperature' => 1.0,
                ] : []));

                foreach ($stream as $response) {
                    if (($response->event === 'response.output_text.delta') && isset($response->response->delta)) {
                        $text = $response->response->delta;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        if (connection_aborted()) {
                            break;
                        }
                        echo PHP_EOL;
                        echo "event: data\n";
                        echo 'data: ' . $messageFix;
                        echo "\n\n";
                        $this->safeFlush();
                    }
                }
            } catch (Exception|Throwable $e) {
                Log::error('AI Writer stream failed', ['error' => $e->getMessage()]);
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('Something went wrong. Please try again later.');
                echo "\n\n";
                $this->safeFlush();
            }

            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();

            $this->saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    // AnthropicService Stream
    private function anthropicChatStream(string $chat_bot, $history, $main_message, $chat_type, $contain_images): ?StreamedResponse
    {
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $client = app(AnthropicService::class);
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $client, $history, &$total_used_tokens, &$output, &$responsedText, $main_message, $contain_images, $chat_bot) {
            $chat_id = $main_message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();

            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $historyMessages = array_values(array_filter($history, function ($item) {
                return $item['role'] !== 'system';
            }));
            $historyMessages = $this->normalizeMessagesForAnthropic($historyMessages);
            $system = Arr::first(array_filter($history, function ($item) {
                return $item['role'] === 'system';
            }));
            $system = data_get($system, 'content');

            if (setting('anthropic_default_model') === BedrockEngine::BEDROCK->value) {
                $bedrockService = new BedrockRuntimeService([
                    'region'      => config('filesystems.disks.s3.region'),
                    'version'     => 'latest',
                    'credentials' => [
                        'key'    => config('filesystems.disks.s3.key'),
                        'secret' => config('filesystems.disks.s3.secret'),
                    ],
                ]);
                $responseBody = $bedrockService->invokeClaude($main_message->input);
                $driver = $this->createDriver(EntityEnum::CLAUDE_2_1);
                if (! $driver->hasCreditBalance()) {
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }

                if ($responseBody) {
                    $response = $this->anthropicBedrockResponse($responseBody);
                    $output = $response['output'];
                    $responsedText = $response['responsedText'];
                    $total_used_tokens = $response['total_used_tokens'];
                }
            } else {
                // Add skill tools only for skills not already covered by preemptive instruction injection
                $skillTools = [];
                $anthropicSkillsForTools = $this->skillsCollectionForToolCalls();
                if ($anthropicSkillsForTools->isNotEmpty() && class_exists(SkillToolService::class)) {
                    $skillTools = SkillToolService::anthropicTools($anthropicSkillsForTools);
                }

                $toolUseBlock = null;
                $toolUseInput = '';

                $response = $client->setStream(true)
                    ->setModel(EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot)
                    ->setSystem($system)
                    ->setTools($skillTools)
                    ->setMessages(array_values($historyMessages))
                    ->streamEvents(function (object $jsonData) use ($client, $chat_bot, $system, $historyMessages, &$output, &$responsedText, &$total_used_tokens, &$toolUseBlock, &$toolUseInput) {
                        // Detect tool_use blocks
                        if (isset($jsonData->type) && $jsonData->type === 'content_block_start' && isset($jsonData->content_block->type) && $jsonData->content_block->type === 'tool_use') {
                            $toolUseBlock = $jsonData->content_block;
                            $toolUseInput = '';
                        } elseif (isset($jsonData->type) && $jsonData->type === 'content_block_delta' && isset($jsonData->delta->type) && $jsonData->delta->type === 'input_json_delta') {
                            $toolUseInput .= $jsonData->delta->partial_json ?? '';
                        } elseif (isset($jsonData->type) && $jsonData->type === 'content_block_stop' && $toolUseBlock !== null) {
                            // Tool use complete — handle skill call
                            $functionName = $toolUseBlock->name ?? '';
                            if (str_starts_with($functionName, 'use_skill_') && class_exists(SkillToolService::class)) {
                                $skillInstructions = SkillToolService::handleSkillCall($functionName, $this->autoSkills);
                                $skillMeta = SkillToolService::getSkillMeta($functionName, $this->autoSkills);
                                if ($skillMeta) {
                                    $this->usedSkills[] = $skillMeta;
                                }

                                if ($skillInstructions) {
                                    $this->emitUsedSkills();

                                    $followUpMessages = array_values($historyMessages);
                                    $followUpMessages[] = [
                                        'role'    => 'assistant',
                                        'content' => [
                                            ['type' => 'tool_use', 'id' => $toolUseBlock->id, 'name' => $functionName, 'input' => json_decode($toolUseInput ?: '{}', true) ?: new stdClass],
                                        ],
                                    ];
                                    $followUpMessages[] = [
                                        'role'    => 'user',
                                        'content' => [
                                            ['type' => 'tool_result', 'tool_use_id' => $toolUseBlock->id, 'content' => $skillInstructions],
                                        ],
                                    ];

                                    $followUpResponse = $client->setStream(true)
                                        ->setModel(EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot)
                                        ->setSystem($system)
                                        ->setTools([])
                                        ->setMessages($followUpMessages)
                                        ->streamEvents(function (object $followJson) use (&$output, &$responsedText, &$total_used_tokens) {
                                            if (isset($followJson->delta->text)) {
                                                $message = $followJson->delta->text;
                                                $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $message);
                                                $output .= $messageFix;
                                                $responsedText .= $message;
                                                $total_used_tokens += countWords($message);
                                                $this->emitStreamChunk($messageFix);
                                            }
                                        });

                                    if (! $followUpResponse->successful()) {
                                        Log::warning('Anthropic follow-up stream request failed.', [
                                            'status' => $followUpResponse->status(),
                                            'type' => $followUpResponse->json('error.type'),
                                            'message' => $followUpResponse->json('error.message'),
                                            'model' => EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot,
                                        ]);
                                        $errorMessage = __('Unable to generate a response from the selected model. Please try another model.');
                                        echo PHP_EOL;
                                        echo "event: data\n";
                                        echo 'data: ' . $errorMessage;
                                        echo "\n\n";
                                        $this->safeFlush();
                                    }
                                }
                            }
                            $toolUseBlock = null;
                        } elseif (isset($jsonData->delta->text)) {
                            $message = $jsonData->delta->text;
                            $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $message);
                            $output .= $messageFix;
                            $responsedText .= $message;
                            $total_used_tokens += countWords($message);
                            $this->emitStreamChunk($messageFix);
                        }
                    });

                if (! $response->successful()) {
                    Log::warning('Anthropic stream request failed.', [
                        'status' => $response->status(),
                        'type' => $response->json('error.type'),
                        'message' => $response->json('error.message'),
                        'model' => EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot,
                    ]);
                    $errorMessage = __('Unable to generate a response from the selected model. Please try another model.');
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $errorMessage;
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }
            }
            

            $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    /**
     * Convert OpenAI Responses API content blocks (input_text, input_image) to Anthropic message format.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function normalizeMessagesForAnthropic(array $messages): array
    {
        return array_map(function (array $message): array {
            $content = $message['content'] ?? '';

            if (! is_array($content)) {
                return $message;
            }

            $needsConversion = false;
            foreach ($content as $block) {
                if (! is_array($block)) {
                    continue;
                }

                $type = (string) ($block['type'] ?? '');
                if (in_array($type, ['input_text', 'input_image', 'image_url'], true)) {
                    $needsConversion = true;
                    break;
                }
            }

            if (! $needsConversion) {
                return $message;
            }

            $converted = [];
            foreach ($content as $block) {
                if (! is_array($block)) {
                    $converted[] = ['type' => 'text', 'text' => (string) $block];

                    continue;
                }

                $type = (string) ($block['type'] ?? '');
                switch ($type) {
                    case 'input_text':
                    case 'text':
                        $converted[] = ['type' => 'text', 'text' => (string) ($block['text'] ?? '')];
                        break;
                    case 'input_image':
                    case 'image_url':
                        $imageBlock = $this->convertImageContentBlockToAnthropic($block);
                        if ($imageBlock !== null) {
                            $converted[] = $imageBlock;
                        }
                        break;
                    default:
                        if (in_array($type, ['image', 'tool_use', 'tool_result', 'thinking'], true)) {
                            $converted[] = $block;
                        } elseif (isset($block['text'])) {
                            $converted[] = ['type' => 'text', 'text' => (string) $block['text']];
                        }
                        break;
                }
            }

            if ($converted === []) {
                return $message;
            }

            $message['content'] = $converted;

            return $message;
        }, $messages);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function convertImageContentBlockToAnthropic(array $block): ?array
    {
        $imageUrl = $block['image_url'] ?? null;
        if (is_array($imageUrl)) {
            $imageUrl = $imageUrl['url'] ?? null;
        }

        if (! is_string($imageUrl) || $imageUrl === '') {
            return null;
        }

        if (str_starts_with($imageUrl, 'data:')) {
            if (! preg_match('/^data:([^;]+);base64,(.+)$/', $imageUrl, $matches)) {
                return null;
            }

            $binaryData = base64_decode($matches[2], true);
            if ($binaryData === false || $binaryData === '') {
                return null;
            }

            return [
                'type'   => 'image',
                'source' => [
                    'type'       => 'base64',
                    'media_type' => $this->detectImageMimeType($binaryData, $matches[1]),
                    'data'       => $matches[2],
                ],
            ];
        }

        if (Str::startsWith($imageUrl, 'http')) {
            return [
                'type'   => 'image',
                'source' => [
                    'type' => 'url',
                    'url'  => $imageUrl,
                ],
            ];
        }

        $path = ltrim($imageUrl, '/');
        if (! is_file($path)) {
            $publicPath = public_path($path);
            if (is_file($publicPath)) {
                $path = $publicPath;
            }
        }

        if (! is_file($path)) {
            return null;
        }

        $imageData = @file_get_contents($path);
        if ($imageData === false) {
            return null;
        }

        return [
            'type'   => 'image',
            'source' => [
                'type'       => 'base64',
                'media_type' => $this->detectImageMimeType($imageData, mime_content_type($path) ?: null),
                'data'       => base64_encode($imageData),
            ],
        ];
    }

    private function detectImageMimeType(string $binaryData, ?string $declaredMimeType = null): string
    {
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_buffer($finfo, $binaryData);
                finfo_close($finfo);
                if (is_string($detected) && in_array($detected, $allowed, true)) {
                    return $detected;
                }
            }
        }

        if (str_starts_with($binaryData, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($binaryData, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }

        if (str_starts_with($binaryData, 'GIF87a') || str_starts_with($binaryData, 'GIF89a')) {
            return 'image/gif';
        }

        if (str_starts_with($binaryData, 'RIFF') && substr($binaryData, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        if ($declaredMimeType !== null && in_array($declaredMimeType, $allowed, true)) {
            return $declaredMimeType;
        }

        return 'image/jpeg';
    }

    private function anthropicOtherStream(Request $request, $chat_bot): StreamedResponse
    {
        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));
        $history[] = ['role' => 'user', 'content' => $prompt];
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';

        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $history, &$total_used_tokens, &$output, &$responsedText, $message_id, $title, $openai_id, $prompt, $chat_bot) {
            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $user = Auth::user();
            $entry = UserOpenai::find($message_id);
            if (is_null($entry)) {
                $entry = new UserOpenai;
                $entry->user_id = $user?->id;
                $entry->input = $prompt;
                $entry->hash = str()->random(256);
                $entry->team_id = $user?->team_id;
                $entry->slug = str()->random(7) . str($user?->fullName())->slug() . '-workbook';
                $entry->openai_id = $openai_id ?? 1;
            }

            $client = app(AnthropicService::class);
            $historyMessages = array_filter($history, function ($item) {
                return $item['role'] !== 'system';
            });
            $system = Arr::first(array_filter($history, function ($item) {
                return $item['role'] === 'system';
            }));

            $system = data_get($system, 'content');
            if (setting('anthropic_default_model') === BedrockEngine::BEDROCK->value) {
                $bedrockService = new BedrockRuntimeService([
                    'region'      => config('filesystems.disks.s3.region'),
                    'version'     => 'latest',
                    'credentials' => [
                        'key'    => config('filesystems.disks.s3.key'),
                        'secret' => config('filesystems.disks.s3.secret'),
                    ],
                ]);
                $driver = $this->createDriver(EntityEnum::CLAUDE_2_1);
                if (! $driver->hasCreditBalance()) {
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }
                $responseBody = $bedrockService->invokeClaude($entry->input);
                if ($responseBody) {
                    $response = self::anthropicBedrockResponse($responseBody);
                    $output = $response['output'];
                    $responsedText = $response['responsedText'];
                    $total_used_tokens = $response['total_used_tokens'];
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();
                }

            } else {
                $response = $client->setStream(true)
                    ->setModel(EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot)
                    ->setSystem($system)
                    ->setMessages(array_values($historyMessages))
                    ->streamEvents(function (object $jsonData) use (&$output, &$responsedText, &$total_used_tokens) {
                        if (! isset($jsonData->delta->text)) {
                            return;
                        }

                        $message = $jsonData->delta->text;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $message);
                        $output .= $messageFix;
                        $responsedText .= $message;
                        $total_used_tokens += countWords($message);

                        echo PHP_EOL;
                        echo "event: data\n";
                        echo 'data: ' . $messageFix;
                        echo "\n\n";
                        $this->safeFlush();
                    });

                if (! $response->successful()) {
                    Log::warning('Anthropic other stream request failed.', [
                        'status' => $response->status(),
                        'type' => $response->json('error.type'),
                        'message' => $response->json('error.message'),
                        'model' => EntityEnum::fromSlug($chat_bot)?->value ?? $chat_bot,
                    ]);
                    $errorMessage = __('Unable to generate a response from the selected model. Please try another model.');
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $errorMessage;
                    echo "\n\n";
                    $this->safeFlush();
                    echo "event: stop\n";
                    echo 'data: [DONE]';
                    echo "\n\n";
                    $this->safeFlush();

                    return null;
                }

                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

            }

            $this->saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    // GeminiService Stream
    private function geminiChatStream(string $chat_bot, $history, $main_message, $chat_type, $contain_images): StreamedResponse
    {
        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $newhistory = convertHistoryToGemini($history);
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));

        if ($contain_images) {
            // I will improve later
            $newhistory = $this->getLastMessageAndImage($newhistory);
            if (count($newhistory['parts']) === 1) {
                $newhistory['parts'][0] = [
                    'text' => $newhistory['parts'][0]['text'],
                ];

                $contain_images = false;
            }

            $newhistory = [$newhistory];
        }
        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $newhistory, &$total_used_tokens, &$output, &$responsedText, $main_message, $contain_images, $chat_type) {

            $chat_id = $main_message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();
            echo "event: message\n";
            echo 'data: ' . $main_message->id . "\n\n";

            if ($contain_images) {
                $driver = $this->createDriver(EntityEnum::GEMINI_1_5_FLASH);
            }

            if (! $driver->hasCreditBalance()) {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('You have no credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return null;
            }

            $client = app(GeminiService::class);

            // Add skill tools only for skills not already covered by preemptive instruction injection
            $geminiSkillTools = [];
            $geminiSkillsForTools = $this->skillsCollectionForToolCalls();
            if ($geminiSkillsForTools->isNotEmpty() && class_exists(SkillToolService::class)) {
                $geminiSkillTools = SkillToolService::geminiTools($geminiSkillsForTools);
            }

            // Add smart image tool if enabled (only for chatPro, skip for council sub-requests)
            if ($chat_type === 'chatPro'
                && ! $this->isCouncilSubRequest
                && MarketplaceHelper::isRegistered('ai-chat-pro-smart-image')
                && SmartImageService::isEnabled()) {
                $geminiSkillTools[] = SmartImageService::geminiToolDefinition();
            }

            try {
                $response = $client
                    ->setHistory($newhistory)
                    ->setTools($geminiSkillTools)
                    ->streamGenerateContent($driver->enum()->value);
            } catch (Throwable $e) {
                Log::error('[StreamDebug] Gemini connection failed', ['error' => $e->getMessage()]);

                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . __('An error occurred while connecting to the AI service. Please try again.');
                echo "\n\n";
                $this->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->safeFlush();

                return;
            }

            while (! $response->getBody()->eof()) {
                $line = trim($client->readLine($response->getBody()));

                if ($line === '' || $line === '[' || $line === ']' || $line === ',') {
                    continue;
                }

                try {
                    $decodedLine = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    if (str_starts_with(trim($line), '{')) {
                        Log::error('JSON decoding error: ' . $e->getMessage());
                        Log::error('Offending line: ' . $line);
                    }

                    continue;
                }

                if (isset($decodedLine['error'])) {
                    $errorMessage = $decodedLine['error']['message'] ?? 'Unknown error occurred.';
                    $formattedMessage = '⚠️ ' . $errorMessage;

                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $formattedMessage;
                    echo "\n\n";
                    $this->safeFlush();

                    break;
                }

                if (! isset($decodedLine['candidates'])) {
                    continue;
                }

                foreach ($decodedLine['candidates'] as $candidate) {
                    $parts = $candidate['content']['parts'] ?? [];
                    foreach ($parts as $part) {
                        // Handle function calls from Gemini
                        if (isset($part['functionCall'])) {
                            $functionName = $part['functionCall']['name'] ?? '';
                            $functionId = $part['functionCall']['id'] ?? '';

                            // Handle search_images — emit SSE for frontend async fetch, then do follow-up for text
                            if ($functionName === 'search_images') {
                                $searchArgs = $part['functionCall']['args'] ?? [];
                                $searchQuery = $searchArgs['query'] ?? '';

                                if ($searchQuery !== '') {
                                    // Emit SSE events for frontend
                                    echo PHP_EOL;
                                    echo "event: function_call\n";
                                    echo 'data: search_images' . "\n\n";
                                    $this->safeFlush();

                                    echo PHP_EOL;
                                    echo "event: smart_image_search\n";
                                    echo 'data: ' . json_encode([
                                        'query'      => $searchQuery,
                                        'message_id' => $main_message->id ?? null,
                                    ]) . "\n\n";
                                    $this->safeFlush();
                                }

                                // Build follow-up history with function response so Gemini generates text
                                // Ensure args is an object (not array) for Gemini API compatibility
                                $imgFunctionCallData = $part['functionCall'];
                                $imgFunctionCallData['args'] = ! empty($imgFunctionCallData['args']) && is_array($imgFunctionCallData['args'])
                                    ? (object) $imgFunctionCallData['args']
                                    : new stdClass;
                                // Preserve the entire part (includes thoughtSignature required by Gemini 3)
                                $modelPart = ['functionCall' => $imgFunctionCallData];
                                if (isset($part['thoughtSignature'])) {
                                    $modelPart['thoughtSignature'] = $part['thoughtSignature'];
                                }

                                $followUpHistory = $newhistory;
                                $followUpHistory[] = [
                                    'role'  => 'model',
                                    'parts' => [$modelPart],
                                ];
                                $followUpHistory[] = [
                                    'role'  => 'user',
                                    'parts' => [['functionResponse' => [
                                        'name'     => $functionName,
                                        'id'       => $functionId,
                                        'response' => ['status' => 'success', 'message' => 'Images are being loaded by the frontend. Now write your text response about the topic.'],
                                    ]]],
                                ];

                                try {
                                    $followUpClient = app(GeminiService::class);
                                    $followUpResponse = $followUpClient
                                        ->setHistory($followUpHistory)
                                        ->setTools([])
                                        ->streamGenerateContent($driver->enum()->value);

                                    while (! $followUpResponse->getBody()->eof()) {
                                        $followLine = trim($followUpClient->readLine($followUpResponse->getBody()));
                                        if ($followLine === '' || $followLine === '[' || $followLine === ']' || $followLine === ',') {
                                            continue;
                                        }

                                        try {
                                            $followDecoded = json_decode($followLine, true, 512, JSON_THROW_ON_ERROR);
                                        } catch (JsonException) {
                                            continue;
                                        }

                                        if (isset($followDecoded['error'])) {
                                            break;
                                        }

                                        if (isset($followDecoded['candidates'])) {
                                            foreach ($followDecoded['candidates'] as $followCandidate) {
                                                $followText = $followCandidate['content']['parts'][0]['text'] ?? '';
                                                if ($followText !== '') {
                                                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $followText);
                                                    $output .= $messageFix;
                                                    $responsedText .= $followText;
                                                    $total_used_tokens += countWords($followText);
                                                    $this->emitStreamChunk($messageFix);
                                                }
                                            }
                                        }
                                        if (connection_aborted()) {
                                            break;
                                        }
                                    }
                                } catch (Throwable) {
                                    // Follow-up failed — images still load, text is skipped
                                }

                                continue;
                            }

                            if (str_starts_with($functionName, 'use_skill_') && class_exists(SkillToolService::class)) {
                                $skillInstructions = SkillToolService::handleSkillCall($functionName, $this->autoSkills);
                                $skillMeta = SkillToolService::getSkillMeta($functionName, $this->autoSkills);
                                if ($skillMeta) {
                                    $this->usedSkills[] = $skillMeta;
                                }

                                if ($skillInstructions) {
                                    $this->emitUsedSkills();

                                    // Build follow-up history with function response
                                    // Preserve thoughtSignature required by Gemini 3

                                    // Ensure args is an object (not array) for Gemini API compatibility
                                    $functionCallData = $part['functionCall'];
                                    $functionCallData['args'] = ! empty($functionCallData['args']) && is_array($functionCallData['args'])
                                        ? (object) $functionCallData['args']
                                        : new stdClass;
                                    $skillModelPart = ['functionCall' => $functionCallData];
                                    if (isset($part['thoughtSignature'])) {
                                        $skillModelPart['thoughtSignature'] = $part['thoughtSignature'];
                                    }

                                    $followUpHistory = $newhistory;
                                    $followUpHistory[] = [
                                        'role'  => 'model',
                                        'parts' => [$skillModelPart],
                                    ];
                                    $followUpHistory[] = [
                                        'role'  => 'user',
                                        'parts' => [['functionResponse' => [
                                            'name'     => $functionName,
                                            'id'       => $functionId,
                                            'response' => ['instructions' => $skillInstructions],
                                        ]]],
                                    ];

                                    $followUpClient = app(GeminiService::class);
                                    $followUpResponse = $followUpClient
                                        ->setHistory($followUpHistory)
                                        ->setTools([])
                                        ->streamGenerateContent($driver->enum()->value);

                                    while (! $followUpResponse->getBody()->eof()) {
                                        $followLine = trim($followUpClient->readLine($followUpResponse->getBody()));
                                        if ($followLine === '' || $followLine === '[' || $followLine === ']' || $followLine === ',') {
                                            continue;
                                        }

                                        try {
                                            $followDecoded = json_decode($followLine, true, 512, JSON_THROW_ON_ERROR);
                                        } catch (JsonException) {
                                            continue;
                                        }

                                        if (isset($followDecoded['error'])) {
                                            break;
                                        }

                                        if (isset($followDecoded['candidates'])) {
                                            foreach ($followDecoded['candidates'] as $followCandidate) {
                                                $followParts = $followCandidate['content']['parts'] ?? [];
                                                foreach ($followParts as $followPart) {
                                                    $followText = $followPart['text'] ?? '';
                                                    if ($followText !== '') {
                                                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $followText);
                                                        $output .= $messageFix;
                                                        $responsedText .= $followText;
                                                        $total_used_tokens += countWords($followText);
                                                        $this->emitStreamChunk($messageFix);
                                                    }
                                                }
                                            }
                                        }

                                        if (connection_aborted()) {
                                            break;
                                        }
                                    }
                                }
                            }

                            continue;
                        }

                        // Handle regular text
                        $text = $part['text'] ?? '';
                        if ($text === '') {
                            continue;
                        }
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                        $output .= $messageFix;
                        $responsedText .= $text;
                        $total_used_tokens += countWords($text);
                        $this->emitStreamChunk($messageFix);
                    }

                    if (connection_aborted()) {
                        break;
                    }
                }
            }

            $this->saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    public function getLastMessageAndImage($newhistory)
    {
        return Arr::last($newhistory);
    }

    private function geminiOtherStream(Request $request, string $chat_bot): StreamedResponse
    {
        $driver = $this->createDriver(EntityEnum::fromSlug($chat_bot));
        $prompt = $request->get('prompt');
        $message_id = $request->get('message_id');
        $openai_id = $request->get('openai_id');
        $title = $request->get('title');

        $history[] = [
            'parts' => [
                [
                    'text' => $prompt,
                ],
            ],
            'role' => 'user',
        ];

        $total_used_tokens = 0;
        $output = '';
        $responsedText = '';
        $this->prepareStreamEnvironment();

        return response()->stream(function () use ($driver, $history, &$total_used_tokens, &$output, &$responsedText, $message_id, $title, $openai_id, $prompt) {
            $user = Auth::user();
            $entry = UserOpenai::find($message_id);
            if (is_null($entry)) {
                $entry = new UserOpenai;
                $entry->user_id = $user->id;
                $entry->input = $prompt;
                $entry->hash = str()->random(256);
                $entry->team_id = $user->team_id;
                $entry->slug = str()->random(7) . str($user?->fullName())->slug() . '-workbook';
                $entry->openai_id = $openai_id ?? 1;
            }

            echo "event: message\n";
            echo 'data: ' . $message_id . "\n\n";

            $client = app(GeminiService::class);
            $response = $client
                ->setHistory($history)
                ->streamGenerateContent($driver->enum()->value);

            while (! $response->getBody()->eof()) {

                $line = trim($client->readLine($response->getBody()));

                if ($line === '' || $line === '[' || $line === ']' || $line === ',') {
                    continue;
                }

                try {
                    $decodedLine = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

                    if ($decodedLine === null || ! isset($decodedLine['candidates'])) {
                        Log::info('Decoded line does not contain expected data: ' . json_encode($decodedLine));

                        continue;
                    }
                } catch (JsonException $e) {
                    if (str_starts_with($line, '{')) {
                        Log::error('JSON decoding error: ' . $e->getMessage());
                        Log::error('Offending line: ' . $line);
                    }

                    continue;
                }
                if ($decodedLine === null || ! isset($decodedLine['candidates'])) {
                    continue;
                }

                foreach ($decodedLine['candidates'] as $candidate) {
                    $text = $candidate['content']['parts'][0]['text'];
                    $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $text);
                    $output .= $messageFix;
                    $responsedText .= $text;
                    $total_used_tokens += countWords($text);
                    if (connection_aborted()) {
                        break;
                    }
                    echo PHP_EOL;
                    echo "event: data\n";
                    echo 'data: ' . $messageFix;
                    echo "\n\n";
                    $this->safeFlush();
                }
            }

            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->safeFlush();

            $this->saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    private function anthropicBedrockResponse($responseBody): array
    {
        $completion = $responseBody['completion'];
        $parts = explode(':', $completion, 2);
        if (isset($parts[1])) {
            $completion = trim($parts[1]);
        }

        $words = explode(' ', $completion);
        $output = $completion;
        $responsedText = $completion;
        $total_used_tokens = count($words);
        foreach ($words as $word) {
            $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $word) . ' ';

            echo PHP_EOL;
            echo "event: data\n";
            echo 'data: ' . $messageFix;
            echo "\n\n";
            $this->safeFlush();

            if (connection_aborted()) {
                break;
            }
        }

        return [
            'output'            => $output,
            'responsedText'     => $responsedText,
            'total_used_tokens' => $total_used_tokens,
        ];
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function injectTitleInstruction(array $history): array
    {
        $instruction = 'IMPORTANT: You must begin your reply with EXACTLY one raw JSON line in this format: {"title":"short descriptive title based on the user message"}'
            . "\n" . 'The title must summarize what the user is asking about. Then write one blank line, then your full answer.'
            . "\n" . 'Do NOT wrap the JSON in code fences, backticks, or markdown. Do not wrap the answer in JSON. Only the first line must be raw JSON.';

        foreach ($history as $index => $message) {
            if (in_array($message['role'], ['system', 'user']) && is_string($message['content'] ?? null)) {
                $history[$index]['content'] = $message['content'] . "\n\n" . $instruction;

                break;
            }
        }

        return $history;
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function parseTitleFromBuffer(string $buffer): array
    {
        $cleaned = preg_replace('/^```[\w]*\s*\n?/', '', trim($buffer));
        $cleaned = preg_replace('/\n```\s*$/', '', $cleaned);
        $cleaned = trim($cleaned);

        if (preg_match('/(\{"title"\s*:\s*"[^"]*"[^}]*\})/', $cleaned, $matches)) {
            $decoded = json_decode($matches[1], true);
            if (json_last_error() === JSON_ERROR_NONE && ! empty($decoded['title']) && is_string($decoded['title'])) {
                $title = $this->normalizeStreamedChatTitle($decoded['title']);
                $replaceCount = 0;
                $remainder = trim(str_replace($matches[0], '', $cleaned, $replaceCount));

                return [$title !== '' ? $title : null, $remainder];
            }
        }

        return [null, $buffer];
    }

    private function normalizeStreamedChatTitle(string $title): string
    {
        return trim(trim($title), '*');
    }

    private function emitChatTitle(?UserOpenaiChat $chat, string $title): void
    {
        $title = $this->normalizeStreamedChatTitle($title);

        if (! $chat || $title === '') {
            return;
        }

        $chat->title = $title;
        $chat->save();

        echo PHP_EOL;
        echo "event: title\n";
        echo 'data: ' . json_encode(['chat_id' => $chat->id, 'title' => $title]);
        echo "\n\n";
        $this->safeFlush();
    }

    private function generateFallbackChatTitleFromPrompt(string $prompt): string
    {
        $prompt = trim(strip_tags($prompt));
        if ($prompt === '') {
            return '';
        }

        try {
            $title = app(AiCompletionService::class)->complete(
                'You are a chatbot. Generate a short, descriptive title (maximum 6 words) for an image generation chat based on the user prompt. Return only the title without quotation marks.',
                'User prompt: ' . $prompt
            );

            $title = trim($title, " \t\n\r\0\x0B\"'");

            return $title !== '' ? $title : $this->truncatePromptAsChatTitle($prompt);
        } catch (\Throwable) {
            return $this->truncatePromptAsChatTitle($prompt);
        }
    }

    private function truncatePromptAsChatTitle(string $prompt): string
    {
        $words = preg_split('/\s+/', $prompt) ?: [];
        $titleWords = array_slice($words, 0, 6);
        $title = implode(' ', $titleWords);

        if (count($words) > 6) {
            $title .= '...';
        }

        return $title;
    }

    private function injectSmartImageInstruction(array $history): array
    {
        $instruction = SmartImageService::systemPromptAddition();

        foreach ($history as $index => $message) {
            if (in_array($message['role'], ['system', 'user']) && is_string($message['content'] ?? null)) {
                $history[$index]['content'] = $instruction . "\n\n" . $message['content'];

                break;
            }
        }

        return $history;
    }

    private function injectEntityHighlightInstruction(array $history): array
    {
        $instruction = EntityHighlightService::systemPromptAddition();

        foreach ($history as $index => $message) {
            if (in_array($message['role'], ['system', 'user']) && is_string($message['content'] ?? null)) {
                $history[$index]['content'] = $instruction . "\n\n" . $message['content'];

                break;
            }
        }

        return $history;
    }

    /**
     * Parse, persist, and strip entity highlight annotations from the stream output.
     */
    private function persistEntityHighlights(string $output, int $messageId, $main_message): string
    {
        if (! MarketplaceHelper::isRegistered('ai-chat-pro-entity-highlight')) {
            return $output;
        }

        $entities = EntityHighlightService::parseAnnotations($output);

        if (! empty($entities)) {
            $userId = $main_message->user_id ?? Auth::id();

            if (! $userId && ! empty($main_message->user_openai_chat_id)) {
                $userId = UserOpenaiChat::whereId($main_message->user_openai_chat_id)->value('user_id');
            }

            try {
                EntityHighlightService::saveForMessage(
                    $userId ? (int) $userId : null,
                    $messageId,
                    $entities
                );
            } catch (Throwable $e) {
                Log::warning('Failed to persist entity highlights', [
                    'message_id' => $messageId,
                    'user_id'    => $userId,
                    'error'      => $e->getMessage(),
                ]);
            }

            // Emit entity highlights as SSE event so frontend can apply them
            echo PHP_EOL;
            echo "event: entity_highlights\n";
            echo 'data: ' . json_encode($entities);
            echo "\n\n";
            $this->safeFlush();
        }

        return EntityHighlightService::stripAnnotationBlock($output);
    }

    private function injectSuggestionsInstruction(array $history): array
    {
        $instruction = 'REQUIRED METADATA — follow these rules exactly:'
            . "\n" . 'After your complete answer, you MUST append a blank line then one raw JSON line in this exact format:'
            . "\n" . '{"suggestions":["2-6 word item","2-6 word item","2-6 word item","2-6 word item"]}'
            . "\n" . 'The 4 items should be diverse, actionable follow-up prompts related to the topic.'
            . "\n"
            . "\n" . 'Skip the JSON ONLY if the last user message is trivial (greetings, ok, thanks, yes/no, bye, short reactions).'
            . "\n"
            . "\n" . 'This JSON is machine-parsed metadata. Your visible answer must NOT mention, introduce, or reference it in any way. End your answer naturally, then blank line, then the raw JSON with no headings, labels, or code fences around it.';

        for ($index = count($history) - 1; $index >= 0; $index--) {
            if (($history[$index]['role'] ?? '') === 'user' && is_string($history[$index]['content'] ?? null)) {
                $history[$index]['content'] = $history[$index]['content'] . "\n\n" . $instruction;

                return $history;
            }
        }

        foreach ($history as $index => $message) {
            if (($message['role'] ?? '') === 'system' && is_string($message['content'] ?? null)) {
                $history[$index]['content'] = $message['content'] . "\n\n" . $instruction;

                break;
            }
        }

        return $history;
    }

    private function injectGrok43QualityInstruction(array $history): array
    {
        $instruction = 'Response quality guidelines:'
            . "\n" . '1) Start with a direct answer in 1-2 sentences.'
            . "\n" . '2) Then provide a clear, structured breakdown (bullets or short paragraphs with enough detail to be useful).'
            . "\n" . '3) Prefer practical and specific explanations over generic definitions.'
            . "\n" . '4) Include a quick real-world example when it improves clarity.'
            . "\n" . '5) For explanatory questions, target 250-500 words unless the user explicitly asks for a short answer.'
            . "\n" . '6) End with one practical next step or use-case.'
            . "\n" . '7) Avoid repetition and unnecessary disclaimers, but do not sacrifice depth for brevity.';

        // Keep this as the last system message so it has highest priority.
        $history[] = [
            'role' => 'system',
            'content' => $instruction,
        ];

        return $history;
    }

    /**
     * Strip suggestions JSON block from saved output/response so it doesn't appear on reload or copy.
     */
    private function stripSuggestionsJson(string $text): string
    {
        // Handle both raw newlines and <br/> line separators — standard format {"suggestions":[...]}
        $text = preg_replace('/\s*(?:<br\s*\/?>|\n)*\s*\{[\s\n]*(?:<br\s*\/?>|\n)*\s*"suggestions"\s*:\s*\[[\s\S]*?\]\s*(?:<br\s*\/?>|\n)*\s*\}\s*$/i', '', $text);

        // Also strip mid-text occurrences (in case entity block comes after)
        $text = preg_replace('/\s*(?:<br\s*\/?>|\n)*\s*\{[\s\n]*(?:<br\s*\/?>|\n)*\s*"suggestions"\s*:\s*\[[\s\S]*?\]\s*(?:<br\s*\/?>|\n)*\s*\}/i', '', $text);

        // Strip malformed suggestions JSON — model sometimes outputs {"item1","item2"} without "suggestions": key
        $text = preg_replace('/\s*(?:<br\s*\/?>|\n)*\s*\{\s*"[^"]{2,60}"\s*,\s*"[^"]{2,60}"[\s\S]*?\}\s*$/i', '', $text);

        // Strip bare "entity-highlights" text leaked from AI
        $text = preg_replace('/\s*(?:<br\s*\/?>|\n)*\s*entity[- ]?highlights?\s*$/i', '', $text);

        return rtrim($text);
    }

    /**
     * @return array{0: ?array<string, mixed>, 1: string}
     */
    private function parseSuggestionsFromBuffer(string $buffer): array
    {
        $cleaned = preg_replace('/\s*```\s*$/', '', rtrim($buffer));

        if (preg_match('/(\{"suggestions"\s*:\s*\[.*\]\s*\})\s*$/s', $cleaned, $matches)) {
            $decoded = json_decode($matches[1], true);
            if (
                json_last_error() === JSON_ERROR_NONE &&
                ! empty($decoded['suggestions']) &&
                is_array($decoded['suggestions'])
            ) {
                $beforeJson = rtrim(substr($cleaned, 0, strrpos($cleaned, $matches[1])));

                return [$decoded, $beforeJson];
            }
        }

        return [null, $buffer];
    }

    private function emitSuggestions(array $payload, $main_message): void
    {
        echo PHP_EOL;
        echo "event: suggestions\n";
        echo 'data: ' . json_encode($payload);
        echo "\n\n";
        $this->safeFlush();

        $main_message->suggestions_response = $payload;
        $main_message->save();
    }

    public function saveStreamResponse($main_message, $chat, $responsedText, $output, $total_used_tokens, $driver, bool $applyUsageBilling = true): void
    {
        if ($this->titleBuffer !== '') {
            echo PHP_EOL;
            echo "event: data\n";
            echo 'data: ' . $this->titleBuffer;
            echo "\n\n";
            $this->safeFlush();
            $this->titleBuffer = '';
        }

        if ($this->isFirstMessage && $chat) {
            [$title, $cleanText] = $this->parseTitleFromBuffer($responsedText);

            if ($title !== null) {
                $responsedText = $cleanText;
                $output = (string) preg_replace('/^\s*(```[\w]*\s*(<br\s*\/?>|\s)*)?\{"title"\s*:\s*"[^"]*"[^}]*\}\s*(```\s*)?(<br\s*\/?>|\s)*/i', '', $output);

                $this->emitChatTitle($chat, $title);
            } elseif ($chat->shouldAutoGenerateTitleFromStreamMessage($main_message)) {
                $fallbackTitle = $this->generateFallbackChatTitleFromPrompt((string) $main_message->input);
                if ($fallbackTitle !== '') {
                    $this->emitChatTitle($chat, $fallbackTitle);
                }
            }

            $this->isFirstMessage = false;
        }

        // If still in entity block suppression, discard the buffer entirely (it's all entity/suggestions data)
        if ($this->entityBlockSuppressed) {
            $this->suggestionsBuffer = '';
            $this->entityBlockSuppressed = false;
        }

        // Flush any remaining suggestions buffer content (strip headings/JSON/entity blocks, emit clean text)
        if ($this->suggestionsBuffer !== '') {
            $buffered = (string) preg_replace('/\s*(<br\s*\/?>)*\s*,*\s*(```[\w]*\s*(<br\s*\/?>|\s)*)?\[?\s*\{[\s\S]*\}\s*\]?\s*,*\s*(```\s*)?(<br\s*\/?>|\s)*$/si', '', $this->suggestionsBuffer);
            // Strip entity-highlights blocks or bare entity text
            $buffered = (string) preg_replace('/\s*(<br\s*\/?>|\n)*\s*:::?\s*(<br\s*\/?>|\n)*\s*(entity[- ]?highlights?\s*(<br\s*\/?>|\n)*\s*)?(\[?\{[\s\S]*"text"\s*:[\s\S]*)?$/i', '', $buffered);
            $buffered = (string) preg_replace('/\s*(<br\s*\/?>|\n)*\s*entity[- ]?highlights?\s*$/i', '', $buffered);
            $buffered = rtrim($buffered);
            if ($buffered !== '') {
                echo PHP_EOL;
                echo "event: data\n";
                echo 'data: ' . $buffered;
                echo "\n\n";
                $this->safeFlush();
            }
            $this->suggestionsBuffer = '';
        }

        if ($this->shouldGenerateSuggestions) {
            [$suggestionsPayload, $cleanText] = $this->parseSuggestionsFromBuffer($responsedText);

            if ($suggestionsPayload !== null) {
                $responsedText = $cleanText;
                $output = (string) preg_replace('/\s*(<br\s*\/?>)*\s*(```[\w]*\s*(<br\s*\/?>|\s)*)?\{"suggestions"\s*:\s*\[.*\]\s*\}\s*(```\s*)?(<br\s*\/?>|\s)*$/si', '', $output);

                $this->emitSuggestions($suggestionsPayload, $main_message);
            }

            $this->shouldGenerateSuggestions = false;
        }

        // Emit used skills event (for manual skills that didn't go through function calling)
        $this->emitUsedSkills();

        // Persist and emit entity highlights BEFORE [DONE] so frontend receives them
        if (! $this->tempChatActive && ! $this->isCouncilSubRequest && MarketplaceHelper::isRegistered('ai-chat-pro-entity-highlight')) {
            $output = $this->persistEntityHighlights($output, (int) $main_message->id, $main_message);
            $responsedText = EntityHighlightService::stripAnnotationBlock($responsedText);
            $this->entityHighlightsEnabled = false;
        }

        echo "event: stop\n";
        echo 'data: [DONE]';
        echo "\n\n";
        $this->safeFlush();

        if ($this->tempChatActive) {
            if ($chat) {
                $this->addToTempHistory($chat->id, [
                    'role'    => 'assistant',
                    'content' => $responsedText,
                ]);

                $chat->messages()->delete();
            }

            return;
        }

        // Strip suggestions JSON from output before saving
        $output = $this->stripSuggestionsJson($output);
        $responsedText = $this->stripSuggestionsJson($responsedText);

        // Strip leaked function-call text (e.g. search_images({"query":"..."})) so it doesn't pollute chat history
        $output = preg_replace('/search_images\s*\(\s*\{[^}]*\}\s*\)/', '', $output);
        $responsedText = preg_replace('/search_images\s*\(\s*\{[^}]*\}\s*\)/', '', $responsedText);

        // Persist smart images to database if present in output
        $this->persistSmartImages($main_message, $output);

        $main_message->response = $responsedText;
        $main_message->output = $output;
        $main_message->credits = $total_used_tokens;
        $main_message->words = $total_used_tokens;

        if (! empty($this->usedSkills)) {
            $main_message->used_skills = $this->usedSkills;
        }

        if ($main_message instanceof UserOpenaiChatMessage
            && Schema::hasColumn($main_message->getTable(), 'model_slug')
            && trim((string) ($main_message->model_slug ?? '')) === ''
            && $driver instanceof BaseDriver) {
            try {
                $main_message->model_slug = $driver->enum()->slug();
            } catch (\Throwable) {
                // keep null
            }
        }

        $main_message->save();

        $deferMultiModelBilling = $main_message instanceof UserOpenaiChatMessage
            && MultiModelCreditService::shouldDeferCreditCharge($main_message);

        if ($applyUsageBilling && ! $deferMultiModelBilling) {
            if ($main_message instanceof UserOpenaiChatMessage
                && MultiModelCreditService::isMultiModelCompareMessage($main_message)) {
                MultiModelCreditService::chargeStreamResponse(
                    $main_message,
                    $responsedText,
                    $main_message->user_id ? User::query()->find($main_message->user_id) : Auth::user()
                );
            } else {
                if ($chat) {
                    $chat->total_credits += $total_used_tokens;
                    $chat->save();
                }

                $driver?->input($responsedText)->calculateCredit()->decreaseCredit();
                Usage::getSingle()->updateWordCounts($driver?->calculate());
            }
        }
    }

    /**
     * Extract and persist smart images from the stream output to the database.
     */
    private function persistSmartImages($main_message, string $output): void
    {
        if (! MarketplaceHelper::isRegistered('ai-chat-pro-smart-image')) {
            return;
        }

        if (preg_match('/:::smart-images\s*\n(.*?)\n\s*:::/s', $output, $matches)) {
            try {
                $images = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
                if (! empty($images) && is_array($images)) {
                    SmartImageService::saveForMessage(
                        $main_message->id,
                        $main_message->user_id,
                        $images[0]['title'] ?? 'image search',
                        $images
                    );
                }
            } catch (Throwable $e) {
                // Silently fail — images will still display from the output
            }
        }
    }

    private function saveOtherStreamResponse($entry, $title, $responsedText, $output, $total_used_tokens, $driver): void
    {
        $entry->title = $title ?: null;
        $entry->credits = $total_used_tokens;
        $entry->words = $total_used_tokens;
        $entry->response = $responsedText;
        $entry->output = $output;
        $entry->save();

        $driver->input($responsedText)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());
    }

}
