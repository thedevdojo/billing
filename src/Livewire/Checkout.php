<?php

namespace Devdojo\Billing\Livewire;

use Devdojo\Billing\Jobs\ResolvePaddleSubscriptionId;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\On;
use Livewire\Component;
use Stripe\StripeClient;

class Checkout extends Component
{
    public $billing_cycle_available = 'month'; // month, year, or both;

    public $billing_cycle_selected = 'month';

    public $billing_provider;

    public $paddle_url;

    public $change = false;

    public $userSubscription = null;

    public $userPlan = null;

    public function mount()
    {
        $this->billing_provider = Config::billingProvider();
        $this->paddle_url = (Config::paddle('env') == 'sandbox') ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';
        $this->updateCycleBasedOnPlans();

        // Existing subscribers see their plan marked and change plans through
        // the portal (Stripe) or the switch modal (Paddle) instead of a fresh
        // checkout, so the view always needs their subscription in hand.
        if ($this->change || auth()->user()?->subscriber()) {
            $this->userSubscription = auth()->user()->latestSubscription();
            $this->userPlan = $this->userSubscription?->plan;

            $cycle = $this->userSubscription?->cycle;
            if ($cycle && in_array($this->billing_cycle_available, ['both', $cycle])) {
                $this->billing_cycle_selected = $cycle;
            }
        }
    }

    public function redirectToStripeCheckout(Plan $plan)
    {
        // An active subscriber changes plans through the customer portal so
        // Stripe prorates the switch — a second Checkout session would stack
        // a second subscription on the same customer.
        if (auth()->user()->subscriber()) {
            return redirect()->route('stripe.portal', ['plan' => $plan->id, 'cycle' => $this->billing_cycle_selected]);
        }

        if (blank(Config::stripe('secret_key'))) {
            $this->notify('Billing is not configured yet — add your Stripe keys to check out.', 'danger');

            return;
        }

        $price_id = $this->billing_cycle_selected == 'month' ? $plan->monthly_price_id : $plan->yearly_price_id ?? null;

        if (blank($price_id)) {
            $this->notify('This plan is not available for checkout yet.', 'danger');

            return;
        }

        $stripe = app(StripeClient::class);

        $checkout_session = $stripe->checkout->sessions->create([
            'line_items' => [[
                'price' => $price_id,
                'quantity' => 1,
            ]],
            'metadata' => [
                'billable_type' => 'user',
                'billable_id' => auth()->user()->id,
                'plan_id' => $plan->id,
                'billing_cycle' => $this->billing_cycle_selected,
            ],
            'mode' => 'subscription',
            // Prefill the customer's email and let them apply promo codes —
            // the small things that make hosted checkout feel first-party.
            'customer_email' => auth()->user()->email,
            'client_reference_id' => (string) auth()->user()->id,
            'allow_promotion_codes' => true,
            // {CHECKOUT_SESSION_ID} is substituted by Stripe — the success
            // page uses it to reconcile fulfillment directly against the
            // API, so activation doesn't hinge on webhook delivery alone.
            'success_url' => url(config('devdojo.billing.settings.checkout_success_path', 'subscription/welcome')).'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => url('billing/checkout'),
        ]);

        return redirect()->to($checkout_session->url);
    }

    public function updateCycleBasedOnPlans()
    {
        $plans = Plan::where('active', 1)->get();
        $hasMonthly = false;
        $hasYearly = false;
        foreach ($plans as $plan) {
            // A cycle counts when it's sellable (has a vendor price id) OR
            // merely displayable (has a price) — a priced plan awaiting its
            // Stripe ids should still show both views.
            if (! empty($plan->monthly_price_id) || (is_numeric($plan->monthly_price) && $plan->monthly_price > 0)) {
                $hasMonthly = true;
            }
            if (! empty($plan->yearly_price_id) || (is_numeric($plan->yearly_price) && $plan->yearly_price > 0)) {
                $hasYearly = true;
            }
        }
        if ($hasMonthly && $hasYearly) {
            $this->billing_cycle_available = 'both';
        } elseif ($hasMonthly) {
            $this->billing_cycle_available = 'month';
        } elseif ($hasYearly) {
            $this->billing_cycle_available = 'year';
            $this->billing_cycle_selected = 'year';
        }
    }

