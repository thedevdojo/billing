<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'registered'], ['guard_name' => 'web']);
});

test('the plan factory builds an active plan with a role', function () {
    $plan = Plan::factory()->create();

    expect($plan->exists)->toBeTrue()
        ->and($plan->role)->not->toBeNull()
        ->and((bool) $plan->active)->toBeTrue();
});

test('plan factory states cover price ids and limits', function () {
    $plan = Plan::factory()->withStripePrices()->withLimits(['ai_credits' => 500])->create();

    expect($plan->monthly_price_id)->not->toBeNull()
        ->and($plan->limits['ai_credits'])->toBe(500);
});

test('the subscription factory builds an active stripe subscription for a billable user', function () {
    $user = User::create(['name' => 'Factory User', 'email' => 'factory@example.com']);

    $subscription = Subscription::factory()->for(Plan::factory(), 'plan')->create([
        'billable_id' => $user->id,
    ]);

    expect($subscription->status)->toBe('active')
        ->and($subscription->billable_type)->toBe('user')
        ->and($subscription->plan)->not->toBeNull()
        ->and($user->subscriber())->toBeTrue();
});

test('the subscription factory cancelled state produces an inactive subscription', function () {
    $user = User::create(['name' => 'Factory User 2', 'email' => 'factory2@example.com']);

    Subscription::factory()->for(Plan::factory(), 'plan')->cancelled()->create([
        'billable_id' => $user->id,
    ]);

    expect($user->subscriber())->toBeFalse();
});
