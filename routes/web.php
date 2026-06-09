<?php

use Devdojo\Billing\Http\Controllers\Paddle;
use Devdojo\Billing\Http\Controllers\Stripe;
use Devdojo\Billing\Http\Controllers\Webhooks\PaddleWebhook;
use Devdojo\Billing\Http\Controllers\Webhooks\StripeWebhook;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Webhooks (public — no auth)
|--------------------------------------------------------------------------
| Paths are intentionally kept identical to Wave's originals so existing
| Stripe / Paddle dashboard webhook URLs keep working after extraction.
*/
Route::middleware(['web'])->group(function () {
    Route::post('webhook/stripe', [StripeWebhook::class, 'handler'])->name('billing.webhook.stripe');
    Route::post('webhook/paddle', [PaddleWebhook::class, 'handler'])
        ->middleware('paddle-webhook-signature')
        ->name('billing.webhook.paddle');
});

/*
|--------------------------------------------------------------------------
| Authenticated billing routes
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth'])->group(function () {
    // Stripe customer portal.
    Route::get('stripe/portal', [Stripe::class, 'redirect_to_customer_portal'])->name('stripe.portal');

    // Paddle invoice download (route name preserved for back-compat).
    Route::get('settings/invoices/{invoice}', [Paddle::class, 'invoice'])->name('wave.paddle.invoice');
});

/*
|--------------------------------------------------------------------------
| The "billing" landing route
|--------------------------------------------------------------------------
| Preserves the route name the Subscribed middleware redirects to. Points at
| the branded, package-owned checkout page (a Folio page).
*/
Route::redirect('billing', 'billing/checkout')->name('billing');
