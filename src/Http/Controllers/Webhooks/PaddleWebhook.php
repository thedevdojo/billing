<?php

namespace Devdojo\Billing\Http\Controllers\Webhooks;

use Devdojo\Billing\Http\Controllers\Controller;
use Devdojo\Billing\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaddleWebhook extends Controller
{
    public $paddle_url;

    public function handler(Request $request): JsonResponse
    {
        $event = $request->get('event_type', null);

        switch ($event) {
            case 'subscription.canceled':
                $this->subscriptionCancelled($request);
                break;
            default:
                break;
        }

        return response()->json(['message' => 'Webhook handled successfully'], 200);
    }

    protected function subscriptionCancelled(Request $request)
    {
        $subscriptionId = $request->input('data.id'); // Adjusted to match the payload structure

        // Ensure the subscription ID is provided
        if (is_null($subscriptionId)) {
            Log::warning('Subscription ID missing in subscriptionCancelled webhook.');

            return;
        }

        $subscription = Subscription::where('vendor_subscription_id', $subscriptionId)->where('status', 'active')->first();
        $subscription->cancel();
    }
}
