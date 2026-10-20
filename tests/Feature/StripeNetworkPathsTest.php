<?php

use Devdojo\Billing\Actions\Stripe\FulfillCheckoutSession;
use Devdojo\Billing\Events\SubscriptionCreated;
use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Devdojo\Billing\Tests\Support\FakeStripeClient;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Role;
use Stripe\StripeClient;

beforeEach(function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'stripe',
        'devdojo.billing.keys.stripe.secret_key' => 'sk_test_fake',
        'devdojo.billing.keys.stripe.webhook_secret' => 'whsec_test',
    ]);

    // The billing views lean on Filament's modal, a soft dependency only
    // present in a host app — a stub keeps the components renderable here.
    Blade::anonymousComponentPath(__DIR__.'/../stubs/filament', 'filament');

    foreach (['registered', 'pro', 'premium'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);
    $this->user->assignRole('registered');

    $this->pro = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'price_pro_month',
        'yearly_price' => '100', 'yearly_price_id' => 'price_pro_year',
        'active' => true, 'role_id' => Role::where('name', 'pro')->first()->id,
    ]);

    $this->stripe = new FakeStripeClient;
    app()->instance(StripeClient::class, $this->stripe);
});

/** Sign a payload the way Stripe does so Webhook::constructEvent accepts it. */
function stripeSignedHeaders(string $payload): array
{
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

    return ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'];
}

function postStripeWebhook($test, array $event)
{
    $payload = json_encode($event);

    return $test->call('POST', '/webhook/stripe', [], [], [], stripeSignedHeaders($payload), $payload);
}

test('checkout creates a stripe session with the plan price and metadata, then redirects', function () {
    $this->actingAs($this->user);

    // Bare instance — the checkout view depends on host-app components
    // (the package's own testing convention).
    $component = new Checkout;
    $component->billing_cycle_selected = 'month';

    $redirect = $component->redirectToStripeCheckout($this->pro);

    expect($redirect->getTargetUrl())->toBe('https://checkout.stripe.test/session/cs_123');

    $params = $this->stripe->callParams('checkout.sessions', 'create');

    expect($params['line_items'][0]['price'])->toBe('price_pro_month')
        ->and($params['mode'])->toBe('subscription')
        ->and($params['metadata']['billable_id'])->toBe($this->user->id)
        ->and($params['metadata']['plan_id'])->toBe($this->pro->id)
        ->and($params['metadata']['billing_cycle'])->toBe('month')
        // The success page reconciles fulfillment straight from this id, so
        // activation never hinges on webhook delivery alone.
        ->and($params['success_url'])->toContain('?session_id={CHECKOUT_SESSION_ID}');
});

test('checkout.session.completed fulfills the checkout: subscription row + role', function () {
    Event::fake([SubscriptionCreated::class]);

    $this->stripe->sessionToRetrieve = (object) [
        'payment_status' => 'paid',
        'subscription' => 'sub_stripe_123',
        'customer' => 'cus_123',
        'metadata' => (object) [
            'billable_id' => $this->user->id,
            'billable_type' => 'user',
            'plan_id' => $this->pro->id,
            'billing_cycle' => 'month',
        ],
    ];

    postStripeWebhook($this, [
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => ['object' => ['id' => 'cs_123', 'object' => 'checkout.session']],
    ])->assertOk();

    $subscription = Subscription::where('vendor_subscription_id', 'sub_stripe_123')->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->status)->toBe('active')
        ->and($subscription->vendor_slug)->toBe('stripe')
        ->and($subscription->vendor_customer_id)->toBe('cus_123')
        ->and((int) $subscription->billable_id)->toBe($this->user->id)
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();

    // The host app's hook: fired once, with the plan and the person.
    Event::assertDispatched(SubscriptionCreated::class, fn (SubscriptionCreated $event) => $event->subscription->is($subscription)
        && $event->plan?->is($this->pro)
        && (int) $event->billable?->id === $this->user->id);
});

test('fulfillment is idempotent: a second event for the same session creates nothing new', function () {
    $this->stripe->sessionToRetrieve = (object) [
        'payment_status' => 'paid',
        'subscription' => 'sub_stripe_999',
        'customer' => 'cus_123',
        'metadata' => (object) [
            'billable_id' => $this->user->id,
            'billable_type' => 'user',
            'plan_id' => $this->pro->id,
            'billing_cycle' => 'month',
        ],
    ];

    $event = [
        'id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed',
        'data' => ['object' => ['id' => 'cs_999', 'object' => 'checkout.session']],
    ];

    postStripeWebhook($this, $event)->assertOk();
    postStripeWebhook($this, $event)->assertOk();

    expect(Subscription::where('vendor_subscription_id', 'sub_stripe_999')->count())->toBe(1);
});

