<?php

namespace Devdojo\Billing\Http\Controllers;

use Devdojo\Billing\Support\Config;
use Illuminate\Http\RedirectResponse;
use Stripe\StripeClient;

class Stripe extends Controller
{
    public function redirect_to_customer_portal(): RedirectResponse
    {
        $latest_active_subscription = auth()->user()->latestSubscription();

        $stripe = new StripeClient(Config::stripe('secret_key'));

        $stripe->billingPortal->configurations->create([
            'business_profile' => [
                'headline' => config('app.name'),
            ],
            'features' => ['invoice_history' => ['enabled' => true]],
        ]);

        $billingPortal = $stripe->billingPortal->sessions->create([
            'customer' => $latest_active_subscription->vendor_customer_id,
            'return_url' => route(config('devdojo.billing.settings.portal_return_route', 'settings.subscription')),
        ]);

        return redirect()->to($billingPortal->url);
    }
}
