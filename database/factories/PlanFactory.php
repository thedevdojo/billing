<?php

namespace Devdojo\Billing\Database\Factories;

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Support\Config;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->unique()->word()).' Plan',
            'description' => $this->faker->sentence(),
            'features' => ['Feature one', 'Feature two'],
            'monthly_price' => '10',
            'yearly_price' => '100',
            'active' => true,
            'default' => false,
            'role_id' => $this->defaultRoleId(),
            'sort_order' => 0,
        ];
    }

    public function withStripePrices(): static
    {
        return $this->state(fn () => [
            'monthly_price_id' => 'price_'.$this->faker->unique()->lexify('??????????'),
            'yearly_price_id' => 'price_'.$this->faker->unique()->lexify('??????????'),
        ]);
    }

    public function withLimits(array $limits): static
    {
        return $this->state(fn () => ['limits' => $limits]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }

    /** First existing role, or a freshly created "registered" role. */
    protected function defaultRoleId(): int
    {
        $roleModel = Config::roleModel();

        return $roleModel::query()->value('id')
            ?? $roleModel::create(['name' => 'registered', 'guard_name' => 'web'])->id;
    }
}
