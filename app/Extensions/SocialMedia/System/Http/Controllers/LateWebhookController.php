<?php

declare(strict_types=1);

namespace App\Extensions\SocialMedia\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\SyncLatePostStatusJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LateWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $event = (string) ($request->input('event') ?? 'post.published');
        $latePostId = $request->input('post.id') ?? $request->input('post._id');

        if ($latePostId) {
            $publishedAt = $request->input('post.publishedAt')
                ?? $request->input('post.scheduledFor')
                ?? $request->input('timestamp');

            SyncLatePostStatusJob::dispatch(
                (string) $latePostId,
                $event,
                $publishedAt ? (string) $publishedAt : null,
                $request->all()
            )->onQueue('publishing');
        }

        return response()->json(['status' => 'success']);
    }
}
