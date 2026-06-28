<?php

namespace App\Http\Controllers\OpenAi;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity as EntityFacade;
use App\Domains\Entity\Models\Entity;
use App\Extensions\AiChatProImageChat\System\Services\AIChatImageService;
use App\Extensions\AIChatProSkills\System\Models\Skill;
use App\Extensions\AIChatProSkills\System\Services\SkillOrchestratorService;
use App\Extensions\ModelCouncil\System\Services\ModelCouncilService;
use App\Extensions\SocialMedia\System\Models\SocialMediaPostDailyMetric;
use App\Extensions\SocialMediaAgent\System\Models\SocialMediaAgent;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\MarketplaceHelper;
use App\Helpers\Classes\PlanHelper;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OpenAIGenerator;
use App\Models\OpenaiGeneratorFilter;
use App\Models\PdfData;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SettingTwo;
use App\Models\Usage;
use App\Models\UserOpenai;
use App\Models\UserOpenaiChat;
use App\Models\UserOpenaiChatMessage;
use App\Services\Stream\StreamService;
use App\Services\VectorService;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;
use JsonException;
use Random\RandomException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Illuminate\Support\Facades\Log;

class GeneratorController extends Controller
{
    protected bool $realtimeCreditsFailed = false;

    /**
     * Perplexity history is budgeted by CHARACTERS, not message count, so we don't lose
     * context when recent turns happen to be tiny (e.g. "ok", "thanks") nor blow the
     * window when they happen to be huge.
     *
     * sonar-pro has a 200k token context window (~768k chars). The upstream
     * addPreviousMessagesToHistory already caps total history at 100k chars (~25k tokens),
     * so we mirror that here. Worst case remains ~25k tokens of history, leaving ~175k
     * tokens for the system prompt, Perplexity's web-search result injections, and the
     * 8k output tokens.
     */
    private const PERPLEXITY_HISTORY_CHAR_BUDGET = 100000;

    /** Per-message char cap; prevents a single huge turn from monopolizing the budget. ~3k tokens. */
    private const PERPLEXITY_MAX_MESSAGE_CHARS = 12000;

    protected $settings;

    protected $settings_two;

    public StreamService $streamService;

    public function __construct()
    {
        $this->settings = Setting::getCache();
        $this->settings_two = SettingTwo::getCache();
        $this->middleware(function (Request $request, $next) {
            ApiHelper::setOpenAiKey($this->settings);

            return $next($request);
        });
        $this->streamService = new StreamService($this->settings, $this->settings_two);
    }

    public function realtime(): View
    {
        return view('panel.admin.openai.realtime.index');
    }

    /**
     * @throws GuzzleException
     */
    public function buildStreamedOutput(Request $request): ?StreamedResponse
    {
        $template_type = $request->get('template_type', 'chatbot');

        // If the template type is chat, then we will build a chat streamed output or other ai template streamed output
        return match ($template_type) {
            'chatbot', 'vision', 'chatPro', 'chatPro-image', 'socialMediaAgent' => $this->buildChatStreamedOutput($request),
            'chatPro-council' => $this->buildCouncilStreamedOutput($request),
            'chatPro-council-summary' => $this->buildCouncilSummaryStreamedOutput($request),
            default => $this->buildOtherStreamedOutput($request),
        };
    }

    /**
     * @throws GuzzleException
     */
    public function buildChatStreamedOutput(Request $request): ?StreamedResponse
    {
        $this->realtimeCreditsFailed = false;

        $chatParams = $this->extractChatParameters($request);

        if (empty($chatParams)) {
            return $this->streamErrorResponse(0, __('Chat not found. Please refresh and try again.'));
        }

        $user = Auth::user();

        if (
            ! empty($request->shared_message_uuid) &&
            (
                (
                    MarketplaceHelper::isRegistered('multi-model') &&
                    ((bool) setting('ai_chat_pro_multi_model_feature', '1'))
                ) ||
                (
                    MarketplaceHelper::isRegistered('model-council') &&
                    ((bool) setting('ai_chat_pro_model_council_feature', '1'))
                )
            )
        ) {
            $chatParams['shared_message_uuid'] = $request->get('shared_message_uuid');
        }

        $chatParams['retry_vector'] = (int) $request->get('retry_vector') === 1;
        $chatParams['generate_image_button'] = (int) $request->get('generate_image_button') === 1;
        $chatParams['file_search_button'] = (int) $request->get('file_search_button') === 1 && (int) setting('openai_file_search', 0) === 1;

        $message = $this->createChatMessage($user, $chatParams);
        $tempChatActive = false;

        if (
            $chatParams['chat_type'] === 'chatPro'
            && MarketplaceHelper::isRegistered('ai-chat-pro')
            && $chatParams['generate_image_button']
            && (bool) setting('ai_chat_pro_image_generation_feature', '0')
        ) {
            return $this->streamService->streamGeneratedImageResponse($message, $chatParams);
        }

        $chat_bot = $this->determineChatBot($chatParams['chatbot_front_model']);
        $default_ai_engine = $this->determineAiEngine($chat_bot, $chatParams['chatbot_front_model']);

        $isPerplexityModel = ($chatParams['chatbot_front_model'] ?? '') === EntityEnum::PERPLEXITY->value
            || $chat_bot === EntityEnum::PERPLEXITY->value;
        $usePerplexityWebSearch = $chatParams['realtime'] && setting('default_realtime') === 'perplexity';
        $usePerplexityStream = (
            $usePerplexityWebSearch || $isPerplexityModel
        ) && ! empty(setting('perplexity_key'))
            && ! $chatParams['contain_images'];

        if ($usePerplexityStream) {
            $history = $this->buildChatHistory(
                $chatParams,
                $message->user_openai_chat_id,
                $usePerplexityWebSearch,
                $message->id
            );
            if ($this->realtimeCreditsFailed) {
                return $this->streamErrorResponse($message->id, __('Insufficient credits for realtime search. Please check your credits and try again.'));
            }

            return $this->streamPerplexityRealtime($chatParams, $message, $history, $usePerplexityWebSearch);
        }

        $history = $this->buildChatHistory($chatParams, $message->user_openai_chat_id, false, $message->id);

        if ($this->realtimeCreditsFailed) {
            return $this->streamErrorResponse($message->id, __('Insufficient credits for realtime search. Please check your credits and try again.'));
        }

        return $this->streamService->ChatStream(
            $chat_bot,
            $history,
            $message,
            $chatParams,
            $default_ai_engine
        );
    }

    public function buildCouncilStreamedOutput(Request $request): StreamedResponse
    {
        if (! MarketplaceHelper::isRegistered('model-council')) {
            return response()->stream(function () {
                echo "event: message\n";
                echo "data: 0\n\n";

                echo "event: data\n";
                echo 'data: ' . __('Model Council is not available.');
                echo "\n\n";
                flush();

                echo "event: stop\n";
                echo "data: [DONE]\n\n";
                flush();
            }, 404, [
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
                'Content-Type'      => 'text/event-stream',
            ]);
        }

        $chatParams = $this->extractChatParameters($request);
        if (empty($chatParams)) {
            return response()->stream(function () {
                echo "event: message\n";
                echo "data: 0\n\n";

                echo "event: data\n";
                echo 'data: ' . __('Chat not found. Please refresh and try again.');
                echo "\n\n";
                flush();

                echo "event: stop\n";
                echo "data: [DONE]\n\n";
                flush();
            }, 404, [
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
                'Content-Type'      => 'text/event-stream',
            ]);
        }

        $history = $this->buildChatHistory($chatParams, $chatParams['chat_id']);

        return app(ModelCouncilService::class)->streamCouncilResponse(
            $request,
            $chatParams,
            $history,
            Auth::user(),
        );
    }

