<?php

namespace Devdojo\Billing\Http\Controllers;

use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Support\StripePortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Throwable;

class Stripe extends Controller
{
    /**
     * Open the customer portal. With ?plan= (and optionally ?cycle=), land on
     * Stripe's confirmation page for switching to that plan — the proration
     * preview, payment and 3D Secure all handled there — instead of the
     * portal home.
     */
    public function redirect_to_customer_portal(Request $request, StripePortal $portal): RedirectResponse
    {
        $subscription = auth()->user()->latestSubscription();

        if (blank($subscription?->vendor_customer_id)) {
            return redirect()->to($this->returnUrl());
        }

        $stripe = app(StripeClient::class);
        $params = [
            'customer' => $subscription->vendor_customer_id,
            'return_url' => $this->returnUrl(),
        ];

        try {
            $params['configuration'] = $portal->configurationId($this->returnUrl());
        } catch (ApiErrorException $e) {
            // Stripe's default configuration still opens a portal, just
            // without plan switching.
            report($e);
        }

        if (isset($params['configuration']) && $request->filled('plan')) {
            try {
                $flow = $portal->switchFlow($subscription, Plan::find($request->query('plan')), $request->query('cycle'), $this->returnUrl());

                if ($flow) {
                    return redirect()->to($stripe->billingPortal->sessions->create($params + ['flow_data' => $flow])->url);
                }
            } catch (ApiErrorException $e) {
                // Stripe refused this switch (e.g. a subscription it won't
                // update); the portal home still lets them manage the plan.
                report($e);
            }
        }

        return redirect()->to($stripe->billingPortal->sessions->create($params)->url);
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
