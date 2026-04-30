<?php

namespace App\Extensions\Midjourney\System\Http\Controllers;

use App\Extensions\Midjourney\System\Services\PiAPIService;
use App\Http\Controllers\Controller;
use App\Models\UserOpenai;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidjourneyCheckStatusController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = UserOpenai::query()
            ->where('status', 'IN_QUEUE')
            ->where('response', 'PI')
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
    public static function updateImages(): void
    {
        // Limit to 50 tasks per run to prevent server overload
        // Also exclude tasks older than 24 hours (likely expired)
        $tasks = UserOpenai::query()
            ->where('response', 'PI')
            ->where('status', 'IN_QUEUE')
            ->whereNotNull('request_id')
            ->where('created_at', '>=', now()->subHours(24)) // Only check tasks less than 24 hours old
            ->limit(50)
            ->get();

        if ($tasks->isEmpty()) {
            return;
        }

        $tasks->each(function ($item) {
            try {
                $result = PiAPIService::check($item->request_id);

                // Handle invalid/expired tasks (400/404 errors) - mark as failed silently
                if (is_array($result) && isset($result['error'])) {
                    if (in_array($result['error'], ['INVALID_TASK', 'TASK_NOT_FOUND'])) {
                        // Mark as failed to stop checking - no logging needed for expected errors
                        $item->update([
                            'status'   => 'FAILED',
                            'fail_msg' => $result['error'],
                        ]);
                        return;
                    }
                }

                // Handle empty/null results (still processing or connection error)
                if (empty($result) || !is_array($result) || isset($result['error'])) {
                    return;
                }

                // Process successful results
                $first = true;
                foreach ($result as $output) {
                    if (is_string($output)) {
                        try {
                            $image = PiAPIService::downloadImageToStorage($output);

                            if ($image && $image !== 'error') {
                                if ($first) {
                                    $item->update([
                                        'output' => $image,
                                        'status' => 'COMPLETED',
                                    ]);
                                    $first = false;
                                } else {
                                    $newItem = $item->replicate();
                                    $newItem->output = $image;
                                    $newItem->status = 'COMPLETED';
                                    $newItem->save();
                                }
                            }
                        } catch (\Exception $e) {
                            Log::warning('Failed to download Midjourney image', [
                                'user_openai_id' => $item->id,
                                'output_url' => $output,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }
            } catch (\Exception $e) {
                // Only log unexpected errors
                Log::warning('Failed to check Midjourney status', [
                    'user_openai_id' => $item->id,
                    'request_id' => $item->request_id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
