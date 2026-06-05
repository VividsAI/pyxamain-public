<?php

declare(strict_types=1);

namespace App\Extensions\MultiModel\System\Services;

use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity as EntityFacade;
use App\Helpers\Classes\MarketplaceHelper;
use App\Models\Usage;
use App\Models\User;
use App\Models\UserOpenaiChat;
use App\Models\UserOpenaiChatMessage;
use Illuminate\Support\Facades\Auth;
use Throwable;

class MultiModelCreditService
{
    /**
     * Parallel multi-model streams bill when the stream completes via chargeStreamResponse.
     * Council sub-requests defer here; ModelCouncilService bills on summary (or sync council stream).
     */
    public static function shouldDeferCreditCharge(UserOpenaiChatMessage $message): bool
    {
        if (request()?->boolean('council_sub_request')) {
            return true;
        }

        if (request()?->has('council_model_slugs')) {
            return true;
        }

        $templateType = (string) request()?->input('template_type', '');

        if (in_array($templateType, ['chatPro-council', 'chatPro-council-summary'], true)) {
            return true;
        }

        return false;
    }

    public static function isMultiModelCompareMessage(UserOpenaiChatMessage $message): bool
    {
        if (! MarketplaceHelper::isRegistered('multi-model')) {
            return false;
        }

        if (! (bool) setting('ai_chat_pro_multi_model_feature', '1')) {
            return false;
        }

        return ! empty($message->shared_uuid);
    }

    /**
     * Deduct credits from the model pool that produced this streamed response.
     */
    public static function chargeStreamResponse(UserOpenaiChatMessage $message, string $responseText, ?User $user = null): int
    {
        $responseText = trim(strip_tags($responseText));
        if ($responseText === '') {
            return 0;
        }

        $modelSlug = trim((string) ($message->model_slug ?? ''));
        if ($modelSlug === '') {
            return 0;
        }

        $user ??= ($message->user_id ? User::query()->find($message->user_id) : null);
        $user ??= Auth::user();
        if (! $user) {
            return 0;
        }

        try {
            $driver = EntityFacade::driver(EntityEnum::fromSlug($modelSlug))->forUser($user);
            $driver->input($responseText)->calculateCredit();
            $driver->decreaseCredit();
            Usage::getSingle()->updateWordCounts((int) max(1, round($driver->calculate())));

            $chargedCredits = (int) ceil(max(1, $driver->getCalculatedInputCredit()));

            $chat = UserOpenaiChat::query()->find($message->user_openai_chat_id);
            if ($chat) {
                $chat->total_credits += $chargedCredits;
                $chat->save();
            }

            return $chargedCredits;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Accepting a preferred response only updates chat history; credits were already charged per model on stream end.
     */
    public static function chargeAcceptedResponse(UserOpenaiChatMessage $message, ?User $user = null): int
    {
        return 0;
    }
}
