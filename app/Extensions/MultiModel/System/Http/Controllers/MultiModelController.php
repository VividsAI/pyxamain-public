<?php

namespace App\Extensions\MultiModel\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\UserOpenaiChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MultiModelController extends Controller
{
    public function acceptResponse(Request $request): JsonResponse
    {
        // Validate input
        $validated = $request->validate([
            'messageId' => 'required|integer|exists:user_openai_chat_messages,id',
        ]);

        // Retrieve the message (must belong to current user)
        $message = UserOpenaiChatMessage::query()
            ->whereKey($validated['messageId'])
            ->where('user_id', Auth::id())
            ->first();

        if (! $message) {
            return response()->json(['error' => 'Message not found'], 404);
        }

        // Safety: multi-model grouping relies on shared_uuid.
        // If it is null/empty, deleting "other messages" would be overly broad (IS NULL).
        if (empty($message->shared_uuid)) {
            return response()->json([
                'success' => false,
                'error'   => 'Cannot accept response: missing shared group id.',
            ], 422);
        }

        // Delete other messages with the same shared_uuid
        $deletedCount = UserOpenaiChatMessage::query()
            ->where('user_id', $message->user_id)
            ->where('user_openai_chat_id', $message->user_openai_chat_id)
            ->where('shared_uuid', $message->shared_uuid)
            ->where('id', '!=', $message->id)
            ->delete();

        $message->shared_uuid = null;
        $message->save();

        return response()->json([
            'success' => true,
            'deleted' => $deletedCount,
        ]);
    }
}
