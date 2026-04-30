<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProDeepResearch\System\Http\Controllers;

use App\Enums\Plan\FrequencyEnum;
use App\Extensions\AIChatProDeepResearch\System\Models\DeepResearchSession;
use App\Extensions\AIChatProDeepResearch\System\Services\DeepResearchService;
use App\Http\Controllers\Controller;
use App\Models\UserOpenaiChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Throwable;

class DeepResearchController extends Controller
{
    private const MAX_RESEARCH_SECONDS = 900; // 15 minutes hard-stop
    private const NO_PROVIDER_ID_GRACE_SECONDS = 20;
    private const MAX_POLL_ERRORS = 3;

    public function __construct(
        private DeepResearchService $service
    ) {}

    public function start(Request $request): JsonResponse
    {
        $request->validate([
            'prompt'  => 'required|string|max:5000',
            'chat_id' => 'required|integer',
        ]);

        $user = auth()->user();

        // Plan access check
        $plan = $user->relationPlan;
        if (! $user->isAdmin() && (! $plan || ! $plan->checkOpenAiItem('deep_research'))) {
            return response()->json([
                'error'  => __('Your current plan does not include Deep Research. Please upgrade your plan.'),
                'status' => 'plan_restricted',
            ], 403);
        }

        // Request limit check (based on plan period)
        if (! $user->isAdmin() && $plan) {
            $requestLimit = (int) ($plan->deep_research_request_limit ?? 5);

            if ($requestLimit === 0) {
                return response()->json([
                    'error'  => __('Deep Research is disabled on your current plan.'),
                    'status' => 'plan_restricted',
                ], 403);
            }

            if ($requestLimit > 0) {
                $periodStart = $this->getPlanPeriodStart($plan->frequency);
                $periodCount = DeepResearchSession::where('user_id', $user->id)
                    ->where('created_at', '>=', $periodStart)
                    ->count();

                if ($periodCount >= $requestLimit) {
                    return response()->json([
                        'error'  => __('You have reached your deep research request limit of :limit for this period.', ['limit' => $requestLimit]),
                        'status' => 'request_limit',
                    ], 429);
                }
            }
        }

        // Determine engine and model
        $engine = $this->service->getDefaultEngine();
        $model = $this->service->getDefaultModel($engine);

        // Create user message record (input only — no output, so it renders as a user bubble only)
        $userMessage = UserOpenaiChatMessage::create([
            'user_id'             => $user->id,
            'user_openai_chat_id' => $request->chat_id,
            'input'               => $request->prompt,
            'response'            => null,
            'output'              => null,
            'hash'                => Str::random(256),
            'credits'             => 0,
            'words'               => 0,
        ]);

        // Create AI placeholder message
        $aiMessage = UserOpenaiChatMessage::create([
            'user_id'             => $user->id,
            'user_openai_chat_id' => $request->chat_id,
            'input'               => null,
            'response'            => null,
            'output'              => __('Researching...'),
            'hash'                => Str::random(256),
            'credits'             => 0,
            'words'               => 0,
            'is_chatbot'          => 1,
        ]);

        // Create session
        $session = DeepResearchSession::create([
            'user_id'     => $user->id,
            'message_id'  => $aiMessage->id,
            'chat_id'     => $request->chat_id,
            'query'       => $request->prompt,
            'status'      => 'researching',
            'engine_used' => $engine,
            'model_used'  => $model,
        ]);

        try {
            $providerDriver = $this->service->getDriver($engine);
            $selectedApiKey = null;

            if ($engine === 'openai') {
                $selectedApiKey = \App\Helpers\Classes\ApiHelper::setOpenAiKey();
                $responseId = $providerDriver->startResearch($request->prompt, $model, $selectedApiKey);
            } else {
                $responseId = $providerDriver->startResearch($request->prompt);
            }

            $session->update(['provider_response_id' => $responseId]);

            if ($engine === 'openai' && $selectedApiKey) {
                Session::put($this->apiKeySessionKey($session->id), $selectedApiKey);
            }
        } catch (Throwable $e) {
            logger()?->warning('Deep research failed to start', [
                'session_id' => $session->id,
                'error'      => $e->getMessage(),
            ]);

            $userMessage = __('Deep research failed to start. Please try again.');

            $session->update(['status' => 'failed']);

            $aiMessage->update([
                'output'   => $userMessage,
                'response' => $userMessage,
            ]);

            return response()->json([
                'error'  => $userMessage,
                'status' => 'failed',
            ], 500);
        }

        return response()->json([
            'session_id'  => $session->id,
            'message_id'  => $aiMessage->id,
            'status'      => 'researching',
            'auto_canvas' => $this->service->isAutoCanvasEnabled(),
        ]);
    }

