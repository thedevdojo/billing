<?php

use Devdojo\Billing\Http\Middleware\VerifyPaddleWebhookSignature;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['registered', 'pro', 'premium'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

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

function paddleSubscriptionFor(User $user, Plan $plan, string $vendorId = 'sub_paddle_123'): Subscription
{
    return Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $user->id,
        'plan_id' => $plan->id,
        'vendor_slug' => 'paddle',
        'vendor_subscription_id' => $vendorId,
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);
}

test('subscription.canceled for an unknown subscription id is acknowledged, not fatal', function () {
    Log::spy();

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.canceled',
            'data' => ['id' => 'sub_paddle_never_seen'],
        ])
        ->assertOk();

    Log::shouldHaveReceived('warning')->atLeast()->once();
});

test('subscription.canceled for an already-cancelled subscription is acknowledged, not fatal', function () {
    $subscription = paddleSubscriptionFor($this->user, $this->pro);
    $subscription->update(['status' => 'cancelled']);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.canceled',
            'data' => ['id' => 'sub_paddle_123'],
        ])
        ->assertOk();

    expect($subscription->fresh()->status)->toBe('cancelled');
});

test('subscription.updated moves the local subscription to the new plan and cycle', function () {
    $this->user->assignRole('pro');
    $subscription = paddleSubscriptionFor($this->user, $this->pro);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.updated',
            'data' => [
                'id' => 'sub_paddle_123',
                'status' => 'active',
                'items' => [['price' => ['id' => 'pri_premium_month']]],
                'current_billing_period' => ['ends_at' => '2026-08-10T00:00:00Z'],
                'next_billed_at' => '2026-08-10T00:00:00Z',
                'scheduled_change' => null,
            ],
        ])
        ->assertOk();

    $subscription->refresh();

    expect($subscription->plan_id)->toBe($this->premium->id)
        ->and($subscription->cycle)->toBe('month')
        ->and($this->user->fresh()->hasRole('premium'))->toBeTrue();
});

test('subscription.updated switching to the yearly price updates the cycle', function () {
    $subscription = paddleSubscriptionFor($this->user, $this->pro);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.updated',
            'data' => [
                'id' => 'sub_paddle_123',
                'status' => 'active',
                'items' => [['price' => ['id' => 'pri_pro_year']]],
            ],
        ])
        ->assertOk();

    expect($subscription->fresh()->cycle)->toBe('year');
});

test('subscription.updated with a scheduled cancellation stamps ends_at', function () {
    $subscription = paddleSubscriptionFor($this->user, $this->pro);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.updated',
            'data' => [
                'id' => 'sub_paddle_123',
                'status' => 'active',
                'items' => [['price' => ['id' => 'pri_pro_month']]],
                'scheduled_change' => ['action' => 'cancel', 'effective_at' => '2026-08-01T00:00:00Z'],
            ],
        ])
        ->assertOk();

    expect($subscription->fresh()->ends_at)->not->toBeNull();
});

test('subscription.updated for an unknown subscription or price logs and acknowledges', function () {
    Log::spy();

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.updated',
            'data' => ['id' => 'sub_unknown', 'items' => [['price' => ['id' => 'pri_unknown']]]],
        ])
        ->assertOk();

    Log::shouldHaveReceived('warning')->atLeast()->once();

    // A known subscription with an unrecognized price is left untouched.
    $subscription = paddleSubscriptionFor($this->user, $this->pro);

    $this->withoutMiddleware(VerifyPaddleWebhookSignature::class)
        ->postJson('/webhook/paddle', [
            'event_type' => 'subscription.updated',
            'data' => ['id' => 'sub_paddle_123', 'items' => [['price' => ['id' => 'pri_unknown']]]],
        ])
        ->assertOk();

    expect($subscription->fresh()->plan_id)->toBe($this->pro->id);
});
