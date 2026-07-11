<?php

namespace Devdojo\Billing\Http\Controllers\Webhooks;

use Carbon\Carbon;
use Devdojo\Billing\Http\Controllers\Controller;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaddleWebhook extends Controller
{
    public $paddle_url;

    public function handler(Request $request): JsonResponse
    {
        $event = $request->get('event_type', null);

        switch ($event) {
            case 'subscription.canceled':
                $this->subscriptionCancelled($request);
                break;
            case 'subscription.updated':
                $this->subscriptionUpdated($request);
                break;
            default:
                break;
        }

        return response()->json(['message' => 'Webhook handled successfully'], 200);
    }

    protected function subscriptionCancelled(Request $request): void
    {
        $subscriptionId = $request->input('data.id');

        if (is_null($subscriptionId)) {
            Log::warning('Subscription ID missing in subscriptionCancelled webhook.');

            return;
        }

        $subscription = Subscription::where('vendor_subscription_id', $subscriptionId)->where('status', 'active')->first();

        // Paddle retries webhooks and may replay a cancellation we've already
        // processed (or reference a subscription this install never saw) —
        // acknowledge rather than fatal, or Paddle keeps retrying forever.
        if (is_null($subscription)) {
            Log::warning("Paddle subscription.canceled for unknown or inactive subscription [{$subscriptionId}].");

            return;
        }

        $subscription->cancel();
    }

    /**
     * Plan/price/cycle changes made in Paddle (their portal, their API, or
     * support tooling) flow back through subscription.updated. Anything the
     * payload doesn't clearly express is logged and ignored deliberately —
     * a webhook must never guess.
     */
    protected function subscriptionUpdated(Request $request): void
    {
        $subscriptionId = $request->input('data.id');

        if (is_null($subscriptionId)) {
            Log::warning('Subscription ID missing in subscriptionUpdated webhook.');

            return;
        }

        $subscription = Subscription::where('vendor_subscription_id', $subscriptionId)->first();

        if (is_null($subscription)) {
            Log::warning("Paddle subscription.updated for unknown subscription [{$subscriptionId}].");

            return;
        }

        // Re-plan from the first item's price id, matching either cycle column.
        $priceId = $request->input('data.items.0.price.id');

        if ($priceId) {
            $plan = Plan::where('monthly_price_id', $priceId)->orWhere('yearly_price_id', $priceId)->first();

            if ($plan) {
                $cycle = $plan->yearly_price_id === $priceId ? 'year' : 'month';

                if ((int) $subscription->plan_id !== (int) $plan->id || $subscription->cycle !== $cycle) {
                    $subscription->plan_id = $plan->id;
                    $subscription->cycle = $cycle;

                    if ($subscription->user && method_exists($subscription->user, 'switchPlans')) {
                        $subscription->user->switchPlans($plan);
                    }
                }
            } else {
                Log::warning("Paddle subscription.updated with unrecognized price [{$priceId}] for subscription [{$subscriptionId}] — plan left unchanged.");
            }
        }

        if ($nextBilledAt = $request->input('data.next_billed_at')) {
            $subscription->next_payment_at = Carbon::parse($nextBilledAt);
        }

        // A scheduled cancellation stamps when access ends; a scheduled
        // change being cleared (resumed) un-stamps it.
        $scheduledChange = $request->input('data.scheduled_change');

        if (($scheduledChange['action'] ?? null) === 'cancel') {
            $subscription->ends_at = Carbon::parse(
                $scheduledChange['effective_at'] ?? $request->input('data.current_billing_period.ends_at')
            );
        } elseif (array_key_exists('scheduled_change', $request->input('data', [])) && is_null($scheduledChange)) {
            $subscription->ends_at = null;
        }

        $subscription->save();

        if ($subscription->user && method_exists($subscription->user, 'clearUserCache')) {
            $subscription->user->clearUserCache();
        }
    }
}
