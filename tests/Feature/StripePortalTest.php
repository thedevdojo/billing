<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Devdojo\Billing\Tests\Support\FakeStripeClient;
use Spatie\Permission\Models\Role;
use Stripe\StripeClient;

beforeEach(function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'stripe',
        'devdojo.billing.keys.stripe.secret_key' => 'sk_test_fake',
    ]);

    $role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);

    $this->pro = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'price_pro_month',
        'yearly_price' => '100', 'yearly_price_id' => 'price_pro_year',
        'active' => true, 'role_id' => $role->id,
    ]);
    $this->premium = Plan::create([
        'name' => 'Premium', 'description' => 'Premium', 'features' => ['a'],
        'monthly_price' => '20', 'monthly_price_id' => 'price_premium_month',
        // An archived price can't go in a portal configuration.
        'yearly_price' => '200', 'yearly_price_id' => 'price_premium_year_archived',
        'active' => true, 'role_id' => $role->id,
    ]);

    $this->stripe = new FakeStripeClient;
    $this->stripe->stripePrices = [
        'price_pro_month' => (object) ['id' => 'price_pro_month', 'product' => 'prod_pro', 'active' => true, 'recurring' => (object) ['interval' => 'month']],
        'price_pro_year' => (object) ['id' => 'price_pro_year', 'product' => 'prod_pro', 'active' => true, 'recurring' => (object) ['interval' => 'year']],
        'price_premium_month' => (object) ['id' => 'price_premium_month', 'product' => 'prod_premium', 'active' => true, 'recurring' => (object) ['interval' => 'month']],
        'price_premium_year_archived' => (object) ['id' => 'price_premium_year_archived', 'product' => 'prod_premium', 'active' => false, 'recurring' => (object) ['interval' => 'year']],
    ];
    $this->stripe->stripeSubscriptions['sub_1'] = (object) [
        'id' => 'sub_1', 'cancel_at_period_end' => false, 'cancel_at' => null,
        'items' => (object) ['data' => [(object) ['id' => 'si_1', 'price' => (object) ['id' => 'price_pro_month']]]],
    ];
    app()->instance(StripeClient::class, $this->stripe);

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);
    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_1', 'vendor_subscription_id' => 'sub_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);
    $this->actingAs($this->user);
});

test('the portal opens on a managed configuration that lists every active plan price for switching', function () {
    $this->get('/stripe/portal')->assertRedirect('https://billing.stripe.test/p/session/home');

    [$params] = $this->stripe->callParams('billingPortal.configurations', 'create');
    $update = $params['features']['subscription_update'];

    expect($params['metadata'])->toBe(['devdojo_billing' => 'managed'])
        ->and($update['enabled'])->toBeTrue()
        ->and($update['default_allowed_updates'])->toBe(['price'])
        ->and($update['products'])->toEqualCanonicalizing([
            ['product' => 'prod_pro', 'prices' => ['price_pro_month', 'price_pro_year']],
            ['product' => 'prod_premium', 'prices' => ['price_premium_month']],
        ]);

    [$session] = $this->stripe->callParams('billingPortal.sessions', 'create');
    expect($session['configuration'])->toBe('bpc_created')
        ->and($session['customer'])->toBe('cus_1');

    // The configuration is reused until the plan catalog changes.
    $this->get('/stripe/portal');
    expect($this->stripe->allCallParams('billingPortal.configurations', 'create'))->toHaveCount(1)
        ->and($this->stripe->allCallParams('billingPortal.configurations', 'all'))->toHaveCount(1);

    $this->premium->update(['yearly_price_id' => 'price_pro_year']);
    $this->get('/stripe/portal');
    expect($this->stripe->allCallParams('billingPortal.configurations', 'all'))->toHaveCount(2);
});

test('an existing managed configuration is updated in place, never duplicated', function () {
    $this->stripe->portalConfigurations = [
        (object) ['id' => 'bpc_someone_elses', 'metadata' => []],
        (object) ['id' => 'bpc_managed', 'metadata' => ['devdojo_billing' => 'managed']],
    ];

    $this->get('/stripe/portal');

    expect($this->stripe->callParams('billingPortal.configurations', 'create'))->toBeNull()
        ->and($this->stripe->callParams('billingPortal.configurations', 'update')[0])->toBe('bpc_managed')
        ->and($this->stripe->callParams('billingPortal.sessions', 'create')[0]['configuration'])->toBe('bpc_managed');
});

test('picking a plan lands on the confirm page for exactly that plan and cycle', function () {
    $this->get('/stripe/portal?plan='.$this->premium->id.'&cycle=month')
        ->assertRedirect('https://billing.stripe.test/p/session/subscription_update_confirm');

    $flow = $this->stripe->callParams('billingPortal.sessions', 'create')[0]['flow_data'];

    expect($flow['subscription_update_confirm'])->toBe([
        'subscription' => 'sub_1',
        'items' => [['id' => 'si_1', 'price' => 'price_premium_month', 'quantity' => 1]],
    ])->and($flow['after_completion']['type'])->toBe('redirect');
});

test('the current plan on the other cycle is a switch too', function () {
    $this->get('/stripe/portal?plan='.$this->pro->id.'&cycle=year');

    expect($this->stripe->callParams('billingPortal.sessions', 'create')[0]['flow_data']['subscription_update_confirm']['items'][0]['price'])
        ->toBe('price_pro_year');
});

test('nothing to confirm opens the portal home: same price, a scheduled cancellation, or Stripe refusing', function (Closure $setup, string $query) {
    $setup->call($this);

    $this->get('/stripe/portal?'.str_replace('{pro}', $this->pro->id, $query))
        ->assertRedirect('https://billing.stripe.test/p/session/home');
})->with([
    'same price' => [function () {}, 'plan={pro}&cycle=month'],
    'cancellation scheduled' => [function () {
        $this->stripe->stripeSubscriptions['sub_1']->cancel_at_period_end = true;
    }, 'plan={pro}&cycle=year'],
    'stripe refuses the flow' => [function () {
        $this->stripe->rejectFlows = true;
    }, 'plan={pro}&cycle=year'],
]);
