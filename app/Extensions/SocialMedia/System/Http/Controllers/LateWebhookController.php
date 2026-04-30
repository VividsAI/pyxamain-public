<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\SyncLatePostStatusJob;
use App\Extensions\SocialMedia\System\Models\SocialMediaPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LateWebhookController extends Controller
{
    /**
     * Handle webhook from Late when a post status changes.
     * Dispatches SyncLatePostStatusJob and returns status success.
     */
    public function __invoke(Request $request): JsonResponse
    {
        // Late sends: { "event": "post.published", "post": { "id": "abc123", ... }, "timestamp": "..." }
        $latePostId = $request->input('post.id');

        if($latePostId){
            $publishedAt = $request->input('post.scheduledFor');
            SyncLatePostStatusJob::dispatch($latePostId, $publishedAt)->onQueue('publishing');

        }

        return response()->json(['status' => 'success']);
    }
}
