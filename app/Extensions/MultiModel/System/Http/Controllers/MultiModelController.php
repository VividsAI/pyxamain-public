<?php

namespace App\Extensions\MultiModel\System\Http\Controllers;

use App\Extensions\MultiModel\System\Services\MultiModelCreditService;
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

        $sharedUuid = (string) $message->shared_uuid;

        MultiModelCreditService::chargeAcceptedResponse($message, Auth::user());

        $siblingMessage = UserOpenaiChatMessage::query()
            ->where('user_id', $message->user_id)
            ->where('user_openai_chat_id', $message->user_openai_chat_id)
            ->where('shared_uuid', $sharedUuid)
            ->where('id', '!=', $message->id)
            ->first();

        $deletedMessageIds = $siblingMessage ? [$siblingMessage->id] : [];
        $deletedMessagesLog = json_encode([
            'action'              => 'multimodel_response_rejected',
            'shared_uuid'         => $sharedUuid,
            'accepted_message_id' => $message->id,
            'accepted_at'         => now()->toIso8601String(),
        ]);

        // Max two-model flow: there can only be one sibling response.
        $deletedCount = 0;
        if ($siblingMessage) {
            $siblingMessage->shared_uuid_log = $deletedMessagesLog;
            $siblingMessage->save();
            $deletedCount = (int) $siblingMessage->delete();
        }

        $message->shared_uuid_log = json_encode([
            'action'               => 'multimodel_response_accepted',
            'shared_uuid'          => $sharedUuid,
            'deleted_message_ids'  => $deletedMessageIds,
            'deleted_sibling_count'=> $deletedCount,
            'accepted_at'          => now()->toIso8601String(),
        ]);
        $message->shared_uuid = null;
        $message->save();

        return response()->json([
            'success' => true,
            'deleted' => $deletedCount,
        ]);
    }
}
