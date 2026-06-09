<?php

use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Models\Plan;
use Spatie\Permission\Models\Role;

/**
 * The checkout *view* depends on Filament components (modals), which are a soft
 * dependency only present in a host app. Here we exercise the component's plan
 * cycle logic directly; full rendering is covered in the host (Wave) test pass.
 */
beforeEach(function () {
    $this->role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);
});

test('checkout reports both cycles when plans have monthly and yearly prices', function () {
    Plan::create([
        'name' => 'Pro', 'description' => 'Pro plan', 'features' => ['a'],
        'monthly_price' => '10', 'yearly_price' => '100',
        'monthly_price_id' => 'price_m', 'yearly_price_id' => 'price_y',
        'active' => true, 'role_id' => $this->role->id,
    ]);

    $component = new Checkout();
    $component->updateCycleBasedOnPlans();

    expect($component->billing_cycle_available)->toBe('both');
});

test('checkout reports monthly only when no yearly price ids exist', function () {
    Plan::create([
        'name' => 'Basic', 'description' => 'Basic plan', 'features' => ['a'],
        'monthly_price' => '5', 'monthly_price_id' => 'price_m_only',
        'active' => true, 'role_id' => $this->role->id,
    ]);

    $component = new Checkout();
    $component->updateCycleBasedOnPlans();

    expect($component->billing_cycle_available)->toBe('month');
});

test('checkout reports yearly only and selects yearly when no monthly price ids exist', function () {
    Plan::create([
        'name' => 'Annual', 'description' => 'Annual plan', 'features' => ['a'],
        'yearly_price' => '100', 'yearly_price_id' => 'price_y_only',
        'active' => true, 'role_id' => $this->role->id,
    ]);

    $component = new Checkout();
    $component->updateCycleBasedOnPlans();

    expect($component->billing_cycle_available)->toBe('year')
        ->and($component->billing_cycle_selected)->toBe('year');
});
