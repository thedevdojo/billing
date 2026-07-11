<?php

namespace Devdojo\Billing\Database\Factories;

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'billable_type' => 'user',
            'billable_id' => 1,
            'plan_id' => Plan::factory(),
            'vendor_slug' => 'stripe',
            'vendor_customer_id' => 'cus_'.$this->faker->unique()->lexify('??????????'),
            'vendor_subscription_id' => 'sub_'.$this->faker->unique()->lexify('??????????'),
            'cycle' => 'month',
            'status' => 'active',
            'seats' => 1,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => 'cancelled', 'ends_at' => now()]);
    }

    public function paddle(): static
    {
        return $this->state(fn () => [
            'vendor_slug' => 'paddle',
            'vendor_transaction_id' => 'txn_'.$this->faker->unique()->lexify('??????????'),
        ]);
    }

    public function yearly(): static
    {
        return $this->state(fn () => ['cycle' => 'year']);
    }
}
