<?php

namespace Devdojo\Billing\Support;

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Support\Facades\Cache;
use Stripe\StripeClient;

/**
 * The customer portal only offers plan switching when its configuration lists
 * the prices a customer may move to. Stripe accounts rarely have that set up
 * (sandboxes never do), so the package owns one configuration built from the
 * active plans and keeps it in step with them.
 */
class StripePortal
{
    /** Marks the configuration this package manages on the Stripe account. */
    public const METADATA_KEY = 'devdojo_billing';

    public function __construct(protected StripeClient $stripe) {}

    /**
     * The managed configuration's id. Cached per plan catalog and Stripe
     * account, so Stripe is only touched again when a plan's prices change.
     */
    public function configurationId(string $returnUrl): string
    {
        $prices = Plan::where('active', 1)->get()
            ->flatMap(fn (Plan $plan) => [$plan->monthly_price_id, $plan->yearly_price_id])
            ->filter()->unique()->sort()->values()->all();

        $key = 'billing.stripe.portal_configuration.'.md5(json_encode([
            $prices, $returnUrl, hash('sha256', (string) Config::stripe('secret_key')),
        ]));

        return Cache::rememberForever($key, fn () => $this->sync($prices, $returnUrl));
    }

    /**
     * The portal flow that confirms a switch to $plan on $cycle, or null when
     * there is nothing to switch: an unknown plan or price, the price the
     * subscription already bills, or a subscription scheduled to cancel,
     * which the customer renews from the portal home first.
     */
    public function switchFlow(Subscription $subscription, ?Plan $plan, ?string $cycle, string $returnUrl): ?array
    {
        $cycle = in_array($cycle, ['month', 'year'], true) ? $cycle : $subscription->cycle;
        $price = match ($cycle) {
            'month' => $plan?->monthly_price_id,
            'year' => $plan?->yearly_price_id,
            default => null,
        };

        if (! $plan?->active || blank($price) || blank($subscription->vendor_subscription_id)) {
            return null;
        }

        $stripeSubscription = $this->stripe->subscriptions->retrieve($subscription->vendor_subscription_id);
        $items = $stripeSubscription->items->data;

        if ($stripeSubscription->cancel_at_period_end || filled($stripeSubscription->cancel_at)
            || count($items) !== 1 || $items[0]->price->id === $price) {
            return null;
        }

        return [
            'type' => 'subscription_update_confirm',
            'subscription_update_confirm' => [
                'subscription' => $stripeSubscription->id,
                'items' => [['id' => $items[0]->id, 'price' => $price, 'quantity' => 1]],
            ],
            'after_completion' => [
                'type' => 'redirect',
                'redirect' => ['return_url' => $returnUrl],
            ],
        ];
    }

    /** Update the managed configuration to match $prices, creating it once. */
    protected function sync(array $prices, string $returnUrl): string
    {
        $params = [
            'business_profile' => ['headline' => config('app.name')],
            'default_return_url' => $returnUrl,
            'features' => [
                'invoice_history' => ['enabled' => true],
                'payment_method_update' => ['enabled' => true],
                'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
                'subscription_update' => $this->subscriptionUpdate($prices),
            ],
        ];

        foreach ($this->stripe->billingPortal->configurations->all(['active' => true, 'limit' => 100])->data as $configuration) {
            if (($configuration->metadata[self::METADATA_KEY] ?? null) === 'managed') {
                return $this->stripe->billingPortal->configurations->update($configuration->id, $params)->id;
            }
        }

        return $this->stripe->billingPortal->configurations->create(
            $params + ['metadata' => [self::METADATA_KEY => 'managed']]
        )->id;
    }

    /**
     * Group the plan prices under their Stripe products (the portal lists
     * products, at most 10). Archived or one-time prices can't be switched to.
     */
    protected function subscriptionUpdate(array $prices): array
    {
        $products = [];

        foreach ($prices as $id) {
            $price = $this->stripe->prices->retrieve($id);

            if ($price->active && $price->recurring) {
                $products[$price->product][] = $price->id;
            }
        }

        if ($products === []) {
            return ['enabled' => false];
        }

        return [
            'enabled' => true,
            'default_allowed_updates' => ['price'],
            // Upgrades charge the prorated difference now; downgrades credit it.
            'proration_behavior' => 'always_invoice',
            'products' => collect($products)->take(10)
                ->map(fn (array $prices, string $product) => ['product' => $product, 'prices' => $prices])
                ->values()->all(),
        ];
    }
}
