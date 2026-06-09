<?php

namespace Devdojo\Billing\Livewire\Setup;

use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

class Keys extends Component
{
    public $billing_provider;

    public $stripe_publishable_key;

    public $stripe_secret_key;

    public $stripe_webhook_secret;

    public $paddle_vendor_id;

    public $paddle_api_key;

    public $paddle_env;

    public $paddle_public_key;

    public $paddle_webhook_secret;

    public function mount()
    {
        $this->billing_provider = config('devdojo.billing.settings.billing_provider');
        $this->stripe_publishable_key = config('devdojo.billing.keys.stripe.publishable_key');
        $this->stripe_secret_key = config('devdojo.billing.keys.stripe.secret_key');
        $this->stripe_webhook_secret = config('devdojo.billing.keys.stripe.webhook_secret');
        $this->paddle_vendor_id = config('devdojo.billing.keys.paddle.vendor_id');
        $this->paddle_api_key = config('devdojo.billing.keys.paddle.api_key');
        $this->paddle_env = config('devdojo.billing.keys.paddle.env');
        $this->paddle_public_key = config('devdojo.billing.keys.paddle.public_key');
        $this->paddle_webhook_secret = config('devdojo.billing.keys.paddle.webhook_secret');
    }

    public function updatedBillingProvider($value)
    {
        \Config::write('devdojo.billing.settings.billing_provider', $value);
        $this->saved();
    }

    public function updatedStripePublishableKey($value)
    {
        $this->writeKey('stripe.publishable_key', $value);
    }

    public function updatedStripeSecretKey($value)
    {
        $this->writeKey('stripe.secret_key', $value);
    }

    public function updatedStripeWebhookSecret($value)
    {
        $this->writeKey('stripe.webhook_secret', $value);
    }

    public function updatedPaddleVendorId($value)
    {
        $this->writeKey('paddle.vendor_id', $value);
    }

    public function updatedPaddleApiKey($value)
    {
        $this->writeKey('paddle.api_key', $value);
    }

    public function updatedPaddleEnv($value)
    {
        $this->writeKey('paddle.env', $value);
    }

    public function updatedPaddlePublicKey($value)
    {
        $this->writeKey('paddle.public_key', $value);
    }

    public function updatedPaddleWebhookSecret($value)
    {
        $this->writeKey('paddle.webhook_secret', $value);
    }

    private function writeKey($key, $value)
    {
        \Config::write('devdojo.billing.keys.'.$key, $value);
        $this->saved();
    }

    private function saved()
    {
        Artisan::call('config:clear');
        $this->js('savedMessageOpen()');
    }

    public function render()
    {
        return view('billing::livewire.setup.keys');
    }
}
