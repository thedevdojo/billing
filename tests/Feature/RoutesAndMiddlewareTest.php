<?php

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

test('the package registers its named routes', function () {
    expect(Route::has('billing'))->toBeTrue()
        ->and(Route::has('stripe.portal'))->toBeTrue()
        ->and(Route::has('wave.paddle.invoice'))->toBeTrue()
        ->and(Route::has('billing.webhook.stripe'))->toBeTrue()
        ->and(Route::has('billing.webhook.paddle'))->toBeTrue();
});

test('the billing route redirects to the checkout page', function () {
    $this->get('/billing')->assertRedirect('billing/checkout');
});

test('subscribed middleware allows an active subscriber', function () {
    Route::middleware(['web', 'auth', 'subscribed'])->get('/__protected', fn () => 'ok');

    $role = Role::firstOrCreate(['name' => 'premium'], ['guard_name' => 'web']);
    $user = User::create(['name' => 'Sub', 'email' => 'sub@example.com']);
    $plan = Plan::create([
        'name' => 'Premium', 'description' => 'x', 'features' => ['a'],
        'monthly_price' => '10.00', 'active' => true, 'role_id' => $role->id,
    ]);
    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $user->id, 'plan_id' => $plan->id,
        'vendor_slug' => 'stripe', 'vendor_subscription_id' => 'sub_x', 'cycle' => 'month',
        'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($user)->get('/__protected')->assertOk()->assertSee('ok');
});

test('subscribed middleware redirects a non-subscriber to billing', function () {
    Route::middleware(['web', 'auth', 'subscribed'])->get('/__protected2', fn () => 'ok');

    $user = User::create(['name' => 'Free', 'email' => 'free@example.com']);

    $this->actingAs($user)->get('/__protected2')->assertRedirect(route('billing'));
});
