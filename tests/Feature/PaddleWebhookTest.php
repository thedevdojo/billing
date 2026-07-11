<?php

use Devdojo\Billing\Http\Middleware\VerifyPaddleWebhookSignature;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['registered', 'premium'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->plan = Plan::create([
        'name' => 'Premium',
        'description' => 'Premium plan',
        'features' => ['A', 'B'],
        'monthly_price' => '10.00',
        'active' => true,
        'role_id' => Role::where('name', 'premium')->first()->id,
    ]);

    $this->user->assignRole('premium');
});

test('subscription.canceled webhook cancels the subscription and resets the role', function () {
    $subscription = Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $this->user->id,
        'plan_id' => $this->plan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_paddle_123',
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.canceled',
            'data' => ['id' => 'sub_paddle_123'],
        ])
        ->assertOk();

    expect($subscription->fresh()->status)->toBe('cancelled');

    $freshUser = $this->user->fresh();
    expect($freshUser->hasRole('registered'))->toBeTrue()
        ->and($freshUser->hasRole('premium'))->toBeFalse();
});

test('unknown paddle events are acknowledged without side effects', function () {
    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', ['event_type' => 'transaction.completed'])
        ->assertOk()
        ->assertJson(['message' => 'Webhook handled successfully']);
});
