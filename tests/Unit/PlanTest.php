<?php

use Devdojo\Billing\Models\Plan;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);
});

function makePlan(int $roleId, array $overrides = []): Plan
{
    return Plan::create(array_merge([
        'name' => 'Pro',
        'description' => 'Pro plan',
        'features' => ['A', 'B'],
        'monthly_price' => '10.00',
        'active' => true,
        'role_id' => $roleId,
    ], $overrides));
}

test('getActivePlans only returns active plans ordered by sort_order', function () {
    makePlan($this->role->id, ['name' => 'Second', 'sort_order' => 2]);
    makePlan($this->role->id, ['name' => 'First', 'sort_order' => 1]);
    makePlan($this->role->id, ['name' => 'Hidden', 'active' => false]);

    $plans = Plan::getActivePlans();

    expect($plans)->toHaveCount(2)
        ->and($plans->first()->name)->toBe('First')
        ->and($plans->last()->name)->toBe('Second');
});

test('getByName caches the plan and clearCache forgets it', function () {
    makePlan($this->role->id, ['name' => 'Cached']);

    expect(Plan::getByName('Cached')->name)->toBe('Cached');
    expect(Cache::has('wave_plan_Cached'))->toBeTrue();

    Plan::clearCache();

    expect(Cache::has('wave_plan_Cached'))->toBeFalse();
    expect(Cache::has('wave_active_plans'))->toBeFalse();
});

test('role relationship resolves to the configured role model', function () {
    $plan = makePlan($this->role->id);

    expect($plan->role)->toBeInstanceOf(Role::class)
        ->and($plan->role->name)->toBe('pro');
});

test('casts features and limits to arrays', function () {
    $plan = makePlan($this->role->id, ['features' => ['X', 'Y'], 'limits' => ['api_keys' => 5]]);

    $fresh = $plan->fresh();

    expect($fresh->features)->toBe(['X', 'Y'])
        ->and($fresh->limits)->toBe(['api_keys' => 5]);
});
