<?php

use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
 * Full render coverage for the checkout view — the Filament modal and the
 * host app's <x-button> are soft dependencies, stubbed under tests/stubs.
 */
beforeEach(function () {
    Blade::anonymousComponentPath(__DIR__.'/../stubs/filament', 'filament');
    Blade::anonymousComponentPath(__DIR__.'/../stubs/app');

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);
});

test('checkout renders an empty state when no plans are available', function () {
    config(['devdojo.billing.settings.billing_provider' => 'stripe']);

    $this->actingAs($this->user);

    Livewire::test(Checkout::class)
        ->assertSee('No plans are available right now');
});

test('the free plan renders as a full-width banner marked as the current plan', function () {
    config(['devdojo.billing.settings.billing_provider' => 'stripe']);

    foreach (['registered', 'pro'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    Plan::create([
        'name' => 'Free', 'description' => 'The free tier', 'features' => ['50 credits', 'Up to 3 sites'],
        'monthly_price' => '0', 'default' => true, 'active' => true, 'sort_order' => 0,
        'role_id' => Role::where('name', 'registered')->first()->id,
    ]);

    $pro = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'pri_pro_month',
        'active' => true, 'sort_order' => 1,
        'role_id' => Role::where('name', 'pro')->first()->id,
    ]);

    // A never-subscribed user is on the default (free) plan: the banner
    // carries the explicit indicator, and the free tier stays out of the
    // paid grid (no "You're on Free" card button).
    $this->actingAs($this->user);

    Livewire::test(Checkout::class)
        ->assertSeeHtml('dusk="free-plan-banner"')
        ->assertSeeHtml('dusk="current-plan-indicator"')
        ->assertSee('You are on this plan')
        ->assertSee('Upgrade to Pro')
        // …Html variants: the template's apostrophe is literal, but assertSee escapes it.
        ->assertDontSeeHtml("You're on Free");

    // A paid subscriber isn't "on" the free plan — the banner drops the
    // indicator, and their own plan card marks current instead.
    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $pro->id, 'vendor_slug' => 'stripe',
        'vendor_subscription_id' => 'sub_str_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    // subscriber() memoizes per-user for 300s — the first render above cached
    // "not a subscriber", so the new subscription must bust it.
    Cache::forget("user_subscriber_{$this->user->id}");

    Livewire::test(Checkout::class)
        ->assertSeeHtml('dusk="free-plan-banner"')
        ->assertDontSeeHtml('dusk="current-plan-indicator"')
        ->assertSee('Included with every account')
        ->assertSeeHtml("You're on Pro");
});

test('each paddle change-plan modal carries a per-plan id', function () {
    config([
        'devdojo.billing.settings.billing_provider' => 'paddle',
        'devdojo.billing.keys.paddle.api_key' => 'pdl_test_key',
        'devdojo.billing.keys.paddle.env' => 'sandbox',
        'devdojo.billing.keys.paddle.public_key' => 'pdl_pub_key',
    ]);

    foreach (['pro', 'premium', 'business'] as $role) {
        Role::firstOrCreate(['name' => $role], ['guard_name' => 'web']);
    }

    $pro = Plan::create([
        'name' => 'Pro', 'description' => 'Pro', 'features' => ['a'],
        'monthly_price' => '10', 'monthly_price_id' => 'pri_pro_month',
        'active' => true, 'role_id' => Role::where('name', 'pro')->first()->id,
    ]);

    $premium = Plan::create([
        'name' => 'Premium', 'description' => 'Premium', 'features' => ['a'],
        'monthly_price' => '20', 'monthly_price_id' => 'pri_premium_month',
        'active' => true, 'role_id' => Role::where('name', 'premium')->first()->id,
    ]);

    $business = Plan::create([
        'name' => 'Business', 'description' => 'Business', 'features' => ['a'],
        'monthly_price' => '40', 'monthly_price_id' => 'pri_business_month',
        'active' => true, 'role_id' => Role::where('name', 'business')->first()->id,
    ]);

    Subscription::create([
        'billable_type' => 'user', 'billable_id' => $this->user->id,
        'plan_id' => $pro->id, 'vendor_slug' => 'paddle',
        'vendor_subscription_id' => 'sub_pdl_1',
        'cycle' => 'month', 'status' => 'active', 'seats' => 1,
    ]);

    $this->actingAs($this->user);

    // Every non-current plan card renders a switch modal (the current plan
    // shows a plain "You're on …" state instead) — the ids and the
    // close-modal dispatch target must be suffixed per plan, or every
    // dispatch hits the first modal in the DOM.
    Livewire::test(Checkout::class, ['change' => true])
        ->assertSeeHtml('id="change-plan-modal-'.$premium->id.'"')
        ->assertSeeHtml('id="change-plan-modal-'.$business->id.'"')
        ->assertSeeHtml("{ id: 'change-plan-modal-{$premium->id}' }")
        ->assertSeeHtml("{ id: 'change-plan-modal-{$business->id}' }")
        ->assertSeeHtml('id="modal-title-'.$premium->id.'"')
        ->assertSeeHtml('id="modal-title-'.$business->id.'"')
        ->assertDontSeeHtml('id="change-plan-modal"')
        ->assertDontSeeHtml('id="modal-title"');
});

test('checkout rings the configured plan as most popular, else the middle tier', function () {
    config(['devdojo.billing.settings.billing_provider' => 'stripe']);

    $role = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);

    foreach (['Starter' => 10, 'Growth' => 20, 'Scale' => 40] as $name => $price) {
        Plan::create([
            'name' => $name, 'description' => $name, 'features' => ['a'],
            'monthly_price' => (string) $price, 'active' => true, 'role_id' => $role->id, 'sort_order' => $price,
        ]);
    }

    $this->actingAs($this->user);

    // Default: the middle of three.
    Livewire::test(Checkout::class)->assertSeeInOrder(['Starter', 'Most popular', 'Growth', 'Scale']);

    // Named: the first tier carries it instead.
    config(['devdojo.billing.settings.highlight_plan' => 'Starter']);
    Livewire::test(Checkout::class)->assertSeeInOrder(['Most popular', 'Starter', 'Growth', 'Scale']);

    // A name no plan carries falls back to the middle.
    config(['devdojo.billing.settings.highlight_plan' => 'Nope']);
    Livewire::test(Checkout::class)->assertSeeInOrder(['Starter', 'Most popular', 'Growth']);
});