    #[On('savePaddleSubscription')]
    public function savePaddleSubscription($transactionId)
    {
        if ($this->billing_provider !== 'paddle') {
            $this->notify('Subscription changes are managed in the billing portal.', 'danger');

            return;
        }

        // The subscription row is already active (verifyPaddleTransaction);
        // only Paddle's subscription id may still be missing. Backfill it on
        // the queue with backoff instead of blocking this request on
        // repeated Paddle polls.
        ResolvePaddleSubscriptionId::dispatch($transactionId);

        return redirect()->to('/subscription/welcome');
    }

    #[On('verifyPaddleTransaction')]
    public function verifyPaddleTransaction($transactionId)
    {
        // #[On] listeners are client-dispatchable: under any non-Paddle
        // provider this must never look up a transaction and grant a
        // subscription/role from it.
        if ($this->billing_provider !== 'paddle') {
            $this->notify('Subscription changes are managed in the billing portal.', 'danger');

            return;
        }

        $transaction = null;

        $response = Http::withToken(Config::paddle('api_key'))->get($this->paddle_url.'/transactions/'.$transactionId);

        if ($response->successful()) {
            $resBody = json_decode($response->body());
            if (isset($resBody->data->status) && ($resBody->data->status == 'paid' || $resBody->data->status == 'completed' || $resBody->data->status == 'ready')) {
                $transaction = $resBody->data;
            }
        }

        if ($transaction) {
            // Proceed with processing the transaction
            if ($this->billing_cycle_selected == 'month') {
                $plan = Plan::where('monthly_price_id', $transaction->items[0]->price->id)->first();
            } else {
                $plan = Plan::where('yearly_price_id', $transaction->items[0]->price->id)->first();
            }

            if (! isset($plan->id)) {
                $this->js('Paddle.Checkout.close()');
                $this->notify('Plan Price ID not found. Something went wrong during the checkout process');

                return;
            }

            if (method_exists(auth()->user(), 'syncRoles')) {
                auth()->user()->syncRoles([]);
                auth()->user()->assignRole($plan->role->name);
            }

            Subscription::create([
                'billable_type' => 'user',
                'billable_id' => auth()->user()->id,
                'plan_id' => $plan->id,
                'vendor_slug' => 'paddle',
                'vendor_transaction_id' => $transactionId,
                'vendor_customer_id' => $transaction->customer_id,
                'vendor_subscription_id' => $transaction->subscription_id,
                'cycle' => $this->billing_cycle_selected,
                'status' => 'active',
                'seats' => 1,
            ]);

            $this->js('savePaddleSubscription("'.$transactionId.'")');
        } else {
            $this->js('Paddle.Checkout.close()');
            $this->notify('Error processing the transaction. Please try again.', 'danger');
        }
    }

    /**
     * Filament is a soft dependency (only required for the bundled admin
     * resource) — notify through it when present, stay silent otherwise.
     */
    protected function notify(string $title, string $level = 'success'): void
    {
        if (! class_exists(Notification::class)) {
            return;
        }

        $notification = Notification::make()->title($title);
        $level === 'danger' ? $notification->danger() : $notification->success();
        $notification->send();
    }

    public function switchPlan(Plan $plan)
    {
        // Paddle-only: the button is hidden under Stripe, but a Livewire
        // method stays invokable on any mounted component — never let a
        // crafted request drive the Paddle API against a Stripe account.
        if ($this->billing_provider !== 'paddle') {
            $this->notify('Subscription changes are managed in the billing portal.', 'danger');

            return;
        }

        $subscription = auth()->user()->subscription;

        $price_id = ($this->billing_cycle_selected == 'month') ? $plan->monthly_price_id : $plan->yearly_price_id ?? null;

        if (blank($price_id)) {
            $this->notify('This plan is not available for the selected billing cycle.', 'danger');

            return;
        }

        $response = Http::withToken(Config::paddle('api_key'))->patch(
            $this->paddle_url.'/subscriptions/'.$subscription->vendor_subscription_id,
            [
                'items' => [
                    [
                        'price_id' => $price_id,
                        'quantity' => 1,
                    ],
                ],
                'proration_billing_mode' => 'prorated_immediately',
            ]
        );

        // A failed switch must not silently strand the user — surface it and
        // leave the local subscription untouched.
        if (! $response->successful()) {
            $this->notify('We could not switch your plan. Please try again or contact support.', 'danger');

            return;
        }

        $subscription->plan_id = $plan->id;
        $subscription->cycle = $this->billing_cycle_selected;
        $subscription->save();
        $subscription->user->switchPlans($plan);

        return redirect()->to('/settings/subscription')->with(['update' => true]);
    }

    public function render()
    {
        return view('billing::livewire.billing.checkout', [
            'plans' => Plan::getActivePlans(),
        ]);
    }
}
