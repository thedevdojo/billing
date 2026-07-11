<?php

namespace Devdojo\Billing\Actions\Paddle;

use Devdojo\Billing\Models\Subscription;
use Devdojo\Billing\Support\Config;
use Illuminate\Support\Facades\Http;

/**
 * One attempt at backfilling a local subscription's Paddle subscription id
 * from its transaction. Deliberately single-shot — retries belong to the
 * queue (Jobs\ResolvePaddleSubscriptionId), not to a sleep() loop inside
 * a web request.
 */
class AddSubscriptionIdFromTransaction
{
    /**
     * @return Subscription|null The updated local subscription, or null when
     *                           Paddle hasn't attached a subscription id yet.
     */
    public function __invoke($transactionId)
    {
        $endpoint = (Config::paddle('env') == 'sandbox') ? 'https://sandbox-api.paddle.com' : 'https://api.paddle.com';

        $response = Http::withToken(Config::paddle('api_key'))->get($endpoint.'/transactions/'.$transactionId);

        if (! $response->successful()) {
            return null;
        }

        $transaction = json_decode($response->body())->data ?? null;

        if (! isset($transaction->status) || is_null($transaction->subscription_id ?? null)) {
            return null;
        }

        $subscription = json_decode(Http::withToken(Config::paddle('api_key'))->get($endpoint.'/subscriptions/'.$transaction->subscription_id))->data ?? null;

        if (is_null($subscription)) {
            return null;
        }

        $latestSubscription = Subscription::where('vendor_transaction_id', $transaction->id)->where('status', 'active')->latest()->first();

        if (is_null($latestSubscription)) {
            return null;
        }

        $latestSubscription->vendor_subscription_id = $subscription->id;
        $latestSubscription->save();

        return $latestSubscription;
    }
}