    public function buildCouncilSummaryStreamedOutput(Request $request): StreamedResponse
    {
        if (! MarketplaceHelper::isRegistered('model-council')) {
            return response()->stream(function () {
                echo "event: message\n";
                echo "data: 0\n\n";

                echo "event: data\n";
                echo 'data: ' . __('Model Council is not available.');
                echo "\n\n";
                flush();

                echo "event: stop\n";
                echo "data: [DONE]\n\n";
                flush();
            }, 404, [
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
                'Content-Type'      => 'text/event-stream',
            ]);
        }

        $chatParams = $this->extractChatParameters($request);
        if (empty($chatParams)) {
            return response()->stream(function () {
                echo "event: message\n";
                echo "data: 0\n\n";

                echo "event: data\n";
                echo 'data: ' . __('Chat not found. Please refresh and try again.');
                echo "\n\n";
                flush();

                echo "event: stop\n";
                echo "data: [DONE]\n\n";
                flush();
            }, 404, [
                'Cache-Control'     => 'no-cache',
                'X-Accel-Buffering' => 'no',
                'Connection'        => 'keep-alive',
                'Content-Type'      => 'text/event-stream',
            ]);
        }

        return app(ModelCouncilService::class)->streamCouncilSummaryFromShared(
            $request,
            $chatParams,
            Auth::user(),
        );
    }

