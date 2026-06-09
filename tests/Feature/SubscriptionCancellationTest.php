<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['registered', 'basic', 'premium', 'pro'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->premiumPlan = Plan::create([
        'name' => 'Premium Plan',
        'description' => 'Premium subscription plan',
        'features' => ['Feature 1', 'Feature 2'],
        'monthly_price' => '10.00',
        'yearly_price' => '100.00',
        'active' => true,
        'role_id' => Role::where('name', 'premium')->first()->id,
    ]);

    $this->user->syncRoles([]);
    $this->user->assignRole('premium');
});

test('subscription cancel method changes user role to registered', function () {
    $subscription = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'paddle',
        'vendor_customer_id' => 'cust_test_'.uniqid(),
        'vendor_subscription_id' => 'sub_test_'.uniqid(),
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);

    expect($this->user->fresh()->hasRole('premium'))->toBeTrue();

    $subscription->cancel();

    expect($subscription->fresh()->status)->toBe('cancelled');

    $freshUser = $this->user->fresh();
    expect($freshUser->hasRole('registered'))->toBeTrue()
        ->and($freshUser->hasRole('premium'))->toBeFalse();
});

test('subscription cancellation clears all roles and assigns default role', function () {
    $this->user->assignRole('basic');
    $this->user->assignRole('premium');

    expect($this->user->fresh()->roles)->toHaveCount(2);

    $subscription = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_test_'.uniqid(),
        'cycle' => 'year',
        'status' => 'active',
        'seats' => 1,
    ]);

    $subscription->cancel();

    $freshUser = $this->user->fresh();
    expect($freshUser->roles)->toHaveCount(1)
        ->and($freshUser->hasRole('registered'))->toBeTrue()
        ->and($freshUser->hasRole('basic'))->toBeFalse()
        ->and($freshUser->hasRole('premium'))->toBeFalse();
});

test('user subscription helper returns null after cancellation', function () {
    $subscription = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_stripe_'.uniqid(),
        'vendor_subscription_id' => 'sub_stripe_'.uniqid(),
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);

    expect($this->user->fresh()->subscription)->not->toBeNull();

    $subscription->cancel();

    expect($this->user->fresh()->subscription)->toBeNull();
});

test('subscriber helper returns false after cancellation', function () {
    Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_test_'.uniqid(),
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);

    Cache::forget("user_subscriber_{$this->user->id}");

    expect($this->user->fresh()->subscriber())->toBeTrue();

    $this->user->subscription->cancel();

    Cache::forget("user_subscriber_{$this->user->id}");

    expect($this->user->fresh()->subscriber())->toBeFalse();
});

test('multiple subscriptions only cancel the specific one', function () {
    $subscription1 = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_old_'.uniqid(),
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);

    $subscription2 = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->premiumPlan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_new_'.uniqid(),
        'cycle' => 'year',
        'status' => 'active',
        'seats' => 1,
    ]);

    $subscription1->cancel();

    expect($subscription1->fresh()->status)->toBe('cancelled')
        ->and($subscription2->fresh()->status)->toBe('active');

    Cache::forget("user_subscriber_{$this->user->id}");

    expect($this->user->fresh()->subscriber())->toBeTrue();
});
