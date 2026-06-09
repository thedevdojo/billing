<?php

/**
 * Plan Feature Limits Test Suite (isolated)
 *
 * Proves the HasPlanFeatures trait + Plan model work against a host-provided
 * User model and Spatie roles, using only the billing package classes.
 */

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Tests\Models\ApiKey;
use Devdojo\Billing\Tests\Models\User;
use Spatie\Permission\Models\Role;

function subscribe(User $user, Plan $plan): Subscription
{
    return Subscription::create([
        'billable_type' => 'user',
        'billable_id' => $user->id,
        'plan_id' => $plan->id,
        'vendor_slug' => 'stripe',
        'vendor_customer_id' => 'cus_'.uniqid(),
        'vendor_subscription_id' => 'sub_'.uniqid(),
        'cycle' => 'month',
        'status' => 'active',
        'seats' => 1,
    ]);
}

beforeEach(function () {
    // The api_keys feature is backed by the stub ApiKey model.
    config(['limits.features.api_keys' => ['model' => ApiKey::class, 'column' => 'user_id']]);

    $this->user = User::create(['name' => 'Tester', 'email' => 'tester@example.com']);

    $this->freeRole = Role::firstOrCreate(['name' => 'free'], ['guard_name' => 'web']);
    $this->proRole = Role::firstOrCreate(['name' => 'pro'], ['guard_name' => 'web']);
    $this->adminRole = Role::firstOrCreate(['name' => 'admin'], ['guard_name' => 'web']);

    $this->freePlan = Plan::create([
        'name' => 'Free',
        'description' => 'Free plan for testing',
        'features' => ['Basic features'],
        'monthly_price' => '0.00',
        'active' => true,
        'role_id' => $this->freeRole->id,
        'limits' => ['api_keys' => 1],
    ]);

    $this->proPlan = Plan::create([
        'name' => 'Pro',
        'description' => 'Pro plan for testing',
        'features' => ['All features'],
        'monthly_price' => '10.00',
        'active' => true,
        'role_id' => $this->proRole->id,
        'limits' => ['api_keys' => 10],
    ]);

    $this->unlimitedPlan = Plan::create([
        'name' => 'Enterprise',
        'description' => 'Enterprise plan with no limits',
        'features' => ['Unlimited everything'],
        'monthly_price' => '100.00',
        'active' => true,
        'role_id' => $this->proRole->id,
        'limits' => ['api_keys' => -1],
    ]);
});

test('user can get feature limit from plan', function () {
    subscribe($this->user, $this->freePlan);

    expect($this->user->featureLimit('api_keys'))->toBe(1);
});

test('user can get higher limit from pro plan', function () {
    subscribe($this->user, $this->proPlan);

    expect($this->user->featureLimit('api_keys'))->toBe(10);
});

test('unlimited limit returns null', function () {
    subscribe($this->user, $this->unlimitedPlan);

    expect($this->user->featureLimit('api_keys'))->toBeNull();
});

test('user without plan gets default limit', function () {
    config(['limits.defaults.api_keys' => 1]);

    expect($this->user->featureLimit('api_keys'))->toBe(1);
});

test('user without plan gets unlimited for undefined feature', function () {
    config(['limits.defaults' => []]);

    expect($this->user->featureLimit('undefined_feature'))->toBeNull();
});

test('admin bypasses all limits', function () {
    $this->user->assignRole('admin');
    config(['limits.admin_bypass' => true]);

    subscribe($this->user, $this->freePlan);

    expect($this->user->featureLimit('api_keys'))->toBeNull();
});

test('admin bypass can be disabled', function () {
    $this->user->assignRole('admin');
    config(['limits.admin_bypass' => false]);

    subscribe($this->user, $this->freePlan);

    expect($this->user->featureLimit('api_keys'))->toBe(1);
});

test('feature usage counts correctly', function () {
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);

    expect($this->user->featureUsage('api_keys'))->toBe(2);
});

test('feature usage is cached within request', function () {
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);

    $usage1 = $this->user->featureUsage('api_keys');

    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);
    $usage2 = $this->user->featureUsage('api_keys');

    expect($usage1)->toBe(1)
        ->and($usage2)->toBe(1);

    $this->user->clearFeatureUsageCache();
    $usage3 = $this->user->featureUsage('api_keys');

    expect($usage3)->toBe(2);
});

test('canUseFeature returns true when under limit', function () {
    subscribe($this->user, $this->proPlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);

    expect($this->user->canUseFeature('api_keys'))->toBeTrue();
});

test('canUseFeature returns false when at limit', function () {
    subscribe($this->user, $this->freePlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);

    expect($this->user->canUseFeature('api_keys'))->toBeFalse();
});

test('canUseFeature with amount parameter', function () {
    subscribe($this->user, $this->proPlan);

    for ($i = 1; $i <= 8; $i++) {
        ApiKey::create(['user_id' => $this->user->id, 'name' => "Key {$i}", 'key' => "test_key_{$i}"]);
    }
    $this->user->clearFeatureUsageCache();

    expect($this->user->canUseFeature('api_keys', 2))->toBeTrue()
        ->and($this->user->canUseFeature('api_keys', 3))->toBeFalse();
});

