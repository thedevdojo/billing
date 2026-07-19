<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['registered', 'pro'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->pro = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'pri_pro_month',
        'yearly_price' => '100', 'yearly_price_id' => 'pri_pro_year',
        'active' => true, 'role_id' => Role::where('name', 'pro')->first()->id,
    ]);
});

function subscribeTraitUser(array $attributes = []): Subscription
{
    return Subscription::create(array_merge([
        'billable_type' => 'user', 'billable_id' => test()->user->id,
        'plan_id' => test()->pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ], $attributes));
}

test('plan and planInterval return null for a user with no subscription', function () {
    expect($this->user->plan())->toBeNull()
        ->and($this->user->planInterval())->toBeNull();
});

test('plan returns the subscribed plan', function () {
    subscribeTraitUser();

    expect($this->user->plan()->id)->toBe($this->pro->id);
});

test('planInterval maps every billing cycle to its label', function (string $cycle, string $label) {
    subscribeTraitUser(['cycle' => $cycle]);

    expect($this->user->planInterval())->toBe($label);
})->with([
    'monthly' => ['month', 'Monthly'],
    'yearly' => ['year', 'Yearly'],
    'onetime' => ['onetime', 'Lifetime'],
]);

test('invoices returns an empty array when the user has no subscriptions', function () {
    config(['devdojo.billing.settings.billing_provider' => 'paddle']);

    Http::fake();

    expect($this->user->invoices())->toBe([]);

    Http::assertNothingSent();
});

test('invoices returns an empty array when only cancelled subscriptions remain', function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
    ]);

    Http::fake();

    subscribeTraitUser(['status' => 'cancelled']);

    expect($this->user->invoices())->toBe([]);

    Http::assertNothingSent();
});

test('invoices lists paddle transactions for the active subscription', function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
    ]);

    Http::fake([
        'sandbox-api.paddle.com/transactions*' => Http::response([
            'data' => [[
                'id' => 'txn_1',
                'invoice_number' => 'INV-0001',
                'status' => 'completed',
                'created_at' => '2026-07-01T00:00:00Z',
                'details' => ['totals' => ['subtotal' => 1000]],
                'currency_code' => 'USD',
            ]],
        ]),
    ]);

    subscribeTraitUser();

    $invoices = $this->user->invoices();

    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]->id)->toBe('txn_1')
        ->and($invoices[0]->number)->toBe('INV-0001')
        ->and($invoices[0]->total)->toBe('10.00')
        ->and($invoices[0]->download)->toBe('/settings/invoices/txn_1');
});

test('invoices returns an empty array when the paddle api call fails', function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
    ]);

    Http::fake([
        'sandbox-api.paddle.com/transactions*' => Http::response(['error' => ['code' => 'internal_error']], 500),
    ]);

    subscribeTraitUser();

    expect($this->user->invoices())->toBe([]);
});

test('invoices returns an empty array when the paddle response has no data key', function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
    ]);

    Http::fake([
        'sandbox-api.paddle.com/transactions*' => Http::response(['meta' => ['request_id' => 'req_1']]),
    ]);

    subscribeTraitUser();

    expect($this->user->invoices())->toBe([]);
});
