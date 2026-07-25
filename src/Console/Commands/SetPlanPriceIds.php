<?php

namespace Devdojo\Billing\Console\Commands;

use Devdojo\Billing\Models\Plan;
use Illuminate\Console\Command;

/**
 * Paste Stripe price IDs onto a plan from the CLI — the go-live step that
 * would otherwise need an admin panel or tinker. Clears the plan cache so
 * checkout sees the new IDs immediately (getActivePlans caches for 30 min).
 */
class SetPlanPriceIds extends Command
{
    protected $signature = 'billing:price-ids
        {plan? : Plan name (e.g. Pro); omit to list every plan}
        {--monthly= : Stripe price ID for the monthly cycle}
        {--yearly= : Stripe price ID for the yearly cycle}
        {--onetime= : Stripe price ID for a one-time purchase}';

    protected $description = 'Show or set the Stripe price IDs on a billing plan';

    public function handle(): int
    {
        $name = $this->argument('plan');

        if ($name === null) {
            $this->showPlans(Plan::orderBy('sort_order')->orderBy('id')->get());

            return self::SUCCESS;
        }

        $plan = Plan::where('name', $name)->first();

        if (! $plan) {
            $this->error("No plan named \"{$name}\". Available: ".Plan::pluck('name')->implode(', '));

            return self::FAILURE;
        }

        $updates = array_filter([
            'monthly_price_id' => $this->option('monthly'),
            'yearly_price_id' => $this->option('yearly'),
            'onetime_price_id' => $this->option('onetime'),
        ], fn ($value) => $value !== null);

        foreach ($updates as $column => $priceId) {
            if (! str_starts_with($priceId, 'price_')) {
                $this->error("{$column} \"{$priceId}\" doesn't look like a Stripe price ID (expected price_…). Product IDs (prod_…) won't work at checkout.");

                return self::FAILURE;
            }
        }

        if ($updates !== []) {
            $plan->update($updates);
            Plan::clearCache();
            $this->info("Updated {$plan->name} and cleared the plan cache.");
        }

        $this->showPlans(collect([$plan->refresh()]));

        return self::SUCCESS;
    }

    private function showPlans($plans): void
    {
        $this->table(
            ['Plan', 'Monthly', 'Yearly', 'One-time', 'Active'],
            $plans->map(fn (Plan $plan) => [
                $plan->name,
                $plan->monthly_price_id ?: '—',
                $plan->yearly_price_id ?: '—',
                $plan->onetime_price_id ?: '—',
                $plan->active ? 'yes' : 'no',
            ])->all(),
        );
    }
}
