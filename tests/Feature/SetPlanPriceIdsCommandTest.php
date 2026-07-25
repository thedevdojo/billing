<?php

/**
 * billing:price-ids — the CLI path for pasting Stripe price IDs onto a plan
 * (the go-live step; no admin panel required). Covers set, list, validation,
 * and the plan-cache bust.
 */

use Devdojo\Billing\Models\Plan;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);

    $this->plan = Plan::create([
        'role_id' => $role->id,
        'name' => 'Pro',
        'description' => 'Pro plan',
        'features' => ['Everything'],
        'monthly_price' => '19',
        'yearly_price' => '190',
        'active' => true,
        'default' => false,
    ]);
});

it('sets price ids on a plan and clears the plan cache', function () {
    Cache::shouldReceive('remember')->andReturn(collect());
    Cache::shouldReceive('forget')->with('wave_active_plans')->once();
    Cache::shouldReceive('forget')->with('wave_plan_Pro')->once();

    $this->artisan('billing:price-ids', [
        'plan' => 'Pro',
        '--monthly' => 'price_month123',
        '--yearly' => 'price_year456',
    ])
        ->expectsOutputToContain('Updated Pro and cleared the plan cache.')
        ->assertSuccessful();

    $plan = $this->plan->fresh();
    expect($plan->monthly_price_id)->toBe('price_month123')
        ->and($plan->yearly_price_id)->toBe('price_year456')
        ->and($plan->onetime_price_id)->toBeNull();
});

it('updates only the cycles that were passed', function () {
    $this->plan->update(['monthly_price_id' => 'price_existing']);

    $this->artisan('billing:price-ids', [
        'plan' => 'Pro',
        '--yearly' => 'price_year456',
    ])->assertSuccessful();

    $plan = $this->plan->fresh();
    expect($plan->monthly_price_id)->toBe('price_existing')
        ->and($plan->yearly_price_id)->toBe('price_year456');
});

it('rejects values that are not stripe price ids', function () {
    $this->artisan('billing:price-ids', [
        'plan' => 'Pro',
        '--monthly' => 'prod_notaprice',
    ])->assertFailed();

    expect($this->plan->fresh()->monthly_price_id)->toBeNull();
});

it('fails with the available plan names when the plan is unknown', function () {
    $this->artisan('billing:price-ids', ['plan' => 'Enterprise'])
        ->expectsOutputToContain('No plan named "Enterprise". Available: Pro')
        ->assertFailed();
});

it('lists all plans when called without arguments', function () {
    $this->artisan('billing:price-ids')
        ->expectsOutputToContain('Pro')
        ->assertSuccessful();
});