    private function extractChatParameters(Request $request): array
    {
        $chat_id = $request->get('chat_id');
        $chat = UserOpenaiChat::with('category')->find($chat_id);

        if (! $chat) {
            return [];
        }

        $data = [
            'prompt'              => $request->get('prompt'),
            'realtime'            => (int) $request->get('realtime') === 1,
            'chat_brand_voice'    => $request->get('chat_brand_voice'),
            'brand_voice_prod'    => $request->get('brand_voice_prod'),
            'chat_id'             => $chat_id,
            'chat_type'           => $request->get('template_type'),
            'agent_id'            => $request->integer('chat_open_ai_agent_id') ?: null,
            'images'              => $request->get('images', []),
            'pdfname'             => $request->get('pdfname', null),
            'pdfpath'             => $request->get('pdfpath', null),
            'assistant'           => $request->get('assistant', null),
            'chatbot_front_model' => $request->get('chatbot_front_model', null),
            'chat'                => $chat,
            'openRouter'          => $this->determineOpenRouter($request->get('chatbot_front_model', null)),
            'contain_images'      => (int) $request->get('contain_images') === 1,
            'auto_skills'         => collect(),
            'used_skills'         => [],
        ];

        // Resolve selected skill IDs (from chat UI) and auto-use skills into real Skill models.
        // StreamService expects actual Skill model objects in auto_skills.
        if (class_exists(Skill::class) && $request->user()) {
            $selectedSkillIds = collect(explode(',', (string) $request->get('skill_ids', '')))
                ->map(static fn ($id) => (int) trim($id))
                ->filter(static fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();
            $data['selected_skill_ids'] = $selectedSkillIds;

            $skillsQuery = $request->user()
                ->belongsToMany(Skill::class, 'user_skills')
                ->where('skills.status', 'active');

            if (! empty($selectedSkillIds)) {
                // Orchestrate only among explicit skill_ids sent by chat UI.
                $selectedSkills = (clone $skillsQuery)
                    ->whereIn('skills.id', $selectedSkillIds)
                    ->select('skills.*')
                    ->get();

                if ($selectedSkills->isNotEmpty()) {
                    $finalSkills = app(SkillOrchestratorService::class)->pickBestSkills(
                        $selectedSkills,
                        (string) ($data['prompt'] ?? '')
                    );

                    if ($finalSkills->isNotEmpty()) {
                        $data['auto_skills'] = $finalSkills->values();
                    } else {
                        // Safety fallback: first selected skill.
                        $data['auto_skills'] = collect([$selectedSkills->first()]);
                    }
                } else {
                    $data['auto_skills'] = collect();
                }
            } 
        }

        if ($request->get('template_type') === 'chatPro-image' && MarketplaceHelper::isRegistered('ai-chat-pro-image-chat')) {
            $imageParams = AIChatImageService::extractImageChatParameters($request);
            $data += $imageParams;

            if (! empty($imageParams['edit_tab'])) {
                $data['prompt'] = AIChatImageService::buildEditPrompt(
                    (string) ($data['prompt'] ?? ''),
                    $imageParams['edit_tab'],
                    $imageParams['edit_mode'] ?? 'text',
                    $imageParams['edit_has_highlights'] ?? false,
                );
            }

            if (empty($data['prompt']) && ! empty($imageParams['reimagine_prompt'])) {
                $data['prompt'] = $imageParams['reimagine_prompt'];
            }
        }

        return $data;
    }

    private function determineChatBot(?string $chatbot_front_model): string
    {
        $default_ai_engine = setting('default_ai_engine', EngineEnum::OPEN_AI->value);

        if ($default_ai_engine === EngineEnum::OPEN_AI->value) {
            $chat_bot = $this->settings?->openai_default_model ?: EntityEnum::GPT_4_O->value;
        } elseif ($default_ai_engine === EngineEnum::GEMINI->value) {
            $chat_bot = setting('gemini_default_model', 'gemini-1.5-pro-latest');
        } elseif ($default_ai_engine === EngineEnum::ANTHROPIC->value) {
            $chat_bot = setting('anthropic_default_model', EntityEnum::CLAUDE_3_OPUS->value);
        } elseif ($default_ai_engine === EngineEnum::DEEP_SEEK->value) {
            $chat_bot = setting('deepseek_default_model', EntityEnum::DEEPSEEK_CHAT->value);
        } elseif ($default_ai_engine === EngineEnum::X_AI->value) {
            $chat_bot = setting('xai_default_model', EntityEnum::GROK_4_3->value);
        } else {
            $chat_bot = $this->settings?->openai_default_model ?: EntityEnum::GPT_4_O->value;
        }

        $chat_bot_model = PlanHelper::userPlanAiModel();
        if ($chat_bot_model && empty($chatbot_front_model)) {
            $default_ai_engine_new = Entity::query()
                ->where('key', $chat_bot)
                ->first()
                ?->getAttribute('default_ai_engine');
            if ($default_ai_engine_new) {
                $chat_bot = $chat_bot_model;
            }
        }

        if (! empty($chatbot_front_model)) {
            $engine = Entity::query()
                ->where('key', $chatbot_front_model)
                ->first();

            // Accept frontend model when it is either persisted in entities table
            // or defined as a valid enum model.
            if ($engine || EntityEnum::fromSlug($chatbot_front_model)) {
                $chat_bot = $chatbot_front_model;
            }
        }

        return $chat_bot;
    }

    private function determineAiEngine(string $chat_bot, ?string $chatbot_front_model): string
    {
        $default_ai_engine = setting('default_ai_engine', EngineEnum::OPEN_AI->value);

        if (! empty($chatbot_front_model)) {
            $engine = Entity::query()
                ->where('key', $chatbot_front_model)
                ->first();

            if ($engine) {
                $engineValue = $engine->engine;
                if ($engineValue instanceof EngineEnum) {
                    return $engineValue->value;
                }

                return $engineValue;
            }

            $enumModel = EntityEnum::fromSlug($chatbot_front_model);
            if ($enumModel) {
                return $enumModel->engine()->value;
            }
        }

        return $default_ai_engine;
    }

    private function determineOpenRouter(?string $chatbot_front_model): ?string
    {
        if (! empty($chatbot_front_model) &&
            (int) setting('open_router_status') === 1 &&
            EntityEnum::fromSlug($chatbot_front_model)->engine() === EngineEnum::OPEN_ROUTER) {
            return $chatbot_front_model;
        }

        return null;
    }

    private function createChatMessage($user, array $chatParams): UserOpenaiChatMessage
    {
        $attributes = [
            'user_id'             => $user?->id,
            'user_openai_chat_id' => $chatParams['chat_id'],
            'input'               => $chatParams['prompt'],
            'response'            => null,
            'realtime'            => $chatParams['realtime'] ?? 0,
            'output'              => __("(If you encounter this message, please attempt to send your message again. If the error persists beyond multiple attempts, please don't hesitate to contact us for assistance!)"),
            'hash'                => Str::random(256),
            'credits'             => 0,
            'words'               => 0,
            'images'              => is_array($chatParams['images']) ? implode(',', $chatParams['images']) : $chatParams['images'],
            'pdfName'             => $chatParams['pdfname'],
            'pdfPath'             => $chatParams['pdfpath'],
            'model_slug'          => $chatParams['chatbot_front_model'] ?? null,
        ];

        if (! empty($chatParams['shared_message_uuid'])) {
            $attributes['shared_uuid'] = $chatParams['shared_message_uuid'];
        }

        return UserOpenaiChatMessage::create($attributes);
    }

    private function buildChatHistory(array &$chatParams, int $chat_id, bool $realtimePromptOnly = false, ?int $currentMessageId = null): array
    {
        $chat = $chatParams['chat'];
        $category = $chat->category;
        $systemRole = EntityEnum::fromSlug($this->determineChatBot($chatParams['chatbot_front_model']))->isBetaEntity() ? 'system' : 'user';

        $previousMessageCount = $chat->messages()
            ->whereNotNull('input')
            ->when($currentMessageId, fn ($q) => $q->where('id', '!=', $currentMessageId))
            ->count();

        $chatParams['is_first_message'] = $previousMessageCount === 0;

        $history = $this->initializeHistory($category, $systemRole);

        if (($chatParams['chat_type'] ?? null) === 'socialMediaAgent') {
            $history[] = [
                'role'    => $systemRole,
                'content' => 'You are the AI Social Media Agent. Help with strategy, analysis, scheduling, and general questions conversationally. Only call the `generate_social_post` function when the user clearly asks you to draft, write, or generate a new social media post. For all other requests, answer normally and do not use any tool.',
            ];

            $history = $this->appendSocialMediaAgentContext($history, $chatParams, $systemRole);
        }

        $history = $this->addFileOrInstructionsToHistory($history, $category, $chat_id, $chatParams['prompt'], $systemRole);
        $history = $this->addPreviousMessagesToHistory($history, $chat, $chatParams['assistant'], $chatParams);
        $history = $this->checkBrandVoice($chatParams['chat_brand_voice'], $chatParams['brand_voice_prod'], $history);

        return $this->addCurrentPromptToHistory($history, $chatParams, $systemRole, $realtimePromptOnly);
    }

    private function appendSocialMediaAgentContext(array $history, array $chatParams, string $systemRole): array
    {
        $agent = $this->resolveChatAgent($chatParams['agent_id'] ?? null);

        if (! $agent) {
            return $history;
        }

        $platforms = $agent->platforms();

        if ($profile = $this->formatSocialMediaAgentProfile($agent, $platforms)) {
            $history[] = [
                'role'    => $systemRole,
                'content' => $profile,
            ];
        }

        if ($metrics = $this->buildSocialMediaAgentMetricsSummary($agent, $platforms)) {
            $history[] = [
                'role'    => $systemRole,
                'content' => $metrics,
            ];
        }

        return $history;
    }

    private function resolveChatAgent(?int $agentId): ?SocialMediaAgent
    {
        $userId = Auth::id();

        if (! $userId) {
            return null;
        }

        $query = SocialMediaAgent::query()
            ->where('user_id', $userId)
            ->orderBy('id');

        if ($agentId) {
            $agent = (clone $query)->whereKey($agentId)->first();
            if ($agent) {
                return $agent;
            }
        }

        return $query->first();
    }

    private function formatSocialMediaAgentProfile(SocialMediaAgent $agent, Collection $platforms): string
    {
        $platformNames = $platforms
            ->pluck('platform')
            ->filter()
            ->map(fn ($name) => Str::headline((string) $name))
            ->values()
            ->all();

        $brandSummary = $agent->branding_description
            ?: $agent->site_description
            ?: null;

        $scheduleParts = [];
        if ($agent->daily_post_count) {
            $scheduleParts[] = $agent->daily_post_count . ' posts/day';
        }
        if (! empty($agent->schedule_days)) {
            $scheduleParts[] = 'on ' . $this->formatList($agent->schedule_days, 'set days', true);
        }
        if (! empty($agent->schedule_times)) {
            $scheduleParts[] = 'around ' . $this->formatList($agent->schedule_times, 'set times');
        }

        $lines = array_filter([
            'SOCIAL MEDIA AGENT PROFILE',
            'Agent: ' . $agent->name,
            $brandSummary ? ('Brand summary: ' . Str::limit(trim((string) $brandSummary), 400)) : null,
            'Platforms: ' . (! empty($platformNames) ? implode(', ', $platformNames) : 'No connected platforms yet'),
            'Target audiences: ' . $this->formatList($agent->target_audience ?: null),
            'Content pillars: ' . $this->formatList($agent->categories ?: null, 'Not specified', true),
            'Post formats: ' . $this->formatList($agent->post_types ?: null, 'Not specified', true),
            'CTA templates: ' . $this->formatList($agent->cta_templates ?: null, 'Not provided'),
            'Primary goals: ' . $this->formatList($agent->goals ?: null, 'Not specified'),
            'Tone & voice: ' . ($agent->tone ? Str::headline($agent->tone) : 'Not specified'),
            'Language: ' . ($agent->language ?: 'Not specified'),
            'Preferred length: ' . ($agent->approximate_words ? $agent->approximate_words . ' words' : 'Flexible'),
            'Hashtag allowance: ' . ($agent->hashtag_count ? $agent->hashtag_count . ' per post' : 'Flexible'),
            'Asset expectations: ' . ($agent->has_image ? 'Posts should include visuals' : 'Copy-only posts are acceptable'),
            'Posting cadence: ' . (! empty($scheduleParts) ? implode(' ', $scheduleParts) : 'No schedule defined'),
            $agent->average_impressions ? ('Avg impressions/post: ' . $this->formatNumber($agent->average_impressions)) : null,
            $agent->average_engagement ? ('Avg engagement actions/post: ' . $this->formatNumber($agent->average_engagement)) : null,
        ]);

        return implode("\n", $lines);
    }

    private function buildSocialMediaAgentMetricsSummary(SocialMediaAgent $agent, Collection $platforms): ?string
    {
        $endDate = Carbon::now()->endOfDay();
        $startDate = $endDate->copy()->subDays(29)->startOfDay();

        $records = SocialMediaPostDailyMetric::query()
            ->where('agent_id', $agent->id)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->selectRaw('platform, social_media_platform_id, COUNT(DISTINCT social_media_post_id) as post_count, SUM(view_count) as views, SUM(like_count) as likes, SUM(comment_count) as comments, SUM(share_count) as shares')
            ->groupBy('platform', 'social_media_platform_id')
            ->orderByDesc('views')
            ->get();

        $windowLabel = sprintf('%s – %s', $startDate->toDateString(), $endDate->toDateString());

        if ($records->isEmpty()) {
            return "30-Day Performance Snapshot ({$windowLabel})\nNo performance metrics were captured for this agent over the last 30 days. If a user requests analytics, be transparent that data is not yet available and focus on actionable next steps.";
        }

        $totals = [
            'posts'    => (int) $records->sum('post_count'),
            'views'    => (int) $records->sum('views'),
            'likes'    => (int) $records->sum('likes'),
            'comments' => (int) $records->sum('comments'),
            'shares'   => (int) $records->sum('shares'),
        ];

        $engagementActions = $totals['likes'] + $totals['comments'] + $totals['shares'];
        $overallRate = $totals['views'] > 0
            ? round(($engagementActions / $totals['views']) * 100, 2)
            : 0;

        $platformLookup = $platforms->keyBy('id');

        $platformLines = $records->map(function ($record) use ($platformLookup) {
            $platformName = $record->platform
                ?? optional($platformLookup->get($record->social_media_platform_id))->platform
                ?? ('Platform ' . ($record->social_media_platform_id ?? '?'));

            $engagementCount = (int) $record->likes + (int) $record->comments + (int) $record->shares;
            $rate = ($record->views ?? 0) > 0
                ? round(($engagementCount / $record->views) * 100, 2)
                : 0;

            return sprintf(
                '- %s: %d posts, %s views, %s engagements (%s likes / %s comments / %s shares), %s%% engagement rate',
                Str::headline($platformName),
                (int) $record->post_count,
                $this->formatNumber((float) $record->views),
                $this->formatNumber($engagementCount),
                $this->formatNumber((float) $record->likes),
                $this->formatNumber((float) $record->comments),
                $this->formatNumber((float) $record->shares),
                $this->formatNumber($rate, 2)
            );
        })->all();

        $summaryLines = [
            "30-Day Performance Snapshot ({$windowLabel})",
            sprintf(
                'Totals: %d posts, %s views, %s engagement actions (likes + comments + shares), %s%% overall engagement rate.',
                $totals['posts'],
                $this->formatNumber($totals['views']),
                $this->formatNumber($engagementActions),
                $this->formatNumber($overallRate, 2)
            ),
            'Platform breakdown:',
            ...$platformLines,
            'Base any performance reports on these stats. When estimating future outcomes, clearly describe the assumptions you are making.',
        ];

        return implode("\n", $summaryLines);
    }

    private function formatList($value, string $fallback = 'Not provided', bool $humanize = false): string
    {
        if (empty($value)) {
            return $fallback;
        }

        $items = is_array($value) ? $value : [$value];

        $formatted = array_filter(array_map(function ($item) use ($humanize) {
            if (is_array($item)) {
                $item = $item['label']
                    ?? $item['value']
                    ?? $item['name']
                    ?? implode(' ', array_filter($item));
            }

            $item = trim((string) $item);

            if ($item === '') {
                return null;
            }

            return $humanize ? Str::headline($item) : $item;
        }, $items));

        return empty($formatted) ? $fallback : implode(', ', $formatted);
    }

    private function formatNumber(float|int|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return $decimals > 0
                ? number_format(0, $decimals, '.', ',')
                : '0';
        }

        return number_format((float) $value, $decimals, '.', ',');
    }

