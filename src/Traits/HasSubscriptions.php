<?php

namespace Devdojo\Billing\Traits;

use Carbon\Carbon;
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Exception;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Stripe\StripeClient;

trait HasSubscriptions
{
    public function onTrial()
    {
        if (is_null($this->trial_ends_at)) {
            return false;
        }
        if ($this->subscriber()) {
            return false;
        }

        return true;
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'billable_id')->where('billable_type', 'user');
    }

    public function subscriber()
    {
        // Use cache if available, otherwise direct query
        if (app()->bound('cache')) {
            try {
                return Cache::remember("user_subscriber_{$this->id}", 300, function () {
                    return $this->subscriptions()->where('status', 'active')->exists();
                });
            } catch (Exception $e) {
                // Fallback to direct query if cache fails
            }
        }

        return $this->subscriptions()->where('status', 'active')->exists();
    }

    public function subscribedToPlan($planSlug)
    {
        // Use cache if available, otherwise direct query
        if (app()->bound('cache')) {
            try {
                return Cache::remember("user_plan_{$this->id}_{$planSlug}", 300, function () use ($planSlug) {
                    $plan = Plan::getByName($planSlug);
                    if (! $plan) {
                        return false;
                    }

                    return $this->subscriptions()->where('plan_id', $plan->id)->where('status', 'active')->exists();
                });
            } catch (Exception $e) {
                // Fallback to direct query if cache fails
            }
        }

        $plan = Plan::where('name', $planSlug)->first();
        if (! $plan) {
            return false;
        }

        return $this->subscriptions()->where('plan_id', $plan->id)->where('status', 'active')->exists();
    }

    public function plan()
    {
        $latest_subscription = $this->latestSubscription();

        if (! $latest_subscription) {
            return null;
        }

        return Plan::find($latest_subscription->plan_id);
    }

    public function planInterval()
    {
        $latest_subscription = $this->latestSubscription();

        if (! $latest_subscription) {
            return null;
        }

        return match ($latest_subscription->cycle) {
            'month' => 'Monthly',
            'onetime' => 'Lifetime',
            default => 'Yearly',
        };
    }

    public function latestSubscription()
    {
        return $this->subscriptions()->where('status', 'active')->orderByDesc('created_at')->first();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'billable_id')->where('status', 'active')->orderByDesc('created_at');
    }

    public function switchPlans(Plan $plan)
    {
        if (! method_exists($this, 'syncRoles')) {
            return;
        }

        $this->syncRoles([]);
        $this->assignRole($plan->role->name);
    }

    public function invoices()
    {
        $user_invoices = [];

        if ($this->subscriptions()->doesntExist()) {
            return $user_invoices;
        }

        if (Config::billingProvider() == 'stripe') {
            $stripe = app(StripeClient::class);

            // One fetch per distinct Stripe customer — several subscription
            // rows usually share a customer, and refetching per row listed
            // every invoice more than once.
            $customerIds = $this->subscriptions()->get()->pluck('vendor_customer_id')->filter()->unique();

            foreach ($customerIds as $customerId) {
                $invoices = $stripe->invoices->all(['customer' => $customerId, 'limit' => 100]);

                foreach ($invoices as $invoice) {
                    // Stripe's `created` is a unix timestamp — Carbon::parse
                    // can't read it.
                    array_push($user_invoices, (object) [
                        'id' => $invoice->id,
                        'number' => $invoice->number ?? null,
                        'status' => $invoice->status ?? null,
                        'created' => Carbon::createFromTimestamp($invoice->created)->isoFormat('MMM D, YYYY'),
                        'total' => number_format(($invoice->total / 100), 2, '.', ' '),
                        'currency' => strtoupper($invoice->currency ?? 'usd'),
                        'download' => $invoice->invoice_pdf,
                    ]);
                }
            }
        } else {
            // Only cancelled subscriptions leave the active-only relation
            // empty — there is nothing to list against Paddle then.
            $subscription = $this->subscription;

            if (! $subscription) {
                return $user_invoices;
            }

            $paddle_url = (Config::paddle('env') == 'sandbox') ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';
            $response = Http::withToken(Config::paddle('api_key'))->get($paddle_url.'/transactions', [
                'subscription_id' => $subscription->vendor_subscription_id,
            ]);

            // A failed or malformed Paddle response yields an empty list —
            // never a fatal on a missing `data` key.
            if ($response->failed()) {
                return $user_invoices;
            }

            $responseJson = json_decode($response->body());

            if (! isset($responseJson->data) || ! is_iterable($responseJson->data)) {
                return $user_invoices;
            }

            foreach ($responseJson->data as $invoice) {
                array_push($user_invoices, (object) [
                    'id' => $invoice->id,
                    'number' => $invoice->invoice_number ?? null,
                    'status' => $invoice->status ?? null,
                    'created' => Carbon::parse($invoice->created_at)->isoFormat('MMM D, YYYY'),
                    'total' => number_format(($invoice->details->totals->subtotal / 100), 2, '.', ' '),
                    'currency' => $invoice->currency_code ?? 'USD',
                    'download' => '/settings/invoices/'.$invoice->id,
                ]);
            }
        }

        return $user_invoices;
    }

    /**
     * Clear user-related subscription caches when data changes.
     */
    public function clearUserCache()
    {
        // Only clear cache if it's available
        if (app()->bound('cache')) {
            try {
                Cache::forget("user_subscriber_{$this->id}");
                Cache::forget("user_admin_{$this->id}");

                // Clear plan-specific caches
                $plans = Plan::pluck('name');
                foreach ($plans as $planName) {
                    Cache::forget("user_plan_{$this->id}_{$planName}");
                }
            } catch (Exception $e) {
                // Silently handle cache clearing failures
            }
        }
    }
}
