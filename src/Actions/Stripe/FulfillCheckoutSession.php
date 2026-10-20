<?php

namespace Devdojo\Billing\Actions\Stripe;

use Devdojo\Billing\Events\SubscriptionCreated;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Illuminate\Support\Facades\Cache;
use Stripe\StripeClient;

/**
 * Turn a completed Stripe Checkout Session into a local subscription.
 *
 * This is the single fulfillment path, invoked from BOTH directions so a
 * purchase never depends on one delivery mechanism alone:
 *  - the Stripe webhook (checkout.session.completed / async_payment_succeeded)
 *  - the success-page reconcile (success_url carries {CHECKOUT_SESSION_ID})
 *
 * Idempotency is durable, not a one-shot flag: the session is re-retrieved
 * from Stripe on every call and fulfillment is skipped when its subscription
 * already exists locally. A short atomic lock only serializes the race where
 * the webhook and the landing page arrive in the same instant.
 */
class FulfillCheckoutSession
{
    /**
     * @return Subscription|null The local subscription (existing or newly
     *                           created), or null when the session is unpaid
     *                           (async payment still processing) or unknown.
     */
    public function __invoke(string $sessionId): ?Subscription
    {
        $lock = Cache::lock('stripe-checkout-fulfill:'.$sessionId, 15);

        return $lock->block(10, function () use ($sessionId) {
            // Retrieve the session fresh from Stripe — the API is the source
            // of truth for whether the payment actually went through.
            $session = app(StripeClient::class)->checkout->sessions->retrieve($sessionId);

            if (! $session || $session->payment_status == 'unpaid') {
                return null;
            }

            $existing = Subscription::where('vendor_subscription_id', $session->subscription)->first();
            if ($existing) {
                return $existing;
            }

            $userClass = Config::userModel();
            $user = $userClass::find($session->metadata->billable_id);

            $plan = Plan::find($session->metadata->plan_id);

            // Hosts without a Spatie-compatible role API still get the
            // subscription row; role sync is best-effort.
            if ($user && $plan && method_exists($user, 'syncRoles')) {
                $user->syncRoles([]);
                $user->assignRole($plan->role->name);
            }

            $subscription = Subscription::create([
                'billable_type' => $session->metadata->billable_type,
                'billable_id' => $session->metadata->billable_id,
                'plan_id' => $session->metadata->plan_id,
                'vendor_slug' => 'stripe',
                'vendor_customer_id' => $session->customer,
                'vendor_subscription_id' => $session->subscription,
                'cycle' => $session->metadata->billing_cycle,
                'status' => 'active',
                'seats' => 1,
            ]);

            if ($user && method_exists($user, 'clearUserCache')) {
                $user->clearUserCache();
            }

            // Fired once per new subscription (existing ones returned above);
            // listeners must never be able to fail the fulfilment itself.
            try {
                SubscriptionCreated::dispatch($subscription, $plan, $user);
            } catch (\Throwable $e) {
                report($e);
            }

            return $subscription;
        });
    }
}
