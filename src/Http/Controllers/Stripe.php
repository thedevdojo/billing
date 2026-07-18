<?php

namespace Devdojo\Billing\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Throwable;

class Stripe extends Controller
{
    public function redirect_to_customer_portal(): RedirectResponse
    {
        $latest_active_subscription = auth()->user()->latestSubscription();

        if (blank($latest_active_subscription?->vendor_customer_id)) {
            return redirect()->to($this->returnUrl());
        }

        $stripe = app(StripeClient::class);

        try {
            $billingPortal = $stripe->billingPortal->sessions->create([
                'customer' => $latest_active_subscription->vendor_customer_id,
                'return_url' => $this->returnUrl(),
            ]);
        } catch (ApiErrorException) {
            // A Stripe account with no default portal configuration can't
            // open a session. Create a sensible configuration once and retry
            // against it explicitly — never per-request, so the Stripe
            // account doesn't fill up with duplicate configurations.
            $configuration = $stripe->billingPortal->configurations->create([
                'business_profile' => [
                    'headline' => config('app.name'),
                ],
                'features' => [
                    'invoice_history' => ['enabled' => true],
                    'payment_method_update' => ['enabled' => true],
                    'subscription_cancel' => ['enabled' => true],
                ],
                'default_return_url' => $this->returnUrl(),
            ]);

            $billingPortal = $stripe->billingPortal->sessions->create([
                'customer' => $latest_active_subscription->vendor_customer_id,
                'configuration' => $configuration->id,
                'return_url' => $this->returnUrl(),
            ]);
        }

        return redirect()->to($billingPortal->url);
    }

    /**
     * Where the portal sends the customer back to. The config value may be a
     * route name — including a Folio page name, which Route::has() can't see
     * — or a plain path; try the name first and fall back to the path.
     */
    protected function returnUrl(): string
    {
        $target = config('devdojo.billing.settings.portal_return_route', 'settings.subscription');

        try {
            return route($target);
        } catch (Throwable) {
            return url($target);
        }
    }
}