    private function initializeHistory($category, string $systemRole): array
    {
        if ($category->chat_completions) {
            $chat_completions = json_decode($category->chat_completions, true, 512, JSON_THROW_ON_ERROR);
            $history = [];
            foreach ($chat_completions as $item) {
                $history[] = [
                    'role'    => $item['role'],
                    'content' => $item['content'] ?? '',
                ];
            }

            return $history;
        }

        return [['role' => $systemRole, 'content' => 'You are a helpful assistant.']];
    }

    private function addFileOrInstructionsToHistory(array $history, $category, int $chat_id, string $prompt, string $systemRole): array
    {
        $isFileSearch = setting('openai_file_search', 0) && $category->openai_vector_id !== null;

        if (! $isFileSearch && ($category->chatbot_id || PdfData::where('chat_id', $chat_id)->exists())) {
            try {
                $extra_prompt = (new VectorService)->getMostSimilarText($prompt, $chat_id, 2, $category->chatbot_id);
                if ($extra_prompt) {
                    if ($category->slug === 'ai_webchat') {
                        $history[] = [
                            'role'    => $systemRole,
                            'content' => "You are a Web Page Analyzer assistant. When referring to content from a specific website or link, please include a brief summary or context of the content. If users inquire about the content or purpose of the website/link, provide assistance professionally without explicitly mentioning the content. Website/link content: \n$extra_prompt",
                        ];
                    } else {
                        $history[] = [
                            'role'    => $systemRole,
                            'content' => "You are a File Analyzer assistant. When referring to content from a specific file, please include a brief summary or context of the content. If users inquire about the content or purpose of the file, provide assistance professionally without explicitly mentioning the content. File content: \n$extra_prompt",
                        ];
                    }
                }
            } catch (Throwable $th) {
                // Handle error silently
            }
        } else {
            $instructions = $this->getInstructions($category);

            if ($instructions) {
                $history[] = ['role' => $systemRole, 'content' => $instructions];
            }
        }

        return $history;
    }

    /**
     * Get instructions for current user/guest (AI Chat Pro Memory override when registered).
     */
    private function getInstructions($category): ?string
    {
        $categoryId = $category->id;

        if (MarketplaceHelper::isRegistered('ai-chat-pro-memory')) {
            if (Auth::check()) {
                $userInstructions = \App\Extensions\AIChatProMemory\System\Models\UserChatInstruction::getForUser(
                    Auth::id(),
                    $categoryId
                );

                if ($userInstructions) {
                    return $category->instructions ? $category->instructions . "\n\n" . $userInstructions : $userInstructions;
                }
            } else {
                $ipAddress = request()?->header('CF-Connecting-IP') ?? request()?->ip();
                $guestInstructions = \App\Extensions\AIChatProMemory\System\Models\UserChatInstruction::getForGuest(
                    $ipAddress,
                    $categoryId
                );

                if ($guestInstructions) {
                    return $category->instructions ? $category->instructions . "\n\n" . $guestInstructions : $guestInstructions;
                }
            }
        }

        return $category->instructions;
    }

