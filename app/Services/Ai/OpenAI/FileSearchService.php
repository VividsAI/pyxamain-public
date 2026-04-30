<?php

namespace App\Services\Ai\OpenAI;

use App\Helpers\Classes\ApiHelper;
use App\Models\SettingTwo;
use App\Models\UserOpenaiChat;
use Exception;
use Illuminate\Support\Facades\Http;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Responses\VectorStores\VectorStoreResponse;
use OpenAI\Responses\VectorStores\VectorStoreResponseFileCounts;
use RuntimeException;
use Illuminate\Support\Facades\Log;

class FileSearchService
{
    protected string $apiKey;

    protected SettingTwo $settings_two;

    protected string $apiUrl = 'https://api.openai.com/v1/responses';

    public function __construct()
    {
        $this->apiKey = ApiHelper::setOpenAiKey();
        $this->settings_two = SettingTwo::getCache();
        set_time_limit(500);
    }

    /**
     * Upload a file to OpenAI's API.
     */
    public function uploadFile(string $filePath, string $purpose = 'user_data'): ?string
    {
        $handle = null;
        try {
            // Ensure file exists and is readable
            if (!file_exists($filePath) || !is_readable($filePath)) {
                Log::error('uploadFile: file does not exist or not readable', ['path' => $filePath]);
                return null;
            }

            $handle = fopen($filePath, 'rb');
            if (! $handle) {
                Log::error('uploadFile: fopen failed', ['path' => $filePath]);
                return null;
            }

            $response = OpenAI::files()->upload([
                'file'    => $handle,
                'purpose' => $purpose,
            ]);

            // Log the response array for debugging (includes id, status etc.)
            try {
                Log::info('FileSearchService uploadFile response', ['resp' => method_exists($response, 'toArray') ? $response->toArray() : $response]);
            } catch (\Throwable $e) {
                Log::info('FileSearchService uploadFile response (string)', ['resp' => (string)$response]);
            }

            return $response->id ?? null;
        } catch (Exception $e) {
            Log::error('FileSearchService uploadFile', [
                'error'   => $e->getMessage(),
                'path'    => $filePath,
            ]);
            return null;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * Create a vector store using OpenAI's API.
     */
    public function createVectorStore(string $name, string $fileIds): ?VectorStoreResponse
    {
        try {
            return OpenAI::vectorStores()->create([
                'name'     => $name,
                'file_ids' => [$fileIds],
            ]);
        } catch (Exception $e) {
            Log::error('FileSearchService createVectorStore', [
                'error'   => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Check a vector store's status using OpenAI's API.
     */
    public function checkVectorStoreStatus(string $vectorStoreId): ?VectorStoreResponse
    {
        try {
            return OpenAI::vectorStores()->retrieve($vectorStoreId);
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Poll until all files in the vector store are ready (status completed) or timeout.
     * Per OpenAI docs, file search requires files to be completed before use.
     *
     * @param  int  $maxAttempts  Max poll attempts
     * @param  int  $sleepSeconds  Seconds between attempts
     */
    public function waitForVectorStoreFilesReady(string $vectorStoreId, int $maxAttempts = 30, int $sleepSeconds = 2): bool
    {
        for ($i = 0; $i < $maxAttempts; $i++) {
            try {
                $list = OpenAI::vectorStores()->files()->list($vectorStoreId);
                $allCompleted = true;
                foreach ($list->data as $file) {
                    if ($file->status === 'failed') {
                        Log::warning('waitForVectorStoreFilesReady: file failed', [
                            'vector_store_id' => $vectorStoreId,
                            'file_id'         => $file->id ?? null,
                        ]);

                        return false;
                    }
                    if ($file->status !== 'completed') {
                        $allCompleted = false;

                        break;
                    }
                }
                if ($allCompleted && $list->data !== []) {
                    return true;
                }
            } catch (Exception $e) {
                Log::warning('waitForVectorStoreFilesReady: list failed', [
                    'vector_store_id' => $vectorStoreId,
                    'error'           => $e->getMessage(),
                ]);

                return false;
            }
            sleep($sleepSeconds);
        }

        return false;
    }

    /**
     * True when at least one store file has finished indexing and none are still processing.
     * OpenAI often returns status "completed" before file_search can return chunks.
     */
    public function isVectorStoreReadyForFileSearch(VectorStoreResponse|array|null $vs): bool
    {
        if ($vs === null) {
            return false;
        }

        if ($vs instanceof VectorStoreResponse) {
            return $this->vectorStoreFileCountsReady($vs->fileCounts);
        }

        if (is_array($vs)) {
            $fc = $vs['file_counts'] ?? null;
            if (! is_array($fc)) {
                return false;
            }

            return $this->vectorStoreFileCountsReady([
                'in_progress' => (int) ($fc['in_progress'] ?? 0),
                'completed'   => (int) ($fc['completed'] ?? 0),
            ]);
        }

        return false;
    }

    /**
     * @param  VectorStoreResponseFileCounts|array{in_progress?: int, completed?: int}  $fc
     */
    private function vectorStoreFileCountsReady(VectorStoreResponseFileCounts|array $fc): bool
    {
        $inProgress = $fc instanceof VectorStoreResponseFileCounts
            ? $fc->inProgress
            : (int) ($fc['in_progress'] ?? 0);
        $completed = $fc instanceof VectorStoreResponseFileCounts
            ? $fc->completed
            : (int) ($fc['completed'] ?? 0);

        return $inProgress === 0 && $completed >= 1;
    }

    /**
     * Delete a vector store from OpenAI.
     */
    public function deleteVectorStore(string $vectorStoreId): bool
    {
        if (empty($vectorStoreId)) {
            Log::warning('deleteVectorStore called with empty vectorStoreId');
            return false;
        }

        try {
            $response = OpenAI::vectorStores()->delete($vectorStoreId);

            Log::info('Vector store deleted successfully', [
                'vectorStoreId' => $vectorStoreId,
                'response'      => $response,
            ]);

            return true;

        } catch (\Throwable $e) {

            Log::error('deleteVectorStore failed', [
                'vectorStoreId' => $vectorStoreId,
                'error'         => $e->getMessage(),
            ]);

            return false;
        }
    }
    /**
     * Perform a file search using OpenAI's API.
     * This function replaced with the responses() endpoint that added after we updated the openai-php client
     * Its not in use right now, but we keep it for backup purpose
     */
    public function searchInFile(array $options, ?UserOpenaiChat $chat): ?string
    {
        $history = $options['input'] ?? $options['messages'];
        $lastPrompt = end($history)['content'] ?? '';

        $payload = [
            'model' => $options['model'],
            'tools' => [
                [
                    'type'             => 'file_search',
                    'vector_store_ids' => [$chat?->openai_vector_id ?? ''],
                ],
            ],
            'input' => $lastPrompt,
        ];

        $response = Http::withHeaders([
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $this->apiKey,
        ])->post($this->apiUrl, $payload);

        if ($response->successful()) {
            $responseData = $response->json();

            $outputText = null;
            if (isset($responseData['output']) && is_array($responseData['output'])) {
                foreach ($responseData['output'] as $item) {
                    if ($item['type'] === 'message' && isset($item['content']) && is_array($item['content'])) {
                        foreach ($item['content'] as $content) {
                            if ($content['type'] === 'output_text' && isset($content['text'])) {
                                $outputText = $content['text'];

                                break 2;
                            }
                        }
                    }
                }
            }

            return $outputText;
        }

        return '';
    }

}
