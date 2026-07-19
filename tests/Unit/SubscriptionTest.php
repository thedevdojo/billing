<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->plan = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'price_m',
        'active' => true, 'role_id' => $role->id,
    ]);
});

function makeSubscription(array $attributes = []): Subscription
{
    return Subscription::create(array_merge([
        'billable_type' => 'user', 'billable_id' => test()->user->id,
        'plan_id' => test()->plan->id, 'vendor_slug' => 'stripe',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ], $attributes));
}

test('trial_ends_at and ends_at are cast to datetimes alongside the payment timestamps', function () {
    $subscription = makeSubscription([
        'trial_ends_at' => '2026-08-01 12:00:00',
        'ends_at' => '2026-09-01 12:00:00',
        'last_payment_at' => '2026-07-01 12:00:00',
        'next_payment_at' => '2026-08-01 12:00:00',
    ])->fresh();

    expect($subscription->trial_ends_at)->toBeInstanceOf(Carbon::class)
        ->and($subscription->trial_ends_at->format('M j, Y'))->toBe('Aug 1, 2026')
        ->and($subscription->ends_at)->toBeInstanceOf(Carbon::class)
        ->and($subscription->ends_at->format('M j, Y'))->toBe('Sep 1, 2026')
        ->and($subscription->last_payment_at)->toBeInstanceOf(Carbon::class)
        ->and($subscription->next_payment_at)->toBeInstanceOf(Carbon::class)
        ->and($subscription->cancelled_at)->toBeNull();
});

test('a future trial_ends_at answers the date helpers the account panels call', function () {
    // The accounts Billing tab calls ->isFuture() and ->format('M j, Y') on
    // trial_ends_at/ends_at — exactly what fataled before these casts existed.
    $subscription = makeSubscription(['trial_ends_at' => now()->addDays(7)])->fresh();

    expect($subscription->trial_ends_at->isFuture())->toBeTrue()
        ->and($subscription->trial_ends_at->format('M j, Y'))->toBeString();
});