    private function addPreviousMessagesToHistory(array $history, $chat, $assistant, array &$chatParams = []): array
    {
        $historyCharLimit = 100000;
        $batchSize = 20;
        $selectedMessages = collect();
        $usedChars = 0;
        $lastId = null;

        while ($usedChars < $historyCharLimit) {
            $query = $chat->messages()
                ->select(['id', 'input', 'output', 'images', 'response'])
                ->whereNotNull('input')
                // Ignore the just-created in-progress row to avoid duplicating current prompt in history.
                ->whereNotNull('response')
                ->orderBy('id', 'desc')
                ->limit($batchSize);

            if ($lastId !== null) {
                $query->where('id', '<', $lastId);
            }

            $messageBatch = $query->get();
            if ($messageBatch->isEmpty()) {
                break;
            }

            foreach ($messageBatch as $message) {
                $messageChars = mb_strlen((string) ($message->input ?? '')) + mb_strlen((string) ($message->output ?? ''));
                if ($messageChars <= 0) {
                    continue;
                }

                if ($usedChars + $messageChars > $historyCharLimit) {
                    break 2;
                }

                $selectedMessages->push($message);
                $usedChars += $messageChars;
            }

            $lastId = $messageBatch->last()?->id;
            if ($lastId === null) {
                break;
            }
        }

        $selectedMessages = $selectedMessages->reverse()->values();

        $contain_images = $this->checkIfHistoryContainsImages($selectedMessages);
      
        $count = count($selectedMessages);

        // Include even a single prior turn so context is not lost in short chats.
        if ($count > 0) {
            foreach ($selectedMessages as $message) {
                if ($contain_images) {
                    $history[] = [
                        'role'    => 'user',
                        'content' => array_merge(
                            [
                                [
                                    'type' => 'input_text',
                                    'text' => $message->input,
                                ],
                            ],
                            $this->processMessageImages($message->images, $assistant)
                        ),
                    ];
                } else {
                    $history[] = ['role' => 'user', 'content' => $message->input ?? ''];
                }

                if ($message->output !== null && $message->output !== '') {
                    $history[] = ['role' => 'assistant', 'content' => $message->output];
                }
            }
        }

        return $history;
    }

    private function addCurrentPromptToHistory(array $history, array &$chatParams, string $systemRole, bool $realtimePromptOnly = false): array
    {
        if (empty($chatParams['images']) && $chatParams['chat']->category->slug !== 'ai_vision') {
            if ($chatParams['realtime'] && ! $realtimePromptOnly) {
                $final_prompt = $this->getRealtimeEngine($chatParams, $history);
                $history[] = ['role' => 'user', 'content' => $final_prompt ?? ''];
            } else {
                $history[] = ['role' => 'user', 'content' => $chatParams['prompt'] ?? ''];
            }
        } else {
            $history = $this->addVisionPromptToHistory($history, $chatParams, $systemRole);
            $chatParams['contain_images'] = true;
        }

        return $history;
    }

    private function addVisionPromptToHistory(array $history, array &$chatParams, string $systemRole): array
    {
        if ($chatParams['chat_type'] === 'vision') {
            $history[] = [
                'role'    => $systemRole,
                'content' => 'You will now play a character and respond as that character (You will never break character). Your name is Vision AI. Must not introduce by yourself as well as greetings. Help also with asked questions based on previous responses and images if exists.',
            ];
        }

        $rawImages = $chatParams['images'];
        $images = is_array($rawImages)
            ? $rawImages
            : explode(',', (string) $rawImages);
        $history[] = [
            'role'    => 'user',
            'content' => array_merge(
                [
                    [
                        'type' => 'input_text',
                        'text' => $chatParams['prompt'],
                    ],
                ],
                $this->processImages($images, $chatParams['assistant'])
            ),
        ];

        return $history;
    }

    private function getRealtimeEngine(array $chatParams, array $history = []): ?string
    {
        if (setting('default_realtime', 'serper') == 'serper' &&
            ! is_null($this->settings_two->serper_api_key)) {
            $searchQuery = $this->buildContextualSearchQuery($chatParams['prompt'] ?? '', $history);

            return $this->getRealtimePrompt($chatParams['prompt'] ?? '', $searchQuery);
        }
     

        return null;
    }

    /**
     * Build a self-contained search query for Serper using the recent conversation context.
     *
     * Without this, follow-ups like "what about silver?" lose the topical anchor
     * ("gold rate in Pakistan") and Serper returns generic, irrelevant results.
     */
    private function buildContextualSearchQuery(string $prompt, array $history): string
    {
        $prompt = trim($prompt);

        $maxUserTurns = 2;
        $maxAssistantSnippetChars = 240;
        $maxQueryChars = 380;

        $userTurns = [];
        $lastAssistantSnippet = null;

        foreach (array_reverse($history) as $msg) {
            $role = $msg['role'] ?? null;
            $content = $msg['content'] ?? '';

            if (is_array($content)) {
                $content = collect($content)
                    ->map(static fn ($p) => is_array($p) ? ($p['text'] ?? $p['content'] ?? '') : (string) $p)
                    ->filter()
                    ->implode(' ');
            }

            $content = trim((string) $content);
            if ($content === '') {
                continue;
            }

            if ($role === 'user' && $content !== $prompt && count($userTurns) < $maxUserTurns) {
                $userTurns[] = $content;
            } elseif ($role === 'assistant' && $lastAssistantSnippet === null) {
                $lastAssistantSnippet = Str::limit(strip_tags(str_replace('<br/>', ' ', $content)), $maxAssistantSnippetChars, '');
            }

            if (count($userTurns) >= $maxUserTurns && $lastAssistantSnippet !== null) {
                break;
            }
        }

        if (empty($userTurns) && $lastAssistantSnippet === null) {
            return $prompt;
        }

        $contextParts = array_reverse($userTurns);
        if ($lastAssistantSnippet) {
            $contextParts[] = $lastAssistantSnippet;
        }

        $context = trim(implode(' | ', array_filter($contextParts)));
        $query = $context !== '' ? $context . ' | ' . $prompt : $prompt;

        if (mb_strlen($query) > $maxQueryChars) {
            $query = Str::limit($prompt . ' ' . $context, $maxQueryChars, '');
        }

        return $query;
    }

    /**
     * Stream Perplexity API response in real time (no other LLM).
     * Used when Perplexity is selected as the chat model, or when web search uses Perplexity.
     *
     * @throws GuzzleException
     */
    private function streamPerplexityRealtime(array $chatParams, UserOpenaiChatMessage $message, array $history, bool $withWebSearch = true): StreamedResponse
    {
        $driver = EntityFacade::driver(EntityEnum::PERPLEXITY);
        $token = setting('perplexity_key') ?? ($this->settings_two->perplexity_api_key ?? null);
        if (empty($token)) {
            Log::error('Perplexity API key missing');
            return $this->streamErrorResponse($message->id, __('Perplexity API is not configured.'));
        }

        $this->streamService->prepareStreamEnvironment();

        $model = 'sonar-pro';
        $historyMessages = $this->buildPerplexityMessagesForRealtimeStream($history, $withWebSearch);
        $historyMessages = $this->sanitizePerplexityMessages($historyMessages, $chatParams['prompt'] ?? '');

        $client = new Client();
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
            'Accept'       => 'text/event-stream',
        ];
        $body = [
            'model'      => $model,
            'messages'   => $historyMessages,
            'stream'     => true,
            'max_tokens' => 4096,
        ];
        if ($withWebSearch) {
            $body['web_search_options'] = [
                'search_context_size'   => 'high',
                'search_recency_filter' => 'day',
            ];
        }

