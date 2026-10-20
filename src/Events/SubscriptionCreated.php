<?php

namespace Devdojo\Billing\Events;

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A checkout was fulfilled into a brand-new local subscription. Fired once
 * per subscription (the fulfilment is idempotent), after the row and the
 * role are in place — the host app's hook for analytics, welcome mail, or
 * anything that should happen the moment someone becomes a paying customer.
 */
class SubscriptionCreated
{
    use Dispatchable;

    public function __construct(
        public Subscription $subscription,
        public ?Plan $plan,
        public mixed $billable,
        public string $source = 'stripe',
    ) {}
}
