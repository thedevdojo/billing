<?php

use Devdojo\Billing\Actions\Paddle\AddSubscriptionIdFromTransaction;
use Devdojo\Billing\Jobs\ResolvePaddleSubscriptionId;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
    ]);

    $role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->plan = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'pri_pro_month',
        'active' => true, 'role_id' => $role->id,
    ]);

    $this->subscription = Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $this->plan->id, 'vendor_slug' => 'paddle',
        'vendor_transaction_id' => 'txn_123',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);
});

test('the job backfills the vendor subscription id once paddle reports it', function () {
    Http::fake([
        'sandbox-api.paddle.com/transactions/txn_123' => Http::response([
            'data' => ['id' => 'txn_123', 'status' => 'completed', 'subscription_id' => 'sub_pdl_9'],
        ]),
        'sandbox-api.paddle.com/subscriptions/sub_pdl_9' => Http::response([
            'data' => ['id' => 'sub_pdl_9'],
        ]),
    ]);

    (new ResolvePaddleSubscriptionId('txn_123'))->handle();

    expect($this->subscription->fresh()->vendor_subscription_id)->toBe('sub_pdl_9');
});

test('the job releases itself for a later retry while paddle has no subscription id yet', function () {
    Http::fake([
        'sandbox-api.paddle.com/transactions/txn_123' => Http::response([
            'data' => ['id' => 'txn_123', 'status' => 'completed', 'subscription_id' => null],
        ]),
    ]);

    $job = (new ResolvePaddleSubscriptionId('txn_123'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertReleased();

    expect($this->subscription->fresh()->vendor_subscription_id)->toBeNull();
});

test('the single-attempt action no longer sleeps: one try, immediate null on a pending transaction', function () {
    Http::fake([
        'sandbox-api.paddle.com/transactions/txn_123' => Http::response([
            'data' => ['id' => 'txn_123', 'status' => 'completed', 'subscription_id' => null],
        ]),
    ]);

    $started = microtime(true);
    $result = app(AddSubscriptionIdFromTransaction::class)('txn_123');
    $elapsed = microtime(true) - $started;

    expect($result)->toBeNull()
        ->and($elapsed)->toBeLessThan(1.0);

    Http::assertSentCount(1);
});