        return response()->stream(function () use ($client, $headers, $body, $message, $driver) {
            $chat_id = $message->user_openai_chat_id;
            $chat = UserOpenaiChat::whereId($chat_id)->first();

            echo "event: message\n";
            echo 'data: ' . $message->id . "\n\n";
            $this->streamService->safeFlush();

            if (! $driver->hasCreditBalance()) {
                echo "event: data\n";
                echo 'data: ' . __('You have no realtime search credits left. Please buy more credits to continue.');
                echo "\n\n";
                $this->streamService->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->streamService->safeFlush();
                return;
            }

            $responsedText = '';
            $output = '';
            $total_used_tokens = 0;
            $buffer = '';

            try {

                $response = $client->post('https://api.perplexity.ai/chat/completions', [
                    'headers' => $headers,
                    'json'    => $body,
                    'stream'  => true,
                    'timeout' => 60,
                ]);
            } catch (Throwable $e) {
                $responseBody = '';
                if (method_exists($e, 'getResponse') && $e->getResponse() !== null) {
                    $responseBody = (string) $e->getResponse()->getBody();
                }
                Log::error('Perplexity stream request failed', [
                    'message' => $e->getMessage(),
                    'response_body' => $responseBody,
                ]);
                echo "event: data\n";
                echo 'data: ' . __('Failed to connect to realtime search. Please try again.');
                echo "\n\n";
                $this->streamService->safeFlush();
                echo "event: stop\n";
                echo 'data: [DONE]';
                echo "\n\n";
                $this->streamService->safeFlush();
                return;
            }

            $stream = $response->getBody();
            while (! $stream->eof()) {
                if (connection_aborted()) {
                    break;
                }
                $chunk = $stream->read(1024);
                if ($chunk === '') {
                    continue;
                }
                $buffer .= $chunk;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $pos);
                    $buffer = substr($buffer, $pos + 1);
                    $line = trim($line);
                    if (str_starts_with($line, 'data:')) {
                        $data = trim(substr($line, 5));
                        if ($data === '[DONE]') {
                            break 2;
                        }
                        try {
                            $json = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
                        } catch (Throwable) {
                            continue;
                        }
                        $content = $json['choices'][0]['delta']['content'] ?? null;
                        if (! empty($content) && is_string($content)) {
                            $content = $this->stripPerplexityCitations($content);
                            $responsedText .= $content;
                            $total_used_tokens += str_word_count($content);
                            $display = str_replace(["\r\n", "\r", "\n"], '<br/>', $content);
                            $output .= $display;
                            echo "event: data\n";
                            echo 'data: ' . $display;
                            echo "\n\n";
                            $this->streamService->safeFlush();
                        }
                    }
                }
            }

