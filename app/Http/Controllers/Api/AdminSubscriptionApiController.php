<?php

namespace App\Http\Controllers\Api;

use App\Actions\CreateActivity;
use App\Enums\Plan\FrequencyEnum;
use App\Enums\Plan\TypeEnum;
use App\Http\Controllers\Controller;
use App\Models\ParentCreditLog;
use App\Models\Currency;
use App\Models\Gateways;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserOrder;
use App\Extensions\AiVideoPro\System\Models\UserFall;
use App\Services\GatewaySelector;
use App\Services\Payment\Enums\PaymentGatewayEnum;
use App\Services\Payment\Factories\GatewayFactory;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Cashier\Subscription as CashierSubscription;

class AdminSubscriptionApiController extends Controller
{
    public function switchSubscriptionPlanByEmail(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'plan_id'  => ['required', 'integer', 'exists:plans,id'],
            'video_credit' => ['nullable', 'integer', 'min:0'],
            'api_key'  => ['nullable', 'string'],
        ]);

        $expectedKey = env('ADMIN_SUBSCRIPTION_API_KEY');
        if (! empty($expectedKey) && $request->input('api_key') !== $expectedKey) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $request->string('email')->toString())->first();
        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        /** @var Plan $plan */
        $plan = Plan::query()->findOrFail((int) $request->input('plan_id'));

        if ($plan->type !== TypeEnum::SUBSCRIPTION->value) {
            return response()->json(['message' => 'plan_id must be a subscription plan.'], 422);
        }

        $previous = getCurrentActiveSubscription($user->id) ?? getCurrentActiveSubscriptionYokkasa($user->id);
        $previousGateway = null;
        if ($previous) {
            $previousGateway = $previous->paid_with ?? 'yokassa';
        }

        $cancelled = false;
        if ($previousGateway) {
            try {
                $msg = 'Could not cancel subscription. Please try again. If this error occures again, please update and migrate.';
                if (PaymentGatewayEnum::isRefactored($previousGateway)) {
                    GatewayFactory::make(PaymentGatewayEnum::tryFrom($previousGateway))->subscribeCancel($user, $msg);
                } else {
                    GatewaySelector::selectGateway($previousGateway, $msg)::subscribeCancel($user);
                }
                $cancelled = true;
            } catch (Exception $e) {
                return response()->json([
                    'message' => 'Failed to cancel previous subscription.',
                    'error'   => Str::before($e->getMessage(), ':'),
                ], 412);
            }
        }

        try {
            DB::beginTransaction();

            $gatewayCode = 'freeservice';
            $tax = 0.0;
            $taxRate = 0.0;
            $status = 'free_approved';
            $total = (float) $plan->price;
            $videoCreditToAdd = (int) $request->input('video_credit', 0);

            $gateway = Gateways::query()->where('is_active', 1)->first();
            $settings = Setting::getCache();

            if ($gateway) {
                $tax = (float) taxToVal($plan->price, $gateway->tax);
                $taxRate = (float) $gateway->tax;
                $total += $tax;
                $gatewayCode = $gateway->code;
                $status = $gatewayCode . '_approved';
            }

            // Create subscription row (same as admin UI assign-plan).
            $subscription = new CashierSubscription;
            $subscription->user_id = $user->id;
            $subscription->name = $plan->name;
            $subscription->stripe_id = 'API-' . strtoupper(Str::random(13));
            $subscription->stripe_status = $status;
            $subscription->stripe_price = 'Not Needed';
            $subscription->quantity = 1;
            $subscription->trial_ends_at = null;
            $subscription->ends_at = match ($plan->frequency) {
                FrequencyEnum::MONTHLY->value, FrequencyEnum::LIFETIME_MONTHLY->value => Carbon::now()->addMonths(1),
                FrequencyEnum::YEARLY->value, FrequencyEnum::LIFETIME_YEARLY->value => Carbon::now()->addYears(1),
                default => Carbon::now()->addYears(1),
            };
            $subscription->auto_renewal = 1;
            $subscription->plan_id = $plan->id;
            $subscription->paid_with = $gatewayCode;
            $subscription->tax_rate = $taxRate;
            $subscription->tax_value = $tax;
            $subscription->total_amount = $total;
            $subscription->save();

            // Save order row (same as admin UI assign-plan).
            $order = new UserOrder;
            $order->order_id = $subscription->stripe_id;
            $order->plan_id = $plan->id;
            $order->user_id = $user->id;
            $order->payment_type = $gatewayCode;
            $order->price = $total;
            $order->affiliate_earnings = ($total * (float) ($settings?->affiliate_commission_percentage ?? 0)) / 100;
            $order->status = 'Success';
            $order->country = $user->country ?? 'Unknown';
            $order->tax_rate = $taxRate;
            $order->tax_value = $tax;
            $order->save();

            $lastVideoAddOnCreditsAfter = (int) (
                ParentCreditLog::query()
                    ->where('user_id', $user->id)
                    ->where('type', 'video')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->value('credits_after') ?? 0
            );

            // user total video credits = last add-on credits after + new plan credits - total used credits
            $totalUsedCredits = UserFall::getTotalCreditUsedByUserId((int) $user->id);
            $newVideoCredits = max(0, ($lastVideoAddOnCreditsAfter + $videoCreditToAdd) - $totalUsedCredits);

            $user->video_credits = $newVideoCredits;
            $user->save();

            // Apply credits (same trait used by PaymentProcessController).
            // We call through PaymentProcessController to avoid duplicating credit logic wiring.
            \App\Http\Controllers\Finance\PaymentProcessController::creditIncreaseSubscribePlan($user, $plan);
            CreateActivity::for($user, __('Subscribed to'), $plan->name . ' ' . __('Plan'), null);

            DB::commit();

            $currencyCode = null;
            if ($gateway?->currency) {
                $currencyCode = Currency::query()->find($gateway->currency)?->code;
            }
            if (! $currencyCode) {
                $currencyCode = Currency::cacheFromSetting(Setting::getCache()?->default_currency)?->code;
            }

            return response()->json([
                'message' => 'Subscription updated successfully.',
                'user'    => [
                    'id'    => $user->id,
                    'email' => $user->email,
                    'video_credits' => (int) ($user->video_credits ?? 0),
                ],
                'previous' => [
                    'exists'     => (bool) $previousGateway,
                    'cancelled'  => $cancelled,
                    'gateway'    => $previousGateway,
                    'record_id'  => $previous?->id,
                ],
                'new' => [
                    'subscription_id' => $subscription->id,
                    'plan_id'         => $plan->id,
                    'plan_name'       => $plan->name,
                    'paid_with'       => $gatewayCode,
                    'currency'        => $currencyCode,
                    'total_amount'    => $total,
                    'ends_at'         => optional($subscription->ends_at)->toDateTimeString(),
                ],
                'video_credit' => [
                    'added_from_plan' => $videoCreditToAdd,
                    'last_add_on_credits_after' => $lastVideoAddOnCreditsAfter,
                    'total_used' => $totalUsedCredits,
                    'new_total' => (int) ($user->video_credits ?? 0),
                ],
            ], 200);
        } catch (Exception $e) {
            DB::rollBack();

            return response()->json([
                'message' => 'Failed to assign new subscription.',
                'error'   => Str::before($e->getMessage(), ':'),
            ], 500);
        }
    }
}

