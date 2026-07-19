<?php

use Devdojo\Billing\Jobs\ResolvePaddleSubscriptionId;
use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Livewire\Update;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

/**
 * Component methods are exercised on bare instances (the package's own
 * convention — the views depend on host-app components, so full rendering
 * is covered in the host application's test pass).
 */
function bareCheckout(string $cycle = 'month'): Checkout
{
    $component = new Checkout;
    $component->billing_provider = Config::billingProvider();
    $component->paddle_url = 'https://sandbox-api.paddle.com';
    $component->billing_cycle_selected = $cycle;

    return $component;
}

beforeEach(function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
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
        'monthly_price' => '10', 'monthly_price_id' => 'pri_pro_month',
        'yearly_price' => '100', 'yearly_price_id' => 'pri_pro_year',
        'active' => true, 'role_id' => Role::where('name', 'pro')->first()->id,
    ]);

    $this->premium = Plan::create([
        'name' => 'Premium', 'description' => 'Premium', 'features' => ['a'],
        'monthly_price' => '20', 'monthly_price_id' => 'pri_premium_month',
        'active' => true, 'role_id' => Role::where('name', 'premium')->first()->id,
    ]);
});

test('verifyPaddleTransaction creates the subscription and assigns the plan role for a paid transaction', function () {
    Http::fake([
        'sandbox-api.paddle.com/transactions/txn_123' => Http::response([
            'data' => [
                'id' => 'txn_123',
                'status' => 'completed',
                'customer_id' => 'ctm_1',
                'subscription_id' => 'sub_pdl_1',
                'items' => [['price' => ['id' => 'pri_pro_month']]],
            ],
        ]),
    ]);

    $this->actingAs($this->user);

    bareCheckout()->verifyPaddleTransaction('txn_123');

    $subscription = Subscription::where('vendor_transaction_id', 'txn_123')->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->vendor_slug)->toBe('paddle')
        ->and($subscription->vendor_subscription_id)->toBe('sub_pdl_1')
        ->and($subscription->status)->toBe('active')
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();
});

test('verifyPaddleTransaction with an unpaid transaction creates nothing', function () {
    Http::fake([
        'sandbox-api.paddle.com/transactions/txn_bad' => Http::response([
            'data' => ['id' => 'txn_bad', 'status' => 'past_due', 'items' => []],
        ]),
    ]);

    $this->actingAs($this->user);

    bareCheckout()->verifyPaddleTransaction('txn_bad');

    expect(Subscription::count())->toBe(0)
        ->and($this->user->fresh()->hasRole('pro'))->toBeFalse();
});

test('savePaddleSubscription queues the id backfill instead of blocking the request', function () {
    Queue::fake();

    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_transaction_id' => 'txn_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    $redirect = bareCheckout()->savePaddleSubscription('txn_123');

    expect($redirect->getTargetUrl())->toContain('/subscription/welcome');

    Queue::assertPushed(ResolvePaddleSubscriptionId::class, fn ($job) => $job->transactionId === 'txn_123');
});

test('switchPlan prorates immediately through the paddle api and re-plans locally', function () {
    Http::fake([
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1' => Http::response(['data' => ['id' => 'sub_pdl_1']]),
    ]);

    $this->user->syncRoles(['pro']);

    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    bareCheckout()->switchPlan($this->premium);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/subscriptions/sub_pdl_1')
            && $request->method() === 'PATCH'
            && $request['proration_billing_mode'] === 'prorated_immediately'
            && $request['items'][0]['price_id'] === 'pri_premium_month';
    });

    $subscription = $this->user->subscriptions()->first();

    expect($subscription->plan_id)->toBe($this->premium->id)
        ->and($this->user->fresh()->hasRole('premium'))->toBeTrue();
});

test('switchPlan without a price id for the selected cycle never calls paddle', function () {
    Http::fake();

    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    // Premium has no yearly price id — the switch must stop at the guard
    // (notify() is a no-op here without Filament, so the observable contract
    // is: no redirect, no API call, no local change).
    $result = bareCheckout('year')->switchPlan($this->premium);

    Http::assertNothingSent();

    expect($result)->toBeNull()
        ->and($subscription->fresh()->plan_id)->toBe($this->pro->id)
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();
});

test('switchPlan keeps the local subscription untouched when the paddle api rejects the switch', function () {
    Http::fake([
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1' => Http::response(['error' => ['code' => 'conflict']], 409),
    ]);

    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    $result = bareCheckout()->switchPlan($this->premium);

    // No redirect, and the local subscription still reflects the old plan.
    expect($result)->toBeNull()
        ->and($subscription->fresh()->plan_id)->toBe($this->pro->id)
        ->and($subscription->fresh()->cycle)->toBe('month')
        ->and($this->user->fresh()->hasRole('pro'))->toBeTrue();
});

test('cancel schedules the cancellation at period end and stamps ends_at', function () {
    Http::fake([
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1' => Http::response([
            'data' => [
                'id' => 'sub_pdl_1',
                'status' => 'active',
                'scheduled_change' => null,
                'current_billing_period' => ['ends_at' => '2026-08-01T00:00:00Z'],
                'management_urls' => ['cancel' => 'https://paddle.test/cancel', 'update_payment_method' => 'https://paddle.test/update'],
            ],
        ]),
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1/cancel' => Http::response([
            'data' => ['id' => 'sub_pdl_1', 'current_billing_period' => ['ends_at' => '2026-08-01T00:00:00Z']],
        ]),
    ]);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    $update = new Update;
    $update->mount();
    $update->cancel();

    expect($subscription->fresh()->ends_at)->not->toBeNull()
        ->and($subscription->fresh()->status)->toBe('active'); // stays active until the period ends
});

test('cancelImmediately cancels the local subscription and resets the role', function () {
    Http::fake([
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1' => Http::response([
            'data' => [
                'id' => 'sub_pdl_1',
                'status' => 'active',
                'scheduled_change' => null,
                'current_billing_period' => ['ends_at' => '2026-08-01T00:00:00Z'],
                'management_urls' => ['cancel' => 'https://paddle.test/cancel', 'update_payment_method' => 'https://paddle.test/update'],
            ],
        ]),
        'sandbox-api.paddle.com/subscriptions/sub_pdl_1/cancel' => Http::response([
            'data' => ['id' => 'sub_pdl_1'],
        ]),
    ]);

    $this->user->syncRoles(['pro']);

    $subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    $update = new Update;
    $update->mount();
    $update->cancelImmediately();

    expect($subscription->fresh()->status)->toBe('cancelled')
        ->and($this->user->fresh()->hasRole('registered'))->toBeTrue();
});
