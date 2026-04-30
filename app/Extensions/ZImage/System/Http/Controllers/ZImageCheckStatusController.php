<?php

namespace App\Extensions\ZImage\System\Http\Controllers;

use App\Extensions\ZImage\System\Services\ZImageService;
use App\Http\Controllers\Controller;
use App\Models\UserOpenai;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class ZImageCheckStatusController extends Controller
{
    public function __invoke(Request $request)
    {
        // Clean up old stuck tasks first (older than 48 hours)
        self::cleanupOldTasks();

        $data = UserOpenai::query()
            ->where('status', 'IN_QUEUE')
            ->where('response', 'ZI')
            ->get();

        if ($data->isEmpty()) {
            return response()->json([]);
        }

        self::updateImages();

        return response()->json([
            'data' => UserOpenai::query()
                ->whereIn('id', $data->pluck('id')->toArray())
                ->where('status', '<>', 'IN_QUEUE')
                ->get()
                ->map(function ($item) {
                    $item->setAttribute('imgId', 'img-' . $item->response . '-' . $item->id);
                    $item->setAttribute('payloadId', 'img-' . $item->response . '-' . $item->id . '-payload');
                    $item->setAttribute('img', ThumbImage($item->output));

                    return $item;
                }),
        ]);
    }

    /**
     * Mark old tasks that have been stuck in queue for more than 48 hours as FAILED
     */
    public static function cleanupOldTasks(): void
    {
        $count = UserOpenai::query()
            ->where('response', 'ZI')
            ->where('status', 'IN_QUEUE')
            ->where('created_at', '<', now()->subHours(48))
            ->update(['status' => 'FAILED']);

        if ($count > 0) {
            Log::info('Marked old Pyxal tasks as failed', [
                'count' => $count,
            ]);
        }
    }

    public static function updateImages(): void
    {
        // Limit to 50 tasks per run to prevent server overload
        $tasks = UserOpenai::query()
            ->where('response', 'ZI')
            ->where('status', 'IN_QUEUE')
            ->whereNotNull('request_id')
            ->limit(50)
            ->get();

        foreach ($tasks as $task) {
            try {
                $images = ZImageService::check($task->request_id);

                if ($images === null) {
                    // Task still processing or connection error, skip
                    continue;
                }

                if (isset($images['error'])) {
                    // Task failed or invalid
                    $task->update(['status' => 'FAILED', 'fail_msg' => is_string($images['error']) ? $images['error'] : null]);
                    continue;
                }

                // Check if task is completed (Kie AI format)
                if (isset($images['state']) && $images['state'] === 'success' && isset($images['image']['url'])) {
                    // Task completed, download image
                    $imageUrl = $images['image']['url'];
                    $downloadedImage = ZImageService::downloadImageToStorage($imageUrl);

                    if ($downloadedImage) {
                        $task->update([
                            'output'  => $downloadedImage,
                            'status'  => 'COMPLETED',
                            'payload' => array_merge($task->payload ?? [], [
                                'model' => 'pyxal',
                            ]),
                        ]);
                    }
                } elseif (isset($images['state']) && $images['state'] === 'failed') {
                    // Task failed (state is already normalized to 'failed' by ZImageService::check)
                    $task->update(['status' => 'FAILED', 'fail_msg' => $images['errorMsg'] ?? null]);
                }
            } catch (\Exception $e) {
                Log::error('Error updating Pyxal task', [
                    'task_id' => $task->id,
                    'request_id' => $task->request_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