test('the fulfillment action creates the subscription directly from a session id (the success-page reconcile path)', function () {
    $this->stripe->sessionToRetrieve = (object) [
        'payment_status' => 'paid',
        'subscription' => 'sub_reconciled_1',
        'customer' => 'cus_123',
        'metadata' => (object) [
            'billable_id' => $this->user->id,
            'billable_type' => 'user',
            'plan_id' => $this->pro->id,
            'billing_cycle' => 'month',
        ],
    ];

    $subscription = app(FulfillCheckoutSession::class)('cs_reconcile');

    expect($subscription)->not->toBeNull()
        ->and($subscription->vendor_subscription_id)->toBe('sub_reconciled_1')
        ->and($subscription->status)->toBe('active')
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();

    // Reconcile then webhook (or vice versa): the second caller adopts the
    // existing row instead of creating a duplicate.
    $again = app(FulfillCheckoutSession::class)('cs_reconcile');

    expect($again->id)->toBe($subscription->id)
        ->and(Subscription::where('vendor_subscription_id', 'sub_reconciled_1')->count())->toBe(1);
});

test('an unpaid session is not fulfilled, but the same session fulfills once paid (async payment retry)', function () {
    $session = [
        'payment_status' => 'unpaid',
        'subscription' => 'sub_async_1',
        'customer' => 'cus_123',
        'metadata' => (object) [
            'billable_id' => $this->user->id,
            'billable_type' => 'user',
            'plan_id' => $this->pro->id,
            'billing_cycle' => 'month',
        ],
    ];
    $this->stripe->sessionToRetrieve = (object) $session;

    expect(app(FulfillCheckoutSession::class)('cs_async'))->toBeNull()
        ->and(Subscription::where('vendor_subscription_id', 'sub_async_1')->exists())->toBeFalse();

    // The payment settles; checkout.session.async_payment_succeeded (or a
    // later reconcile) retries the SAME session id. The old one-shot cache
    // flag swallowed this retry — the durable check must not.
    $this->stripe->sessionToRetrieve = (object) (['payment_status' => 'paid'] + $session);

    $subscription = app(FulfillCheckoutSession::class)('cs_async');

    expect($subscription)->not->toBeNull()
        ->and(Subscription::where('vendor_subscription_id', 'sub_async_1')->count())->toBe(1);
});

test('customer.subscription.updated re-plans the local subscription and stamps ends_at on cancel-at-period-end', function () {
    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_123', 'vendor_subscription_id' => 'sub_stripe_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $cancelAt = now()->addMonth()->timestamp;

    postStripeWebhook($this, [
        'id' => 'evt_2', 'object' => 'event', 'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'id' => 'sub_stripe_123', 'object' => 'subscription',
            'cancel_at' => $cancelAt,
            'plan' => ['id' => 'price_pro_year', 'interval' => 'year'],
        ]],
    ])->assertOk();

    $subscription->refresh();

    expect($subscription->cycle)->toBe('year')
        ->and($subscription->ends_at)->not->toBeNull();
});

test('customer.subscription.updated with a retired price id keeps the current plan and still stamps ends_at', function () {
    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_123', 'vendor_subscription_id' => 'sub_stripe_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    // The subscriber signed up on a price that has since been repriced away —
    // no plan row carries price_legacy_month anymore. Cancelling from the
    // customer portal must still land cleanly.
    postStripeWebhook($this, [
        'id' => 'evt_4', 'object' => 'event', 'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'id' => 'sub_stripe_123', 'object' => 'subscription',
            'cancel_at' => now()->addMonth()->timestamp,
            'plan' => ['id' => 'price_legacy_month', 'interval' => 'month'],
        ]],
    ])->assertOk();

    $subscription->refresh();

    expect((int) $subscription->plan_id)->toBe($this->pro->id)
        ->and($subscription->cycle)->toBe('month')
        ->and($subscription->ends_at)->not->toBeNull()
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();
});

test('customer.subscription.deleted cancels the local subscription and resets the role', function () {
    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_123', 'vendor_subscription_id' => 'sub_stripe_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    postStripeWebhook($this, [
        'id' => 'evt_3', 'object' => 'event', 'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['id' => 'sub_stripe_123', 'object' => 'subscription']],
    ])->assertOk();

    expect($subscription->fresh()->status)->toBe('cancelled')
        ->and($this->user->fresh()->hasRole('registered'))->toBeTrue();
});

test('a bad webhook signature is rejected with a 400, without exiting the process', function () {
    $payload = json_encode(['id' => 'evt_bad', 'type' => 'checkout.session.completed']);

    $this->call('POST', '/webhook/stripe', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=not-a-real-signature',
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertStatus(400);
});

test('invoices() lists stripe invoices through the shared client', function () {
    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_123', 'vendor_subscription_id' => 'sub_stripe_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->stripe->invoiceList = [
        (object) ['id' => 'in_1', 'created' => now()->timestamp, 'total' => 1000, 'invoice_pdf' => 'https://stripe.test/in_1.pdf'],
    ];

    $invoices = $this->user->invoices();

    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]->id)->toBe('in_1')
        ->and($this->stripe->callParams('invoices', 'all')['customer'])->toBe('cus_123');
});