    public function poll(int $sessionId): JsonResponse
    {
        $session = DeepResearchSession::where('id', $sessionId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // If already completed or failed, return cached result
        if (in_array($session->status, ['completed', 'failed', 'cancelled'])) {
            return response()->json([
                'status'         => $session->status,
                'report'         => $session->report_output,
                'sources'        => $session->sources,
                'sources_count'  => $session->sources_count,
                'searches_count' => $session->searches_count,
                'duration'       => $session->duration_seconds,
                'thinking_steps' => $session->thinking_steps,
            ]);
        }

        if (! $session->provider_response_id) {
            // If provider ID is still missing after a short grace period, fail explicitly.
            if (now()->diffInSeconds($session->created_at) > self::NO_PROVIDER_ID_GRACE_SECONDS) {
                logger()?->warning('Deep research missing provider response id', [
                    'session_id' => $session->id,
                ]);

                $session->update(['status' => 'failed']);
                $session->message?->update([
                    'output'   => __('Deep research could not be started. Please try again.'),
                    'response' => __('Deep research could not be started. Please try again.'),
                ]);

                return response()->json([
                    'status' => 'failed',
                    'error'  => __('Deep research could not be started. Please try again.'),
                ]);
            }

            return response()->json([
                'status'         => 'researching',
                'thinking_steps' => [],
            ]);
        }

        // Prevent infinite polling for sessions that never resolve upstream.
        if (now()->diffInSeconds($session->created_at) > self::MAX_RESEARCH_SECONDS) {
            logger()?->warning('Deep research timed out while polling', [
                'session_id' => $session->id,
                'provider_response_id' => $session->provider_response_id,
                'engine_used' => $session->engine_used,
                'model_used' => $session->model_used,
            ]);

            $session->update(['status' => 'failed']);
            $session->message?->update([
                'output'   => __('Deep research timed out. Please try again with a shorter query.'),
                'response' => __('Deep research timed out. Please try again with a shorter query.'),
            ]);

            return response()->json([
                'status' => 'failed',
                'error'  => __('Deep research timed out. Please try again with a shorter query.'),
            ]);
        }

        try {
            $providerDriver = $this->service->getDriver($session->engine_used);
            if ($session->engine_used === 'openai') {
                $apiKey = Session::get($this->apiKeySessionKey($session->id));
                $result = $providerDriver->checkStatus($session->provider_response_id, $apiKey);
            } else {
                $result = $providerDriver->checkStatus($session->provider_response_id);
            }

            $providerStatus = strtolower((string) ($result['status'] ?? 'in_progress'));
            $providerError = $result['error'] ?? null;
            if (is_array($providerError)) {
                $providerError = json_encode($providerError);
            }
            logger()?->info('Deep research provider poll status', [
                'session_id' => $session->id,
                'provider_status' => $providerStatus,
                'provider_response_id' => $session->provider_response_id,
                'model_used' => $session->model_used,
                'status_details' => $result['status_details'] ?? null,
                'incomplete_details' => $result['incomplete_details'] ?? null,
                'last_error' => $result['last_error'] ?? null,
            ]);
            Session::forget($this->pollErrorSessionKey($session->id));

            // Save thinking steps from the driver response
            $thinkingSteps = $result['thinking_steps'] ?? [];

            if (! empty($thinkingSteps)) {
                $session->update(['thinking_steps' => $thinkingSteps]);
            }

            if (in_array($providerStatus, ['completed', 'succeeded', 'done'], true)) {
                return $this->handleCompletion($session, $result, $providerDriver);
            }

            if (in_array($providerStatus, ['cancelled', 'canceled'], true)) {
                $session->update(['status' => 'cancelled']);
                Session::forget($this->apiKeySessionKey($session->id));

                $session->message?->update([
                    'output'   => __('Deep research was cancelled.'),
                    'response' => __('Deep research was cancelled.'),
                ]);

                return response()->json([
                    'status' => 'cancelled',
                ]);
            }

            if (in_array($providerStatus, ['failed', 'incomplete', 'expired', 'error'], true)) {
                $userMessage = __('Deep research failed. Please try again.');

                if ($providerError) {
                    // Log the full error for admins
                    logger()?->warning('Deep research failed', [
                        'session_id' => $session->id,
                        'error'      => $providerError,
                        'model_used' => $session->model_used,
                        'status_details' => $result['status_details'] ?? null,
                        'incomplete_details' => $result['incomplete_details'] ?? null,
                        'last_error' => $result['last_error'] ?? null,
                    ]);

                }

                $session->update(['status' => 'failed']);
                Session::forget($this->apiKeySessionKey($session->id));

                $session->message?->update([
                    'output'   => $userMessage,
                    'response' => $userMessage,
                ]);

                return response()->json([
                    'status' => 'failed',
                    'error'  => $userMessage,
                ]);
            }

            // Unknown status that includes provider error should be treated as terminal failure
            if (! in_array($providerStatus, ['in_progress', 'queued', 'researching'], true) && $providerError) {
                $session->update(['status' => 'failed']);
                Session::forget($this->apiKeySessionKey($session->id));

                $session->message?->update([
                    'output'   => __('Deep research failed. Please try again.'),
                    'response' => __('Deep research failed. Please try again.'),
                ]);

                return response()->json([
                    'status' => 'failed',
                    'error'  => __('Deep research failed. Please try again.'),
                ]);
            }

            // Still in progress
            return response()->json([
                'status'         => 'researching',
                'thinking_steps' => $thinkingSteps ?: ($session->thinking_steps ?? []),
            ]);
        } catch (Throwable $e) {
            logger()?->warning('Deep research poll failed', [
                'session_id' => $session->id,
                'error'      => $e->getMessage(),
            ]);

            $errorCount = (int) Session::get($this->pollErrorSessionKey($session->id), 0) + 1;
            Session::put($this->pollErrorSessionKey($session->id), $errorCount);
            if ($errorCount >= self::MAX_POLL_ERRORS) {
                $session->update(['status' => 'failed']);
                Session::forget($this->apiKeySessionKey($session->id));
                Session::forget($this->pollErrorSessionKey($session->id));

                $userMessage = __('Deep research failed while polling provider status. Please try again.');

                $session->message?->update([
                    'output'   => $userMessage,
                    'response' => $userMessage,
                ]);

                return response()->json([
                    'status' => 'failed',
                    'error'  => $userMessage,
                ]);
            }

            return response()->json([
                'status'         => 'researching',
                'thinking_steps' => $session->thinking_steps ?? [],
                'error'          => __('Deep research is temporarily unavailable. Retrying...'),
            ]);
        }
    }

    public function cancel(int $sessionId): JsonResponse
    {
        $session = DeepResearchSession::where('id', $sessionId)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if ($session->status !== 'researching') {
            return response()->json(['status' => $session->status]);
        }

        try {
            if ($session->provider_response_id && $session->engine_used === 'openai') {
                $providerDriver = $this->service->getDriver($session->engine_used);
                $apiKey = Session::get($this->apiKeySessionKey($session->id));
                $providerDriver->cancel($session->provider_response_id, $apiKey);
            }
        } catch (Throwable) {
            // Best effort cancellation
        }

        $session->update(['status' => 'cancelled']);
        Session::forget($this->apiKeySessionKey($session->id));

        $session->message?->update([
            'output'   => __('Deep research was cancelled.'),
            'response' => __('Deep research was cancelled.'),
        ]);

        return response()->json(['status' => 'cancelled']);
    }

    public function getSession(int $id): JsonResponse
    {
        $session = DeepResearchSession::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        return response()->json([
            'id'             => $session->id,
            'status'         => $session->status,
            'query'          => $session->query,
            'report'         => $session->report_output,
            'sources'        => $session->sources,
            'sources_count'  => $session->sources_count,
            'searches_count' => $session->searches_count,
            'duration'       => $session->duration_seconds,
            'thinking_steps' => $session->thinking_steps,
            'credits_used'   => $session->credits_used,
            'created_at'     => $session->created_at,
        ]);
    }

    public function chatSessions(int $chatId): JsonResponse
    {
        $sessions = DeepResearchSession::where('chat_id', $chatId)
            ->where('user_id', auth()->id())
            ->where('status', 'completed')
            ->get(['id', 'message_id', 'thinking_steps', 'sources', 'duration_seconds']);

        return response()->json(
            $sessions->map(fn ($s) => [
                'message_id'     => $s->message_id,
                'thinking_steps' => $s->thinking_steps ?? [],
                'sources'        => $s->sources ?? [],
                'duration'       => $s->duration_seconds,
            ])
        );
    }

    private function handleCompletion(DeepResearchSession $session, array $result, $providerDriver): JsonResponse
    {
        $outputText = $result['output_text'] ?? '';
        $output = $result['output'] ?? $result['outputs'] ?? [];

        $sources = $providerDriver->extractSources($output);
        $searchesCount = $providerDriver->countSearches($output);
        $thinkingSteps = $result['thinking_steps'] ?? [];
        $duration = (int) now()->diffInSeconds($session->created_at);
        $wordCount = countWords($outputText);

        // Update session
        $session->update([
            'status'           => 'completed',
            'sources'          => $sources,
            'sources_count'    => count($sources),
            'searches_count'   => $searchesCount,
            'duration_seconds' => $duration,
            'credits_used'     => 1,
            'report_output'    => $outputText,
            'thinking_steps'   => $thinkingSteps,
            'raw_response'     => json_encode($output),
        ]);
        Session::forget($this->apiKeySessionKey($session->id));

        // Build rich output with thinking steps + report + sources for persistent rendering
        $richOutput = $this->buildRichOutput($outputText, $thinkingSteps, $sources, $duration);

        // Update AI message — rich output for display
        $session->message?->update([
            'response' => $richOutput,
            'output'   => $richOutput,
            'credits'  => $wordCount,
            'words'    => $wordCount,
        ]);

        // Update chat total credits
        if ($session->chat) {
            $session->chat->increment('total_credits', $wordCount);
        }

        return response()->json([
            'status'         => 'completed',
            'report'         => $outputText,
            'sources'        => $sources,
            'sources_count'  => count($sources),
            'searches_count' => $searchesCount,
            'duration'       => $duration,
            'thinking_steps' => $thinkingSteps,
            'auto_canvas'    => $this->service->isAutoCanvasEnabled(),
        ]);
    }

    private function getPlanPeriodStart(?string $frequency): Carbon
    {
        $freq = FrequencyEnum::tryFrom($frequency ?? '');

        return match ($freq) {
            FrequencyEnum::YEARLY, FrequencyEnum::LIFETIME_YEARLY => now()->startOfYear(),
            FrequencyEnum::LIFETIME                               => now()->subYears(100),
            default                                               => now()->startOfMonth(),
        };
    }

    /**
     * Build the stored output: report text only.
     * Thinking steps and sources are rendered by JS (fetched from the session)
     * and placed outside .chat-content so they don't appear in Canvas.
     */
    private function buildRichOutput(string $reportText, array $thinkingSteps, array $sources, int $durationSeconds): string
    {
        // Strip Gemini's embedded "Sources:" section from the end of the report
        // (we render sources separately via JS from the session data)
        $reportText = preg_replace(
            '/\n*\*{0,2}Sources:?\*{0,2}\s*\n+(\d+\.\s+\[.*?\]\(.*?\)\s*\n?)+\s*$/si',
            '',
            $reportText
        );

        return trim($reportText);
    }

    private function apiKeySessionKey(int $sessionId): string
    {
        return "deep_research_openai_key_{$sessionId}";
    }

    private function pollErrorSessionKey(int $sessionId): string
    {
        return "deep_research_poll_errors_{$sessionId}";
    }
}
