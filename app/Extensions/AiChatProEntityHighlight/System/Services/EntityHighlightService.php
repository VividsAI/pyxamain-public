<?php

declare(strict_types=1);

namespace App\Extensions\AiChatProEntityHighlight\System\Services;

use App\Extensions\AiChatProEntityHighlight\System\Models\ChatEntityHighlight;
use App\Helpers\Classes\PlanHelper;
use Illuminate\Support\Facades\Auth;

class EntityHighlightService
{
    /**
     * Check if entity highlighting is enabled via settings and user plan.
     */
    public static function isEnabled(): bool
    {
        $settingEnabled = (bool) setting('ai_chat_pro_entity_highlight_enabled', true);
        $planCheck = PlanHelper::planMenuCheck(
            Auth::user()?->activePlan(),
            'ai_chat_pro_entity_highlight'
        );

        return $settingEnabled && $planCheck;
    }

    /**
     * Build the system prompt addition that instructs the AI to annotate entities.
     */
    public static function systemPromptAddition(): string
    {
        $max = (int) setting('ai_chat_pro_entity_highlight_max', 3);
        $threshold = (float) setting('ai_chat_pro_entity_highlight_threshold', 0.8);
        $types = implode(', ', config('ai-chat-pro-entity-highlight.supported_entity_types'));

        return <<<PROMPT
HIDDEN ENTITY BLOCK (machine-parsed, never shown to user):
After your COMPLETE answer, optionally append ONE block. Do NOT mention it in your answer.
The block MUST start on its own line with EXACTLY :::entity-highlights and end with EXACTLY ::: on its own line.

:::entity-highlights
[{"text":"Example","type":"person","confidence":0.9,"occurrence_index":0,"context_snippet":"short quote"}]
:::

Rules: include up to {$max} entities (aim for {$max} when possible), min confidence {$threshold}, types: {$types}.
"text" must be a short, exact substring from your answer (a single name or title, not a full sentence). Skip generic words, code, URLs.
If nothing is worth highlighting, do NOT output the block at all.
Do NOT write "Entities:", lists, entity names, or any other text before or after the block. ONLY the :::entity-highlights JSON block or nothing. Your answer must end cleanly — no trailing entity names, no labels, no extra lines before the block.
PROMPT;
    }

    /**
     * Parse and validate entity annotations from the AI response output.
     *
     * Handles both raw newlines and <br/> replacements in the output.
     *
     * @return array<int, array{text: string, type: string, confidence: float, occurrence_index: int, context_snippet: string}>
     */
    public static function parseAnnotations(string $output): array
    {
        // Normalize <br/> to newlines for consistent parsing
        $normalized = str_replace(['<br/>', '<br>'], "\n", $output);

        $json = null;

        // Primary: match the expected :::entity-highlights ... ::: block (lenient about whitespace)
        if (preg_match('/:::\s*entity[- ]?highlights?\s*\n?\s*(.*?)\s*\n?\s*:::/si', $normalized, $matches)) {
            $json = trim($matches[1]);
        }
        // Fallback: AI dropped markers — look for a trailing JSON array with entity keys
        elseif (preg_match('/\n\s*(\[\s*\{[\s\S]*?"text"\s*:\s*"[\s\S]*?\}\s*\])\s*(?::::\s*)?$/s', $normalized, $matches)) {
            $json = trim($matches[1]);
        }

        if ($json === null || $json === '') {
            return [];
        }

        // Strip any non-JSON prefix the AI might have added (e.g., "Entities:" label)
        if (! str_starts_with($json, '[')) {
            $bracketPos = strpos($json, '[');
            if ($bracketPos !== false) {
                $json = substr($json, $bracketPos);
            } else {
                return [];
            }
        }

        $entities = json_decode($json, true);

        if (! is_array($entities)) {
            return [];
        }

        $max = (int) setting('ai_chat_pro_entity_highlight_max', 3);
        $threshold = (float) setting('ai_chat_pro_entity_highlight_threshold', 0.8);
        $supportedTypes = config('ai-chat-pro-entity-highlight.supported_entity_types');

        $cleanOutput = self::stripAnnotationBlock($output);

        $validated = [];
        $seenTexts = [];

        foreach ($entities as $entity) {
            if (empty($entity['text']) || empty($entity['type']) || ! isset($entity['confidence'])) {
                continue;
            }

            if ((float) $entity['confidence'] < $threshold) {
                continue;
            }

            if (! in_array($entity['type'], $supportedTypes, true)) {
                continue;
            }

            $normalizedText = mb_strtolower($entity['text']);
            if (in_array($normalizedText, $seenTexts, true)) {
                continue;
            }

            // Check against both the raw and normalized clean output (case-insensitive fallback)
            $cleanNormalized = str_replace(['<br/>', '<br>'], "\n", $cleanOutput);
            if (mb_strpos($cleanNormalized, $entity['text']) === false
                && mb_stripos($cleanNormalized, $entity['text']) === false) {
                continue;
            }

            if (self::isInsideCodeBlock($cleanNormalized, $entity['text'])) {
                continue;
            }

            $seenTexts[] = $normalizedText;
            $validated[] = [
                'text'             => $entity['text'],
                'type'             => $entity['type'],
                'confidence'       => round((float) $entity['confidence'], 2),
                'occurrence_index' => (int) ($entity['occurrence_index'] ?? 0),
                'context_snippet'  => $entity['context_snippet'] ?? '',
            ];

            if (count($validated) >= $max) {
                break;
            }
        }

        return $validated;
    }

    /**
     * Strip the :::entity-highlights block and any preceding label text from the output.
     *
     * Handles: raw newlines, <br/> separators, and AI-added labels like "Entity highlights:" or "entities block".
     */
    public static function stripAnnotationBlock(string $output): string
    {
        // Strip everything from :::entity-highlights (or partial :::ent) to end.
        // The entity block is always the last thing in the response.
        $result = preg_replace('/\s*(?:<br\s*\/?>|\n)*\s*:::[\s]*ent[\s\S]*$/i', '', $output);

        // Fallback: AI dropped ::: markers — strip trailing JSON array with entity keys
        $result = preg_replace('/\s*(?:<br\s*\/?>|\n)+\s*\[\s*\{[\s\S]*?"text"\s*:\s*"[\s\S]*?\}\s*\]\s*$/i', '', $result);

        return rtrim($result);
    }

    /**
     * Check if an entity's position falls inside a fenced or inline code block.
     */
    private static function isInsideCodeBlock(string $text, string $entity): bool
    {
        preg_match_all('/```[\s\S]*?```|`[^`]+`/', $text, $codeMatches, PREG_OFFSET_CAPTURE);

        $entityPos = mb_strpos($text, $entity);
        if ($entityPos === false) {
            return false;
        }

        foreach ($codeMatches[0] as $match) {
            $codeStart = $match[1];
            $codeEnd = $codeStart + strlen($match[0]);
            if ($entityPos >= $codeStart && $entityPos < $codeEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * Persist validated entity highlights to the database for a message.
     */
    public static function saveForMessage(?int $userId, int $messageId, array $entities): void
    {
        if (empty($entities)) {
            return;
        }

        if ($userId !== null && $userId <= 0) {
            $userId = null;
        }

        ChatEntityHighlight::create([
            'user_id'    => $userId,
            'message_id' => $messageId,
            'entities'   => $entities,
        ]);
    }
}
