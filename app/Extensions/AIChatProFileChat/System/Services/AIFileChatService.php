<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProFileChat\System\Services;

use App\Models\UserOpenaiChat;
use App\Services\Ai\OpenAI\FileSearchService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AIFileChatService
{
    private array $files;

    private ?string $chatId;

    private ?string $displayFileName;

    public function __construct(?string $pdfPaths = '', ?string $chatId = null, ?string $displayFileName = null)
    {
        $this->files = $this->filterValidFiles($pdfPaths);
        $this->chatId = $chatId;
        $this->displayFileName = ($displayFileName !== null && $displayFileName !== '') ? $displayFileName : null;
    }

    /**
     * Ensure all provided files exist and are valid.
     */
    private function filterValidFiles(?string $pdfPaths = ''): array
    {
        if (empty($pdfPaths)) {
            return [];
        }

        $paths = array_map('trim', explode(',', $pdfPaths));

        return array_values(array_filter($paths, static function ($path) {
            // If it's a full URL, consider it valid
            if (filter_var($path, FILTER_VALIDATE_URL)) {
                return true;
            }

            // Otherwise, check if the file exists in public path
            return file_exists(public_path($path));
        }));
    }

    /**
     * Validates and decides which analyzer to run.
     */
    public function validateAndAnalyzeFile(): bool
    {
        if (empty($this->files)) {
            try {
                $chat = UserOpenaiChat::findOrFail($this->chatId);

                // Follow-up turns send no pdfpath; reuse the chat's vector from the first upload.
                // Do not clear vector based on recent messages — pdfPath is often not stored on rows.
                if ($chat->openai_vector_id && $chat->openai_file_id && $chat->reference_url) {
                    return true;
                }
            } catch (Throwable $e) {
                Log::error('AIFileChatService no files error', [
                    'chat_id' => $this->chatId,
                    'error'   => $e->getMessage(),
                ]);

                return false;
            }

            return false;
        }

        if ((int) setting('openai_file_search', 0) === 1
            || (int) setting('chatpro_file_chat_allowed', 1) === 1) {
            return $this->storeDocForChatResponseApi();
        }

        return false;
    }

    /**
     * Store document and attach to chat record.
     */
    private function storeDocForChatResponseApi(): bool
    {
        try {
            if (empty($this->chatId)) {
                return false;
            }

            $chat = UserOpenaiChat::findOrFail($this->chatId);
            $originalPath = $this->files[0];
            $isUrl = filter_var($originalPath, FILTER_VALIDATE_URL) !== false;
            $localPath = $originalPath;

            if ($isUrl) {
                try {
                    $resp = Http::withHeaders([])->timeout(60)->get($originalPath);
                    if (! $resp->successful()) {
                        Log::error('storeDocForChatResponseApi failed to download remote file', [
                            'url' => $originalPath,
                            'status' => $resp->status(),
                            'chat' => $this->chatId,
                        ]);
                        return false;
                    }

                    $body = $resp->body();
                    $tempPath = $this->writeRemoteBodyToTempFile($resp, $body, $originalPath);
                    $localPath = $tempPath;
                } catch (\Throwable $e) {
                    Log::error('storeDocForChatResponseApi remote download error', [
                        'url' => $originalPath,
                        'err' => $e->getMessage(),
                        'chat' => $this->chatId,
                    ]);
                    return false;
                }
            } else {
                // local path: convert to public_path if needed
                if (! filter_var($localPath, FILTER_VALIDATE_URL)) {
                    $localPath = public_path($localPath);
                }
            }

            if (! file_exists($localPath) || ! is_readable($localPath)) {
                Log::error('storeDocForChatResponseApi file missing or unreadable', [
                    'path' => $localPath,
                    'original' => $originalPath,
                    'chat' => $this->chatId,
                ]);
                if ($isUrl && isset($tempPath) && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                return false;
            }

            $fileSearchService = new FileSearchService;
            $oldVectorId = $chat->openai_vector_id;

            $fileId = $fileSearchService->uploadFile($localPath, 'assistants');
            if (empty($fileId)) {
                Log::error('storeDocForChatResponseApi uploadFile returned null', [
                    'path' => $localPath,
                    'original' => $originalPath,
                    'chat' => $this->chatId,
                ]);
                if ($isUrl && isset($tempPath) && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                return false;
            }

            $vectorResponse = $fileSearchService->createVectorStore(basename($localPath), $fileId);
            if (empty($vectorResponse) || empty($vectorResponse->id)) {
                Log::error('storeDocForChatResponseApi createVectorStore failed', [
                    'resp' => $vectorResponse,
                    'chat' => $this->chatId,
                ]);
                if ($isUrl && isset($tempPath) && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                return false;
            }

            $newVectorId = $vectorResponse->id;
            Log::info('storeDocForChatResponseApi created vector store', [
                'vector_id' => $newVectorId,
                'file_id' => $fileId,
                'chat' => $this->chatId,
            ]);

            $waitResult = $this->waitForVectorReady($fileSearchService, $newVectorId, 120);
            if (empty($waitResult['ready'])) {
                Log::error('storeDocForChatResponseApi vector not ready', [
                    'vector_id' => $newVectorId,
                    'file_id' => $fileId,
                    'chat' => $this->chatId,
                    'vs' => $waitResult['vs'] ?? null,
                    'error' => $waitResult['error'] ?? null,
                ]);
                if ($isUrl && isset($tempPath) && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
                return false;
            }

            $chat->update([
                'openai_vector_id' => $newVectorId,
                'openai_file_id'   => $fileId,
                'reference_url'    => $this->files[0],
            ]);

            if (! empty($oldVectorId) && $oldVectorId !== $newVectorId) {
                $deleted = $fileSearchService->deleteVectorStore($oldVectorId);
                Log::info('storeDocForChatResponseApi deleted old vector', [
                    'old_vector' => $oldVectorId,
                    'deleted' => $deleted,
                ]);
            }

            if ($isUrl && isset($tempPath) && file_exists($tempPath)) {
                @unlink($tempPath);
            }

            return true;
        } catch (Throwable $e) {
            Log::error('AIFileChatService error', [
                'chat_id' => $this->chatId,
                'error'   => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function writeRemoteBodyToTempFile($response, string $body, string $url): string
    {
        $ext = strtolower((string) pathinfo((string) $this->displayFileName, PATHINFO_EXTENSION));
        if ($ext === '' || strlen($ext) > 10) {
            $ext = $this->inferExtensionFromDownload($response, $body, $url);
        }

        $path = sys_get_temp_dir() . '/' . 'pyxa_upload_' . uniqid() . ($ext !== '' ? '.' . $ext : '');

        if (file_put_contents($path, $body) === false) {
            throw new \RuntimeException('Failed to write downloaded file to temp path');
        }

        return $path;
    }

    private function inferExtensionFromDownload($response, string $body, string $url): string
    {
        $ct = strtolower((string) $response->header('Content-Type'));
        if (str_contains($ct, 'text/plain')) {
            return 'txt';
        }
        if (str_contains($ct, 'text/x-c++')) {
            return 'cpp';
        }
        if (str_contains($ct, 'text/x-chdr')) {
            return 'h';
        }
        if ($ct === 'text/x-c' || str_starts_with($ct, 'text/x-c;')) {
            $fromName = strtolower((string) pathinfo((string) $this->displayFileName, PATHINFO_EXTENSION));

            return in_array($fromName, ['h', 'hpp', 'hxx'], true) ? $fromName : 'c';
        }
        if (str_contains($ct, 'application/pdf') || str_contains($ct, '/pdf')) {
            return 'pdf';
        }
        if (str_contains($ct, 'csv')) {
            return 'csv';
        }
        if (str_contains($ct, 'wordprocessingml')) {
            return 'docx';
        }
        if (str_contains($ct, 'msword')) {
            return 'doc';
        }
        if (str_contains($ct, 'spreadsheetml')) {
            return 'xlsx';
        }

        $urlPath = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $fromUrl = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));
        if ($fromUrl !== '' && strlen($fromUrl) <= 10 && preg_match('/^[a-z0-9]+$/', $fromUrl)) {
            return $fromUrl;
        }

        if ($body !== '') {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer(substr($body, 0, min(8192, strlen($body))));
            if ($mime === 'text/plain' || $mime === 'text/x-readme') {
                return 'txt';
            }
            if ($mime === 'application/pdf') {
                return 'pdf';
            }
            if (is_string($mime) && str_starts_with($mime, 'text/')) {
                return 'txt';
            }
        }

        return 'bin';
    }

    private function waitForVectorReady(FileSearchService $svc, string $vectorId, int $maxSeconds = 120, float $initialDelay = 0.5): array
    {
        $start = microtime(true);
        $delay = $initialDelay;
        $maxDelay = 5.0;

        while (true) {
            try {
                $vs = $svc->checkVectorStoreStatus($vectorId);
            } catch (\Throwable $e) {
                Log::warning('waitForVectorReady check failed', ['vector_id' => $vectorId, 'err' => $e->getMessage()]);
                $vs = null;
            }

            $vsArr = ! empty($vs) ? json_decode(json_encode($vs), true) : null;
            $status = $vs?->status ?? $vsArr['status'] ?? null;
            $fc = $vsArr['file_counts'] ?? null;
            $lastError = $vsArr['lastError'] ?? $vsArr['last_error'] ?? null;

            if (! empty($lastError)) {
                return ['ready' => false, 'vs' => $vsArr, 'error' => $lastError];
            }

            if ($vs !== null && $svc->isVectorStoreReadyForFileSearch($vs)) {
                return ['ready' => true, 'vs' => $vsArr, 'error' => null];
            }

            if ((microtime(true) - $start) >= $maxSeconds) {
                return [
                    'ready' => false,
                    'vs' => $vsArr,
                    'error' => 'timeout',
                    'status' => $status,
                    'file_counts' => $fc,
                ];
            }

            usleep((int) ($delay * 1_000_000));
            $delay = min($delay * 2, $maxDelay);
        }
    }
}