            $this->streamService->saveStreamResponse(
                $message,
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
     * Remove Perplexity citation markers like [1], [2], [12] from text.
     */
    private function stripPerplexityCitations(string $text): string
    {
        return preg_replace('/\[\d+\]/', '', $text);
    }

    private function streamErrorResponse(int $messageId, string $error): StreamedResponse
    {
        $this->streamService->prepareStreamEnvironment();
        return response()->stream(function () use ($messageId, $error) {
            echo "event: message\n";
            echo 'data: ' . $messageId . "\n\n";
            $this->streamService->safeFlush();
            echo "event: data\n";
            echo 'data: ' . $error;
            echo "\n\n";
            $this->streamService->safeFlush();
            echo "event: stop\n";
            echo 'data: [DONE]';
            echo "\n\n";
            $this->streamService->safeFlush();
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    private function processMessageImages($images, $assistant): array
    {
        return collect($images)->map(static function ($item) use ($assistant) {
            $images = explode(',', $item);
            $imageResults = [];
            if (! empty($images)) {
                foreach ($images as $image) {
                    if (Str::startsWith($image, 'http')) {
                        $imageData = file_get_contents($image);
                    } else {
                        $imageData = file_get_contents(ltrim($image, '/'));
                    }
                    $base64Image = base64_encode($imageData);

                    if ($assistant !== null) {
                        $imageResults[] = [
                            'type'      => 'input_image',
                            'image_url' => $image,
                        ];
                    } else {
                        $imageResults[] = [
                            'type'      => 'input_image',
                            'image_url' => 'data:image/png;base64,' . $base64Image,
                        ];
                    }
                }
            }

            return $imageResults;
        })->reject(fn ($value) => empty($value))->flatten(1)->toArray();
    }

    private function processImages(array $images, $assistant): array
    {
        return collect($images)->map(static function ($item) use ($assistant) {
            if (! empty($item)) {
                if (Str::startsWith($item, 'http')) {
                    $imageData = file_get_contents($item);
                } else {
                    $imageData = file_get_contents(substr($item, 1, strlen($item) - 1));
                }
                $base64Image = base64_encode($imageData);

                if ($assistant !== null) {
                    return [
                        'type'      => 'input_image',
                        'image_url' => $item,
                    ];
                }

                return [
                    'type'      => 'input_image',
                    'image_url' => 'data:image/png;base64,' . $base64Image,
                ];
            }

            return null;
        })->reject(null)->toArray();
    }

    private function checkBrandVoice($chat_brand_voice, $brand_voice_prod, $history)
    {
        if (! empty($chat_brand_voice) && ! empty($brand_voice_prod)) {
            // check if there is a company input included in the request
            $company = Company::find($chat_brand_voice);
            $product = Product::find($brand_voice_prod);
            if ($company && $product) {
                $type = $product->type === 0 ? 'Service' : 'Product';
                $prompt = "Focus on my company and {$type}'s information: \n";
                // Company information
                if ($company->name) {
                    $prompt .= "The company's name is {$company->name}. ";
                }
                // explode industry
                $industry = explode(',', $company->industry);
                $count = count($industry);
                if ($count > 0) {
                    $prompt .= 'The company is in the ';
                    foreach ($industry as $index => $ind) {
                        $prompt .= $ind;
                        if ($index < $count - 1) {
                            $prompt .= ' and ';
                        }
                    }
                }
                if ($company->website) {
                    $prompt .= ". The company's website is {$company->website}. ";
                }
                if ($company->target_audience) {
                    $prompt .= "The company's target audience is: {$company->target_audience}. ";
                }
                if ($company->specific_instructions) {
                    $prompt .= "The company's specific instructions are: {$company->specific_instructions}. ";
                }
                if ($company->tagline) {
                    $prompt .= "The company's tagline is {$company->tagline}. ";
                }
                if ($company->description) {
                    $prompt .= "The company's description is {$company->description}. ";
                }
                if ($product) {
                    if ($product->key_features) {
                        $prompt .= "The {$product->type}'s key features are {$product->key_features}. ";
                    }

                    if ($product->name) {
                        $prompt .= "The {$product->type}'s name is {$product->name}. \n";
                    }
                }
                $prompt .= "\n";
                $history[] = ['role' => 'user', 'content' => $prompt];

                return $history;
            }
        }

        return $history;
    }

    // ai writer template and etc.
    public function buildOtherStreamedOutput(Request $request): StreamedResponse
    {
        $default_ai_engine = setting('default_ai_engine', EngineEnum::OPEN_AI->value);

        if ($default_ai_engine === EngineEnum::OPEN_AI->value) {
            $chatBot = ! $this->settings?->openai_default_model ? EntityEnum::GPT_3_5_TURBO->value : $this->settings?->openai_default_model;
        } elseif ($default_ai_engine === EngineEnum::GEMINI->value) {
            $chatBot = setting('gemini_default_model', EntityEnum::GEMINI_1_5_FLASH->value);
        } elseif ($default_ai_engine === EngineEnum::ANTHROPIC->value) {
            $chatBot = setting('anthropic_default_model', EntityEnum::CLAUDE_3_OPUS->value);
        } elseif ($default_ai_engine === EngineEnum::DEEP_SEEK->value) {
            $chatBot = setting('deepseek_default_model', EntityEnum::DEEPSEEK_CHAT->value);
        } elseif ($default_ai_engine === EngineEnum::X_AI->value) {
            $chatBot = setting('xai_default_model', EntityEnum::GROK_4_3->value);
        } else {
            $chatBot = ! $this->settings?->openai_default_model ? EntityEnum::GPT_3_5_TURBO->value : $this->settings?->openai_default_model;
        }

        if ($chat_bot_model = PlanHelper::userPlanAiModel()) {

            $default_ai_engine_new = Entity::query()
                ->where('key', $chatBot)
                ->first()
                ?->getAttribute('default_ai_engine');

            if ($default_ai_engine_new) {
                $chatBot = $chat_bot_model;
                $default_ai_engine = $default_ai_engine_new;
            }
        }

        $chatbot_front_model = $request->get('chatbot_front_model', null);

        if (! empty($chatbot_front_model)) {
            $oldChatbot = $chatBot;

            $engine = Entity::query()
                ->where('key', $chatbot_front_model)
                ->first();

            if ($engine) {
                $default_ai_engine = $engine->engine;
                $chatBot = $chatbot_front_model;
                if ($default_ai_engine instanceof EngineEnum) {
                    $default_ai_engine = $default_ai_engine->value;
                } else {
                    $chatBot = $oldChatbot;
                }
            } elseif ($enumModel = EntityEnum::fromSlug($chatbot_front_model)) {
                $chatBot = $chatbot_front_model;
                $default_ai_engine = $enumModel->engine()->value;
            }
        }

        return $this->streamService->OtherStream($request, $chatBot, $default_ai_engine);
    }

    // reduce tokens when the stream is interrupted
    public function reduceTokensWhenIntterruptStream(Request $request, $type): void
    {
        $this->streamService->reduceTokensWhenIntterruptStream($request, $type);
    }

    /**
     * @throws GuzzleException
     * @throws JsonException
     */
    private function getRealtimePrompt($realtimePrompt, ?string $searchQuery = null): ?string
    {
        $driver = EntityFacade::driver(EntityEnum::SERPER);

        if (! $driver->hasCreditBalance()) {
            $this->realtimeCreditsFailed = true;

            return $realtimePrompt;
        }

        $effectiveQuery = $searchQuery !== null && trim($searchQuery) !== ''
            ? $searchQuery
            : $realtimePrompt;

        $client = new Client;
        $headers = [
            'X-API-KEY'    => $this->settings_two->serper_api_key,
            'Content-Type' => 'application/json',
        ];
        $body = [
            'q' => $effectiveQuery,
        ];
        $response = $client->post('https://google.serper.dev/search', [
            'headers' => $headers,
            'json'    => $body,
        ]);
        $toGPT = $response->getBody()->getContents();

        try {
            $toGPT = json_decode($toGPT, false, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $th) {
        }

        $driver->input($effectiveQuery)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        return 'Prompt: ' . $realtimePrompt .
            '\n\nWeb search json results: '
            . json_encode($toGPT, JSON_THROW_ON_ERROR) .
            '\n\nInstructions: Based on the Prompt generate a proper response with help of Web search results(if the Web search results in the same context). Use the prior conversation as context when answering follow-up questions (e.g. pronouns like "it"/"that" or comparisons like "what about X" refer to the previous turns). Only if the prompt require links: (make curated list of links and descriptions using only the <a target="_blank">, write links with using <a target="_blank"> with mrgin Top of <a> tag is 5px and start order as number and write link first and then write description). Must not write links if its not necessary. Must not mention anything about the prompt text.';
    }

    /**
     * Build messages for realtime Perplexity stream: limited history + a combined system prompt that
     * preserves legitimate chat context (file analyzer instructions, category instructions, brand
     * voice, custom user instructions) and appends the web-search directive.
     *
     * The previous version stripped ALL system messages, which dropped PDF/web-page context, brand
     * voice, and AIChatProMemory instructions on every realtime turn — surfacing as "context missing"
     * to the user.
     */
    private function buildPerplexityMessagesForRealtimeStream(array $history, bool $withWebSearch = true): array
    {
        // Budget by characters, not message count, so we keep walking back when recent
        // turns are short and stop early when they're long.
        $charBudget = (int) self::PERPLEXITY_HISTORY_CHAR_BUDGET;
        // Floor of 2KB keeps a misconfiguration from disabling history entirely.
        $charBudget = max(2000, $charBudget);
        $messages = $this->buildPerplexityMessagesFromHistory($history, $charBudget);

        $systemMessages = collect($history)
            ->filter(fn ($m) => ($m['role'] ?? null) === 'system')
            ->map(function ($m) {
                $c = $m['content'] ?? '';
                if (is_array($c)) {
                    $c = collect($c)
                        ->map(static fn ($p) => is_array($p) ? ($p['text'] ?? $p['content'] ?? '') : (string) $p)
                        ->filter()
                        ->implode("\n");
                }

                return trim((string) $c);
            })
            ->filter()
            // Drop the generic placeholder so it doesn't dilute real instructions.
            ->reject(fn ($c) => $c === 'You are a helpful assistant.')
            ->unique()
            ->values()
            ->all();

        $contextDirective = 'Use the prior conversation as context when interpreting follow-ups (pronouns like "it"/"that" '
            . 'or comparisons like "what about X" refer to earlier turns).';
        $realtimeDirective = $withWebSearch
            ? 'Answer the user\'s latest question using web search. Be accurate and concise. ' . $contextDirective
            : 'Answer the user\'s latest question helpfully and accurately. ' . $contextDirective;

        $combinedSystem = empty($systemMessages)
            ? $realtimeDirective
            : implode("\n\n", $systemMessages) . "\n\n" . $realtimeDirective;

        $withoutSystem = array_values(array_filter($messages, fn ($m) => ($m['role'] ?? '') !== 'system'));
        array_unshift($withoutSystem, ['role' => 'system', 'content' => $combinedSystem]);

        return $withoutSystem;
    }

    /**
     * Ensure messages are valid for Perplexity: string content, and strict user/assistant alternation
     * after (optional) system message(s). Perplexity requires: system(s) then user, assistant, user, ...
     */
    private function sanitizePerplexityMessages(array $messages, string $currentPrompt): array
    {
        $out = [];
        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if (! in_array($role, ['system', 'user', 'assistant'], true)) {
                continue;
            }
            $content = $msg['content'] ?? '';
            if (is_array($content)) {
                $content = collect($content)->map(fn ($p) => is_array($p) ? ($p['text'] ?? '') : (string) $p)->filter()->implode("\n");
            }
            $content = trim((string) $content);
            if ($content === '' && $role !== 'system') {
                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
        }
        $hasUser = collect($out)->contains('role', 'user');
        if (! $hasUser) {
            $out[] = ['role' => 'user', 'content' => $currentPrompt !== '' ? $currentPrompt : 'Hello'];
        }
        return $this->enforcePerplexityAlternation($out);
    }

    /**
     * Enforce Perplexity rule: after (optional) system message(s), user and assistant must alternate.
     */
    private function enforcePerplexityAlternation(array $messages): array
    {
        if (empty($messages)) {
            return $messages;
        }
        $system = [];
        $rest = [];
        foreach ($messages as $msg) {
            if (($msg['role'] ?? '') === 'system') {
                $system[] = $msg;
            } else {
                $rest[] = $msg;
            }
        }
        while (! empty($rest) && ($rest[0]['role'] ?? '') === 'assistant') {
            array_shift($rest);
        }
        $alternated = [];
        $lastRole = null;
        foreach ($rest as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === $lastRole) {
                $idx = array_key_last($alternated);
                $alternated[$idx]['content'] = ($alternated[$idx]['content'] ?? '') . "\n\n" . ($msg['content'] ?? '');
                continue;
            }
            $alternated[] = $msg;
            $lastRole = $role;
        }
        if (empty($alternated) || ! collect($alternated)->contains('role', 'user')) {
            $alternated[] = ['role' => 'user', 'content' => 'Hello'];
        }
        return array_merge($system, array_values($alternated));
    }

    /**
     * Build user/assistant message list for Perplexity, budgeted by CHARACTERS.
     *
     * Walks history newest-first and keeps adding turns until the char budget is reached.
     * This avoids the prior "tail of N short messages eats the whole window" failure mode:
     * if the last 30 turns are all "ok"/"thanks" (~120 chars total) we still keep walking
     * backwards into substantive earlier turns until we've used the budget. Symmetrically,
     * when recent turns are long, we stop early and don't blow the context window.
     *
     * Returns ONLY user/assistant turns — system messages are merged separately by the
     * caller (see buildPerplexityMessagesForRealtimeStream) so we don't duplicate them.
     * Alternation is enforced later in enforcePerplexityAlternation; this function just
     * focuses on selecting which turns survive the budget.
     *
     * @param  array     $history   Full chat history (system + user + assistant turns).
     * @param  int|null  $maxChars  Total char budget for user+assistant content. Defaults
     *                              to PERPLEXITY_HISTORY_CHAR_BUDGET.
     */
    private function buildPerplexityMessagesFromHistory(array $history, ?int $maxChars = null): array
    {
        $charBudget = max(0, $maxChars ?? self::PERPLEXITY_HISTORY_CHAR_BUDGET);
        if ($charBudget === 0) {
            return [];
        }

        $userAssistant = [];
        foreach ($history as $msg) {
            $role = $msg['role'] ?? null;
            if (! in_array($role, ['user', 'assistant'], true)) {
                continue;
            }

            $content = $msg['content'] ?? '';
            if (is_array($content)) {
                $content = collect($content)
                    ->map(static function ($part) {
                        if (is_array($part)) {
                            return $part['text'] ?? $part['content'] ?? '';
                        }

                        return is_string($part) ? $part : '';
                    })
                    ->filter()
                    ->implode("\n");
            }

            $content = trim((string) $content);
            if ($content === '') {
                continue;
            }

            // Per-message hard cap so one giant turn cannot consume the whole budget alone.
            if (mb_strlen($content) > self::PERPLEXITY_MAX_MESSAGE_CHARS) {
                $content = mb_substr($content, 0, self::PERPLEXITY_MAX_MESSAGE_CHARS) . '…';
            }

            $userAssistant[] = ['role' => $role, 'content' => $content];
        }

        if (empty($userAssistant)) {
            return [];
        }

        // Newest-first walk; stop when adding the next turn would exceed the budget.
        // We always keep at least the most recent turn even if it's larger than the budget
        // (it was already truncated to PERPLEXITY_MAX_MESSAGE_CHARS above).
        $kept = [];
        $usedChars = 0;
        foreach (array_reverse($userAssistant) as $msg) {
            $msgChars = mb_strlen($msg['content']);
            if (! empty($kept) && ($usedChars + $msgChars) > $charBudget) {
                break;
            }
            $kept[] = $msg;
            $usedChars += $msgChars;
        }

        return array_reverse($kept);
    }

    private function checkIfHistoryContainsImages($lastThreeMessages): bool
    {
        if (! is_iterable($lastThreeMessages)) {
            return false;
        }

        return collect($lastThreeMessages)->contains(static function ($message) {
            return ! empty($message->images);
        });
    }

    /**
     * @throws RandomException
     */
    public function index($workbook_slug = null)
    {
        abort_if(Helper::setting('feature_ai_advanced_editor') === 0, 404);
        $apiUrl = base64_encode('https://api.openai.com/v1/chat/completions');
        $settings_two = SettingTwo::getCache();
        if ($settings_two->openai_default_stream_server === 'backend') {
            $apikeyPart1 = base64_encode(random_int(1, 100));
            $apikeyPart2 = base64_encode(random_int(1, 100));
            $apikeyPart3 = base64_encode(random_int(1, 100));
        } else {
            $apiKey = ApiHelper::setOpenAiKey();
            $len = strlen($apiKey);
            $len = max($len, 6);
            $parts[] = substr($apiKey, 0, $l[] = random_int(1, $len - 5));
            $parts[] = substr($apiKey, $l[0], $l[] = random_int(1, $len - $l[0] - 3));
            $parts[] = substr($apiKey, array_sum($l));
            $apikeyPart1 = base64_encode($parts[0]);
            $apikeyPart2 = base64_encode($parts[1]);
            $apikeyPart3 = base64_encode($parts[2]);
        }
        if ($workbook_slug) {
            $workbook = UserOpenai::where('slug', $workbook_slug)->where('user_id', auth()->user()->id)->first();
        } else {
            $workbook = null;
        }

        return view('panel.user.generator.index', [
            'list' => OpenAIGenerator::query()
                ->where('active', true)
                ->get(),
            'filters' => OpenaiGeneratorFilter::query()
                ->where(function ($query) {
                    $query->where('user_id', auth()->id())
                        ->orWhereNull('user_id');
                })
                ->get(),
            'apikeyPart1' => $apikeyPart1,
            'apikeyPart2' => $apikeyPart2,
            'apikeyPart3' => $apikeyPart3,
            'apiUrl'      => $apiUrl,
            'workbook'    => $workbook,
            'models'      => Entity::planModels(),
        ]);
    }

    public function generator(Request $request, $slug): void {}

    public function generatorOptions(Request $request, $slug): string
    {
        $openai = OpenAIGenerator::query()
            ->where('slug', $slug)
            ->firstOrFail();
        $apiUrl = base64_encode('https://api.openai.com/v1/chat/completions');
        $settings_two = SettingTwo::getCache();
        if ($settings_two->openai_default_stream_server === 'backend') {
            $apikeyPart1 = base64_encode(rand(1, 100));
            $apikeyPart2 = base64_encode(rand(1, 100));
            $apikeyPart3 = base64_encode(rand(1, 100));
        } else {
            $apiKey = ApiHelper::setOpenAiKey();
            $len = strlen($apiKey);
            $len = max($len, 6);
            $parts[] = substr($apiKey, 0, $l[] = rand(1, $len - 5));
            $parts[] = substr($apiKey, $l[0], $l[] = rand(1, $len - $l[0] - 3));
            $parts[] = substr($apiKey, array_sum($l));
            $apikeyPart1 = base64_encode($parts[0]);
            $apikeyPart2 = base64_encode($parts[1]);
            $apikeyPart3 = base64_encode($parts[2]);
        }

        $apiSearch = base64_encode('https://google.serper.dev/search');
        $auth = $request->user();

        $models = Entity::planModels();

        return view(
            'panel.user.generator.components.generator-options',
            compact(
                'slug',
                'openai',
                'apiSearch',
                'apikeyPart1',
                'apikeyPart2',
                'apikeyPart3',
                'apiUrl',
                'auth',
                'models'
            )
        )->render();
    }

    protected function openai(Request $request): Builder
    {
        $team = $request->user()->getAttribute('team');

        $myCreatedTeam = $request->user()->getAttribute('myCreatedTeam');

        return UserOpenai::query()
            ->where(function (Builder $query) use ($team, $myCreatedTeam) {
                $query->where('user_id', auth()->id())
                    ->when($team || $myCreatedTeam, function ($query) use ($team, $myCreatedTeam) {
                        if ($team && $team?->is_shared) {
                            $query->orWhere('team_id', $team->id);
                        }
                        if ($myCreatedTeam) {
                            $query->orWhere('team_id', $myCreatedTeam->id);
                        }
                    });
            });
    }
}
