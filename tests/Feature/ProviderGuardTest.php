<?php

use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Livewire\Update;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/**
 * Livewire methods stay invokable on any mounted component even when the
 * view hides their buttons — a crafted request must never drive the Paddle
 * API (or grant entitlements from a Paddle lookup) while the provider is
 * Stripe. These prove every Paddle-only action early-returns under Stripe.
 */
beforeEach(function () {
    config(['devdojo.billing.settings.billing_provider' => 'stripe']);

    $this->role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);
    $this->plan = Plan::create([
        'name' => 'Pro', 'description' => 'Pro plan', 'features' => ['a'],
        'monthly_price' => '10', 'yearly_price' => '100',
        'monthly_price_id' => 'price_m', 'yearly_price_id' => 'price_y',
        'active' => true, 'role_id' => $this->role->id,
    ]);

    Http::fake();
});

test('switchPlan is inert under Stripe', function () {
    $user = User::create(['name' => 'Tester', 'email' => uniqid().'@example.com']);
    $this->actingAs($user);

    Subscription::create([
        'billable_type' => $user->getMorphClass(), 'billable_id' => $user->id,
        'plan_id' => $this->plan->id, 'vendor_slug' => 'stripe',
        'vendor_subscription_id' => 'sub_stripe_123', 'vendor_customer_id' => 'cus_123',
        'cycle' => 'month', 'status' => 'active',
    ]);

    $component = new Checkout;
    $component->mount();
    $component->switchPlan($this->plan);

    Http::assertNothingSent();
});

test('the client-dispatchable Paddle listeners are inert under Stripe', function () {
    $user = User::create(['name' => 'Tester', 'email' => uniqid().'@example.com']);
    $this->actingAs($user);

    $component = new Checkout;
    $component->mount();

    $component->verifyPaddleTransaction('txn_123');
    $component->savePaddleSubscription('txn_123');

    Http::assertNothingSent();
    expect(Subscription::count())->toBe(0);
});

test('cancel and cancelImmediately are inert under Stripe', function () {
    $user = User::create(['name' => 'Tester', 'email' => uniqid().'@example.com']);
    $this->actingAs($user);

    $subscription = Subscription::create([
        'billable_type' => $user->getMorphClass(), 'billable_id' => $user->id,
        'plan_id' => $this->plan->id, 'vendor_slug' => 'stripe',
        'vendor_subscription_id' => 'sub_stripe_123', 'vendor_customer_id' => 'cus_123',
        'cycle' => 'month', 'status' => 'active',
    ]);

    $component = new Update;
    $component->cancel();
    $component->cancelImmediately();

    Http::assertNothingSent();
    expect($subscription->fresh()->status)->toBe('active')
        ->and($subscription->fresh()->ends_at)->toBeNull();
});
