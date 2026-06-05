<?php

namespace App\Extensions\AIPlagiarism\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Models\SettingTwo;
use GuzzleHttp\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AIPlagiarismService
{
    private const API_URL = 'https://api.gowinston.ai/v2/plagiarism/';

    private const AI_DETECT_API_URL = 'https://api.gowinston.ai/v2/ai-content-detection';

    private Client $client;

    private string $apiKey;

    public function __construct()
    {
        ini_set('max_execution_time', 240);
        set_time_limit(240);

        $this->apiKey = $this->resolveApiKey();

        $this->client = new Client([
            'timeout' => 120,
        ]);
    }

    public function checkPlagiarism(string $text, string $lang = 'en'): JsonResponse
    {
        if ($this->apiKey === '') {
            return response()->json(['message' => __('Please input plagiarism api key')], 401);
        }

        if (strlen($text) < 100) {
            return response()->json(['message' => __('The length of content should be bigger than 100 characters.')], 422);
        }

        $user = Auth::user();

        if ($user === null) {
            return response()->json(['message' => __('Unauthorized')], 401);
        }

        $driver = Entity::driver(EntityEnum::PLAGIARISMCHECK)
            ->forUser($user)
            ->input($text)
            ->calculateCredit();

        if (! $driver->hasCreditBalanceForInput()) {
            return response()->json(['message' => __('Insufficient credits to generate output.')], 402);
        }

        $response = $this->client->post(self::API_URL, [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
            ],
            'json'        => [
                'language' => $lang,
                'text'     => $text,
            ],
            'http_errors' => false,
        ]);

        $statusCode = $response->getStatusCode();
        $result = json_decode($response->getBody()->getContents());

        if ($statusCode !== 200 || ($result->status ?? null) !== 200) {
            return $this->apiErrorResponse($statusCode, $result);
        }

        $driver->decreaseCredit();

        return response()->json($this->transformWinstonResponse($result, $text)['data']);
    }

    public function detectAIContent(string $text, string $lang = 'en'): JsonResponse
    {
        if ($this->apiKey === '') {
            return response()->json(['message' => __('Please input plagiarism api key')], 401);
        }

        if (strlen($text) < 80) {
            return response()->json(['message' => __('The length of content should be bigger than 80 characters.')], 422);
        }

        $user = Auth::user();

        if ($user === null) {
            return response()->json(['message' => __('Unauthorized')], 401);
        }

        $driver = Entity::driver(EntityEnum::PLAGIARISMCHECK)
            ->forUser($user)
            ->input($text)
            ->calculateCredit();

        if (! $driver->hasCreditBalanceForInput()) {
            return response()->json(['message' => __('Insufficient credits to generate output.')], 402);
        }

        $response = $this->client->post(self::AI_DETECT_API_URL, [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $this->apiKey,
            ],
            'json'        => [
                'text'      => $text,
                'sentences' => true,
                'language'  => $lang,
            ],
            'http_errors' => false,
        ]);

        $statusCode = $response->getStatusCode();
        $result = json_decode($response->getBody()->getContents());

        if ($statusCode !== 200 || ($result->status ?? null) !== 200) {
            return $this->apiErrorResponse($statusCode, $result);
        }

        $driver->decreaseCredit();

        return response()->json($this->transformWinstonAiDetectionResponse($result, $text));
    }

    private function transformWinstonAiDetectionResponse(object $result, string $text): array
    {
        $sentences = is_array($result->sentences ?? null) ? $result->sentences : [];

        $chunks = [];
        $cursor = 0;
        $strongChars = 0;
        $likelyChars = 0;
        $totalChars = max(strlen($text), 1);

        foreach ($sentences as $sentence) {
            $sentenceText = (string) ($sentence->text ?? '');

            if ($sentenceText === '') {
                continue;
            }

            $humanScore = (float) ($sentence->score ?? 100);

            $position = strpos($text, $sentenceText, $cursor);

            if ($position === false) {
                $trimmed = trim($sentenceText);

                if ($trimmed === '') {
                    continue;
                }

                $position = strpos($text, $trimmed, $cursor);

                if ($position === false) {
                    continue;
                }

                $sentenceText = $trimmed;
            }

            $start = $position;
            $end = $start + strlen($sentenceText);
            $cursor = $end;

            // Winston returns a 0-100 human score per sentence. Lower = more
            // likely AI. Map to the highlight buckets the front-end expects:
            // 2 = high likely AI (red), 1 = likely AI (yellow), 0 = human.
            $reliability = 0;

            if ($humanScore < 30) {
                $reliability = 2;
                $strongChars += ($end - $start);
            } elseif ($humanScore < 60) {
                $reliability = 1;
                $likelyChars += ($end - $start);
            }

            $chunks[] = [
                'position'    => [$start, $end],
                'reliability' => $reliability,
            ];
        }

        if ($chunks === [] && isset($result->score)) {
            $globalHuman = (float) $result->score;

            if ($globalHuman < 30) {
                $strongChars = $totalChars;
            } elseif ($globalHuman < 60) {
                $likelyChars = $totalChars;
            }

            $chunks[] = [
                'position'    => [0, $totalChars],
                'reliability' => $globalHuman < 30 ? 2 : ($globalHuman < 60 ? 1 : 0),
            ];
        }

        $strongPercent = round(($strongChars / $totalChars) * 100, 2);
        $likelyPercent = round(($likelyChars / $totalChars) * 100, 2);

        if ($strongPercent + $likelyPercent > 100) {
            $likelyPercent = max(0, round(100 - $strongPercent, 2));
        }

        return [
            'data' => [
                'chunks'         => $chunks,
                'strong_percent' => $strongPercent,
                'likely_percent' => $likelyPercent,
                'scan_stats'     => [
                    'credits_used'      => (int) ($result->credits_used ?? 0),
                    'credits_remaining' => (int) ($result->credits_remaining ?? 0),
                ],
            ],
        ];
    }

    private function transformWinstonResponse(object $result, string $text): array
    {
        $winstonSources = is_array($result->sources ?? null) ? $result->sources : [];
        $indexes = is_array($result->indexes ?? null) ? $result->indexes : [];
        $scanResult = $result->result ?? null;

        $sources = [];

        foreach ($winstonSources as $index => $source) {
            if (! empty($source->is_excluded)) {
                continue;
            }

            $sources[] = [
                'index'              => $index,
                'plagiarism_percent' => round((float) ($source->score ?? 0), 2),
                'link'               => [
                    'name' => $source->title ?? $source->url ?? __('Unknown source'),
                    'urls' => [filter_var($source->url ?? '', FILTER_VALIDATE_URL) ? $source->url : '#'],
                ],
            ];
        }

        usort($sources, static fn (array $a, array $b) => $b['plagiarism_percent'] <=> $a['plagiarism_percent']);

        foreach ($sources as $sortedIndex => &$source) {
            $source['index'] = $sortedIndex;
        }
        unset($source);

        $overallScore = round((float) ($scanResult->score ?? 0), 2);

        if ($sources !== []) {
            $overallScore = max($overallScore, (float) ($sources[0]['plagiarism_percent'] ?? 0));
        }

        $nodes = $this->buildHighlightNodes($text, $winstonSources, $indexes);

        return [
            'data' => [
                'report_data' => [
                    'sources'       => $sources,
                    'nodes'         => $nodes,
                    'overall_score' => $overallScore,
                    'scan_stats'    => [
                        'text_word_counts'       => (int) ($scanResult->textWordCounts ?? 0),
                        'total_plagiarism_words' => (int) ($scanResult->totalPlagiarismWords ?? 0),
                        'source_counts'          => (int) ($scanResult->sourceCounts ?? count($sources)),
                        'credits_used'           => (int) ($result->credits_used ?? 0),
                        'credits_remaining'      => (int) ($result->credits_remaining ?? 0),
                    ],
                ],
                'result' => $scanResult,
            ],
        ];
    }

    private function buildHighlightNodes(string $text, array $winstonSources, array $indexes): array
    {
        if ($indexes === []) {
            $sourceIndices = [];

            foreach ($winstonSources as $index => $source) {
                if (! empty($source->plagiarismFound)) {
                    $sourceIndices[] = $index;
                }
            }

            $uniqueSources = array_values(array_unique($sourceIndices));

            return [
                [
                    'text'        => $text,
                    'sources'     => $uniqueSources,
                    'plagiarized' => $uniqueSources !== [],
                ],
            ];
        }

        usort($indexes, static fn ($a, $b) => ($a->startIndex ?? 0) <=> ($b->startIndex ?? 0));

        $nodes = [];
        $position = 0;
        $textLength = strlen($text);

        foreach ($indexes as $index) {
            $start = max(0, (int) ($index->startIndex ?? 0));
            $end = min($textLength, (int) ($index->endIndex ?? $start));

            if ($end <= $start) {
                continue;
            }

            if ($position < $start) {
                $nodes[] = [
                    'text'        => substr($text, $position, $start - $position),
                    'sources'     => [],
                    'plagiarized' => false,
                ];
            }

            $nodeSources = $this->sourceIndicesForRange($winstonSources, $start, $end, $index);

            $nodes[] = [
                'text'        => $index->sequence ?? substr($text, $start, $end - $start),
                'sources'     => $nodeSources,
                'plagiarized' => $nodeSources !== [],
            ];

            $position = $end;
        }

        if ($position < $textLength) {
            $nodes[] = [
                'text'        => substr($text, $position),
                'sources'     => [],
                'plagiarized' => false,
            ];
        }

        return $nodes !== [] ? $nodes : [['text' => $text, 'sources' => [], 'plagiarized' => false]];
    }

    private function sourceIndicesForRange(array $winstonSources, int $start, int $end, object $index): array
    {
        $nodeSources = [];

        foreach ($winstonSources as $sourceIndex => $source) {
            foreach ($source->plagiarismFound ?? [] as $found) {
                $foundStart = (int) ($found->startIndex ?? -1);
                $foundEnd = (int) ($found->endIndex ?? -1);

                if ($foundStart === $start && $foundEnd === $end) {
                    $nodeSources[] = $sourceIndex;
                }
            }
        }

        if ($nodeSources === []) {
            foreach ($winstonSources as $sourceIndex => $source) {
                if (! empty($source->plagiarismFound)) {
                    $nodeSources[] = $sourceIndex;
                }
            }
        }

        return array_values(array_unique($nodeSources));
    }

    private function resolveApiKey(): string
    {
        $envKey = trim((string) env('PLAGIARISM_API_KEY', ''));

        if ($envKey !== '') {
            return $this->normalizeApiKey($envKey);
        }

        $key = trim((string) (SettingTwo::query()->value('plagiarism_key') ?? ''));

        return $this->normalizeApiKey($key);
    }

    private function normalizeApiKey(string $key): string
    {
        $key = trim($key, " \t\n\r\0\x0B\"'");

        if (str_starts_with(strtolower($key), 'bearer ')) {
            $key = trim(substr($key, 7));
        }

        return $key;
    }

    private function apiErrorResponse(int $statusCode, ?object $result): JsonResponse
    {
        $responseBody = $result->response ?? null;
        $errorMessage = $responseBody->description
            ?? $result->description
            ?? $result->message
            ?? __('Error in plagiarism api');

        if ($statusCode === 401) {
            $errorMessage = __('Invalid or expired Winston AI API.');
        } elseif ($statusCode >= 500) {
            Log::error('Winston plagiarism API error', [
                'status'  => $statusCode,
                'message' => $errorMessage,
            ]);
        }

        return response()->json([
            'status'  => 'error',
            'message' => $errorMessage,
        ], in_array($statusCode, [400, 401, 402, 403, 415, 429], true) ? $statusCode : 500);
    }
}