test('featureRemaining returns correct value', function () {
    subscribe($this->user, $this->proPlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);

    expect($this->user->featureRemaining('api_keys'))->toBe(8);
});

test('featureRemaining returns null for unlimited', function () {
    subscribe($this->user, $this->unlimitedPlan);

    expect($this->user->featureRemaining('api_keys'))->toBeNull();
});

test('featureLimitReached returns correct boolean', function () {
    subscribe($this->user, $this->freePlan);

    expect($this->user->featureLimitReached('api_keys'))->toBeFalse();

    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    $this->user->clearFeatureUsageCache();

    expect($this->user->featureLimitReached('api_keys'))->toBeTrue();
});

test('allFeatureLimits returns plan limits array', function () {
    subscribe($this->user, $this->proPlan);

    expect($this->user->allFeatureLimits())->toBe(['api_keys' => 10]);
});

test('allFeatureLimits returns defaults for user without plan', function () {
    config(['limits.defaults' => ['api_keys' => 1]]);

    expect($this->user->allFeatureLimits())->toBe(['api_keys' => 1]);
});

test('plan model getLimit helper works', function () {
    expect($this->freePlan->getLimit('api_keys'))->toBe(1)
        ->and($this->proPlan->getLimit('api_keys'))->toBe(10)
        ->and($this->unlimitedPlan->getLimit('api_keys'))->toBeNull();
});

test('plan model hasLimit helper works', function () {
    expect($this->freePlan->hasLimit('api_keys'))->toBeTrue()
        ->and($this->freePlan->hasLimit('undefined'))->toBeFalse();
});

test('zero limit disables feature', function () {
    $disabledPlan = Plan::create([
        'name' => 'Disabled',
        'description' => 'Plan with disabled feature',
        'features' => ['Limited features'],
        'monthly_price' => '0.00',
        'active' => true,
        'role_id' => $this->freeRole->id,
        'limits' => ['api_keys' => 0],
    ]);

    subscribe($this->user, $disabledPlan);

    expect($this->user->featureLimit('api_keys'))->toBe(0)
        ->and($this->user->canUseFeature('api_keys'))->toBeFalse();
});

test('undefined feature in plan returns unlimited', function () {
    subscribe($this->user, $this->freePlan);

    expect($this->user->featureLimit('undefined_feature'))->toBeNull()
        ->and($this->user->canUseFeature('undefined_feature'))->toBeTrue();
});

test('featureUsagePercent returns correct percentage', function () {
    subscribe($this->user, $this->proPlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 3', 'key' => 'test_key_3']);

    expect($this->user->featureUsagePercent('api_keys'))->toBe(30.0);
});

test('featureUsagePercent returns null for unlimited', function () {
    subscribe($this->user, $this->unlimitedPlan);

    expect($this->user->featureUsagePercent('api_keys'))->toBeNull();
});

test('featureUsagePercent caps at 100', function () {
    subscribe($this->user, $this->freePlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);

    expect($this->user->featureUsagePercent('api_keys'))->toBe(100.0);
});

test('featureNearLimit returns true when approaching limit', function () {
    subscribe($this->user, $this->proPlan);

    for ($i = 1; $i <= 8; $i++) {
        ApiKey::create(['user_id' => $this->user->id, 'name' => "Key {$i}", 'key' => "test_key_{$i}"]);
    }

    expect($this->user->featureNearLimit('api_keys'))->toBeTrue()
        ->and($this->user->featureNearLimit('api_keys', 0.9))->toBeFalse();
});

test('featureNearLimit returns false when well under limit', function () {
    subscribe($this->user, $this->proPlan);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 1', 'key' => 'test_key_1']);
    ApiKey::create(['user_id' => $this->user->id, 'name' => 'Key 2', 'key' => 'test_key_2']);

    expect($this->user->featureNearLimit('api_keys'))->toBeFalse();
});

test('featureNearLimit returns false for unlimited', function () {
    subscribe($this->user, $this->unlimitedPlan);

    for ($i = 1; $i <= 100; $i++) {
        ApiKey::create(['user_id' => $this->user->id, 'name' => "Key {$i}", 'key' => "test_key_{$i}"]);
    }
    $this->user->clearFeatureUsageCache();

    expect($this->user->featureNearLimit('api_keys'))->toBeFalse();
});

test('featureNearLimit with custom threshold', function () {
    subscribe($this->user, $this->proPlan);

    for ($i = 1; $i <= 5; $i++) {
        ApiKey::create(['user_id' => $this->user->id, 'name' => "Key {$i}", 'key' => "test_key_{$i}"]);
    }

    expect($this->user->featureNearLimit('api_keys', 0.5))->toBeTrue()
        ->and($this->user->featureNearLimit('api_keys', 0.6))->toBeFalse();
});
