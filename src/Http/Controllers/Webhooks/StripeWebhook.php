<?php

namespace Devdojo\Billing\Http\Controllers\Webhooks;

use Carbon\Carbon;
use Devdojo\Billing\Actions\Stripe\FulfillCheckoutSession;
use Devdojo\Billing\Http\Controllers\Controller;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class StripeWebhook extends Controller
{
    public function handler(Request $request)
    {
        $payload = $request->getContent();

        $sig_header = $request->server('HTTP_STRIPE_SIGNATURE');
        $event = null;

        try {
            $event = Webhook::constructEvent(
                $payload,
                $sig_header,
                Config::stripe('webhook_secret')
            );
        } catch (UnexpectedValueException $e) {
            return response('Invalid payload', 400);
        } catch (SignatureVerificationException $e) {
            return response('Invalid signature', 400);
        }

        if ($event->type == 'checkout.session.completed'
            || $event->type == 'checkout.session.async_payment_succeeded') {
            $this->fulfill_checkout($event->data->object->id, $event);
        }

        // This event occurs when someone updates information in their customer portal.
        // This could be cancelling a subscription or it could be changing their plan.
        if ($event->type == 'customer.subscription.updated') {
            $stripeSubscription = $event->data->object;

            $subscription = Subscription::where('vendor_subscription_id', $stripeSubscription->id)->first();
            if (isset($subscription)) {
                // Interval should be 'year' or 'month'
                $subscriptionCycle = $stripeSubscription->plan->interval;
                $plan_price_column = ($subscriptionCycle == 'year') ? 'yearly_price_id' : 'monthly_price_id';
                $updatedPlan = Plan::where($plan_price_column, $stripeSubscription->plan->id)->first();

                // A price that no longer maps to a plan row (a retired or
                // repriced price point — subscribers keep billing at the
                // price they signed up on) must not break the update: keep
                // the subscriber on their current plan and still honor the
                // cancel/renew state below.
                if ($updatedPlan) {
                    $subscription->user->switchPlans($updatedPlan);

                    $subscription->cycle = $subscriptionCycle;
                    $subscription->plan_id = $updatedPlan->id;
                }

                // this would be true if the user decides to cancel their subscription
                if (is_null($stripeSubscription->cancel_at)) {
                    $subscription->ends_at = null;
                } else {
                    $subscription->ends_at = Carbon::createFromTimestamp($stripeSubscription->cancel_at)->toDateTimeString();
                }

                $subscription->save();
                $subscription->user->clearUserCache();
            }
        }

        // Status docs here: https://docs.stripe.com/api/events/types#event_types-customer.subscription.deleted
        if ($event->type == 'customer.subscription.deleted') {
            $stripeSubscription = $event->data->object;

            $subscription = Subscription::where('vendor_subscription_id', $stripeSubscription->id)->first();
            if (isset($subscription)) {
                $subscription->cancel();
                $subscription->user->clearUserCache();
            }
        }

        return response('Webhook handled', 200);
    }

    public function fulfill_checkout($session_id, $event): void
    {
        // The shared fulfillment action — the same code path the success
        // page's reconcile uses, so webhook delivery is a redundancy, not
        // a single point of failure.
        app(FulfillCheckoutSession::class)($session_id);
    }
}
