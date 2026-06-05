<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProSkills\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Extensions\AIChatProSkills\System\Models\Skill;
use App\Helpers\Classes\ApiHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class SkillOrchestratorService
{
    private const HIGH_CONFIDENCE_THRESHOLD = 0.80;

    /**
     * Pick best matching skills (1 by default, up to 2 only when both are high-confidence and non-conflicting).
     *
     * @param  Collection<int, Skill>  $skills
     * @return Collection<int, Skill>
     */
    public function pickBestSkills(Collection $skills, string $prompt): Collection
    {
        $skills = $skills
            ->filter(static fn ($skill) => $skill instanceof Skill)
            ->unique('id')
            ->values();

        $candidateIds = $skills->pluck('id')->map(static fn ($id) => (int) $id)->values()->all();
        $logContext = [
            'chat_id'        => request()?->input('chat_id'),
            'ui_skill_count' => count($candidateIds),
            'ui_skill_ids'   => $candidateIds,
            'prompt_preview' => Str::limit(trim($prompt), 220, '...'),
        ];

        if ($skills->isEmpty()) {
            return collect();
        }

        if ($skills->count() === 1) {
            /** @var Skill $only */
            $only = $skills->first();
            Log::info('Skill orchestration decision computed.', $logContext + [
                'decision_source' => 'single_candidate',
                'final_skill_ids' => [(int) $only->id],
                'final_skill_names' => [(string) $only->name],
            ]);

            return collect([$only]);
        }

        $ranked = $this->pickViaGptFiveMiniRanked($skills, $prompt);
        $decisionSource = 'gpt_5_mini';

        if ($ranked === []) {
            $ranked = $this->pickViaHeuristicRanked($skills, $prompt);
            $decisionSource = 'heuristic_fallback';
        }

        $selected = $this->applySelectionPolicy($skills, $ranked);
        if ($selected->isEmpty()) {
            /** @var Skill $first */
            $first = $skills->first();
            $selected = collect([$first]);
            $decisionSource .= '_first_candidate_fallback';
        }

        Log::info('Skill orchestration decision computed.', $logContext + [
            'decision_source' => $decisionSource,
            'ranked'          => array_slice($ranked, 0, 3),
            'final_skill_ids' => $selected->pluck('id')->map(static fn ($id) => (int) $id)->values()->all(),
            'final_skill_names' => $selected->pluck('name')->map(static fn ($name) => (string) $name)->values()->all(),
            'selected_count'  => $selected->count(),
            'high_threshold'  => self::HIGH_CONFIDENCE_THRESHOLD,
        ]);

        return $selected->values();
    }

    /**
     * Pick the best matching skill from selected candidates.
     *
     * @param  Collection<int, Skill>  $skills
     */
    public function pickBestSkill(Collection $skills, string $prompt): ?Skill
    {
        /** @var Skill|null $first */
        $first = $this->pickBestSkills($skills, $prompt)->first();

        return $first;
    }

    /**
     * @param  Collection<int, Skill>  $skills
     */
    private function pickViaGptFiveMiniRanked(Collection $skills, string $prompt): array
    {
        try {
            ApiHelper::setOpenAiKey();

            $skillsSummary = $skills
                ->map(static function (Skill $skill): array {
                    $instructionSnippet = Str::limit((string) ($skill->instructions ?? ''), 280, '...');

                    return [
                        'id'                   => (int) $skill->id,
                        'name'                 => (string) $skill->name,
                        'description'          => (string) ($skill->description ?? ''),
                        'instructions_snippet' => $instructionSnippet,
                    ];
                })
                ->values()
                ->all();

            $response = OpenAI::responses()->create([
                'model' => EntityEnum::GPT_5_MINI->value,
                'input' => [
                    [
                        'role'    => 'system',
                        'content' => 'You are a strict routing model. Rank skill candidates for this prompt.'
                            . ' Return ONLY valid JSON with this shape:'
                            . ' {"ranked":[{"skill_id":123,"confidence":0.93},{"skill_id":456,"confidence":0.82}]}'
                            . ' Rules: confidence is 0..1, include at most 5 items, no extra keys, no markdown.',
                    ],
                    [
                        'role'    => 'user',
                        'content' => json_encode([
                            'prompt' => (string) $prompt,
                            'skills' => $skillsSummary,
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
            ]);

            $text = collect($response['output'] ?? [])
                ->flatMap(fn ($item) => $item['content'] ?? [])
                ->pluck('text')
                ->implode('');

            if (! is_string($text) || trim($text) === '') {
                return [];
            }

            $jsonStart = strpos($text, '{');
            $jsonEnd = strrpos($text, '}');
            if ($jsonStart === false || $jsonEnd === false || $jsonEnd <= $jsonStart) {
                return [];
            }

            $decoded = json_decode(substr($text, $jsonStart, $jsonEnd - $jsonStart + 1), true);
            $ranked = $decoded['ranked'] ?? [];
            if (! is_array($ranked)) {
                return [];
            }

            $allowedIds = $skills->pluck('id')->map(static fn ($id) => (int) $id)->values()->all();
            $normalized = collect($ranked)
                ->filter(static fn ($row) => is_array($row))
                ->map(static function (array $row): array {
                    $id = (int) ($row['skill_id'] ?? 0);
                    $confidence = (float) ($row['confidence'] ?? 0);
                    $confidence = max(0.0, min(1.0, $confidence));

                    return [
                        'skill_id'    => $id,
                        'confidence'  => round($confidence, 4),
                    ];
                })
                ->filter(static fn (array $row): bool => $row['skill_id'] > 0)
                ->filter(static fn (array $row) => in_array($row['skill_id'], $allowedIds, true))
                ->unique('skill_id')
                ->sortByDesc('confidence')
                ->values()
                ->take(5)
                ->all();

            return $normalized;
        } catch (Throwable $e) {
            Log::warning('Skill orchestration GPT-5 mini failed, using fallback.', [
                'chat_id' => request()?->input('chat_id'),
                'error'   => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * @param  Collection<int, Skill>  $skills
     */
    private function pickViaHeuristicRanked(Collection $skills, string $prompt): array
    {
        $normalizedPrompt = Str::lower(trim($prompt));
        if ($normalizedPrompt === '') {
            return $skills
                ->take(2)
                ->values()
                ->map(static fn (Skill $skill) => [
                    'skill_id'   => (int) $skill->id,
                    'confidence' => 0.70,
                ])
                ->all();
        }

        $promptTokens = collect(preg_split('/\W+/u', $normalizedPrompt) ?: [])
            ->filter(static fn ($token) => mb_strlen((string) $token) > 2)
            ->values()
            ->all();

        $scored = [];

        foreach ($skills as $skill) {
            $haystack = Str::lower(
                trim((string) $skill->name . ' ' . (string) ($skill->description ?? '') . ' ' . Str::limit((string) ($skill->instructions ?? ''), 800, ''))
            );

            $score = 0;
            foreach ($promptTokens as $token) {
                if ($token !== '' && str_contains($haystack, (string) $token)) {
                    $score++;
                }
            }

            $scored[] = [
                'skill_id'   => (int) $skill->id,
                // heuristic confidence range in [0.55, 0.90]
                'confidence' => max(0.55, min(0.90, 0.55 + ($score * 0.05))),
            ];
        }

        return collect($scored)
            ->sortByDesc('confidence')
            ->values()
            ->take(5)
            ->all();
    }

    /**
     * @param  Collection<int, Skill> $skills
     * @param  array<int, array{skill_id:int, confidence:float}> $ranked
     * @return Collection<int, Skill>
     */
    private function applySelectionPolicy(Collection $skills, array $ranked): Collection
    {
        if ($ranked === []) {
            return collect();
        }

        $topOne = $ranked[0] ?? null;
        if (! is_array($topOne) || (int) ($topOne['skill_id'] ?? 0) <= 0) {
            return collect();
        }

        /** @var Skill|null $skillOne */
        $skillOne = $skills->first(static fn (Skill $s): bool => (int) $s->id === (int) $topOne['skill_id']);
        if (! $skillOne) {
            return collect();
        }

        $selected = collect([$skillOne]);

        $topTwo = $ranked[1] ?? null;
        if (! is_array($topTwo)) {
            return $selected;
        }

        $c1 = (float) ($topOne['confidence'] ?? 0.0);
        $c2 = (float) ($topTwo['confidence'] ?? 0.0);
        if ($c1 < self::HIGH_CONFIDENCE_THRESHOLD || $c2 < self::HIGH_CONFIDENCE_THRESHOLD) {
            return $selected;
        }

        /** @var Skill|null $skillTwo */
        $skillTwo = $skills->first(static fn (Skill $s): bool => (int) $s->id === (int) $topTwo['skill_id']);
        if (! $skillTwo) {
            return $selected;
        }

        if ($this->areSkillsConflicting($skillOne, $skillTwo)) {
            return $selected;
        }

        return $selected->push($skillTwo)->values();
    }

    private function areSkillsConflicting(Skill $first, Skill $second): bool
    {
        if ((int) $first->id === (int) $second->id) {
            return true;
        }

        $nameA = Str::lower(trim((string) $first->name));
        $nameB = Str::lower(trim((string) $second->name));
        if ($nameA !== '' && $nameA === $nameB) {
            return true;
        }

        $textA = Str::lower(trim((string) $first->name . ' ' . (string) ($first->description ?? '')));
        $textB = Str::lower(trim((string) $second->name . ' ' . (string) ($second->description ?? '')));

        $tokensA = collect(preg_split('/\W+/u', $textA) ?: [])
            ->filter(static fn ($t) => mb_strlen((string) $t) > 2)
            ->unique()
            ->values();
        $tokensB = collect(preg_split('/\W+/u', $textB) ?: [])
            ->filter(static fn ($t) => mb_strlen((string) $t) > 2)
            ->unique()
            ->values();

        if ($tokensA->isEmpty() || $tokensB->isEmpty()) {
            return false;
        }

        $intersection = $tokensA->intersect($tokensB)->count();
        $union = $tokensA->merge($tokensB)->unique()->count();
        $jaccard = $union > 0 ? ($intersection / $union) : 0.0;

        // High overlap means likely redundant/conflicting skill intent.
        return $jaccard >= 0.65;
    }
}

