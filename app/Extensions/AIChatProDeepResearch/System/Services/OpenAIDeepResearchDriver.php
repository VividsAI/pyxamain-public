<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProDeepResearch\System\Services;

use App\Helpers\Classes\ApiHelper;
use OpenAI\Client as OpenAIClient;
use OpenAI as OpenAIFactory;

class OpenAIDeepResearchDriver
{
    public function startResearch(string $query, string $model = 'o3-deep-research', ?string $apiKey = null): string
    {

        $response = $this->client($apiKey)->responses()->create([
            'model'      => $model,
            'input'      => $query,
            // Async background mode so research process starts and can be polled.
            'background' => true,
            'tools'      => [
                ['type' => 'web_search_preview', 'search_context_size' => 'medium'],
            ],
            // These deep-research models require medium effort in your account.
            'reasoning'  => [
                'effort'  => 'medium',
                'summary' => 'auto',
            ],
        ]);

        return $response->id;
    }

    public function checkStatus(string $responseId, ?string $apiKey = null): array
    {
        $response = $this->client($apiKey)->responses()->retrieve($responseId);

        $outputText = $this->extractOutputText($response->output);

        $error = null;
        if ($response->status === 'failed') {
            $error = $response->lastError->message ?? ($response->statusDetails ?? null);
        }

        $statusDetails = $response->statusDetails ?? null;
        if (is_object($statusDetails)) {
            $statusDetails = (array) $statusDetails;
        }

        $incompleteDetails = $response->incompleteDetails ?? null;
        if (is_object($incompleteDetails)) {
            $incompleteDetails = (array) $incompleteDetails;
        }

        $lastError = $response->lastError ?? null;
        if (is_object($lastError)) {
            $lastError = (array) $lastError;
        }

        return [
            'status'         => $response->status,
            'output_text'    => $outputText,
            'output'         => $response->output,
            'thinking_steps' => $this->extractThinkingSteps($response->output),
            'error'          => $error,
            'status_details' => $statusDetails,
            'incomplete_details' => $incompleteDetails,
            'last_error' => $lastError,
        ];
    }

    public function cancel(string $responseId, ?string $apiKey = null): void
    {
        $this->client($apiKey)->responses()->cancel($responseId);
    }

    public function extractSources(array $output): array
    {
        $sources = [];

        foreach ($output as $item) {
            if (! is_array($item)) {
                $item = (array) $item;
            }

            if (($item['type'] ?? '') === 'message') {
                foreach ($item['content'] ?? [] as $content) {
                    if (! is_array($content)) {
                        $content = (array) $content;
                    }

                    foreach ($content['annotations'] ?? [] as $annotation) {
                        if (! is_array($annotation)) {
                            $annotation = (array) $annotation;
                        }

                        if (isset($annotation['url'])) {
                            $sources[] = [
                                'title' => $annotation['title'] ?? '',
                                'url'   => $annotation['url'],
                            ];
                        }
                    }
                }
            }
        }

        return collect($sources)->unique('url')->values()->toArray();
    }

    public function countSearches(array $output): int
    {
        $count = 0;

        foreach ($output as $item) {
            if (! is_array($item)) {
                $item = (array) $item;
            }

            if (($item['type'] ?? '') === 'web_search_call') {
                $count++;
            }
        }

        return $count;
    }

    public function extractThinkingSteps(array $output): array
    {
        $steps = [];

        foreach ($output as $item) {
            if (! is_array($item)) {
                $item = (array) $item;
            }

            $type = $item['type'] ?? '';

            if ($type === 'reasoning') {
                foreach ($item['summary'] ?? [] as $summary) {
                    if (! is_array($summary)) {
                        $summary = (array) $summary;
                    }

                    $text = trim($summary['text'] ?? '');

                    if ($text !== '') {
                        $steps[] = [
                            'type' => 'thinking',
                            'text' => $text,
                        ];
                    }
                }
            } elseif ($type === 'web_search_call') {
                $query = $item['action']['query'] ?? ($item['query'] ?? '');

                if ($query !== '') {
                    $steps[] = [
                        'type'  => 'search',
                        'text'  => $query,
                    ];
                }
            }
        }

        return $steps;
    }

    private function extractOutputText(array $output): ?string
    {
        foreach ($output as $item) {
            if (! is_array($item)) {
                $item = (array) $item;
            }

            if (($item['type'] ?? '') === 'message') {
                foreach ($item['content'] ?? [] as $content) {
                    if (! is_array($content)) {
                        $content = (array) $content;
                    }

                    if (($content['type'] ?? '') === 'output_text') {
                        return $content['text'] ?? null;
                    }
                }
            }
        }

        return null;
    }

    private function client(?string $apiKey = null): OpenAIClient
    {
        if ($apiKey) {
            return OpenAIFactory::factory()
                ->withApiKey($apiKey)
                ->make();
        }

        ApiHelper::setOpenAiKey();

        return OpenAIFactory::client(config('openai.api_key'));
    }
}
