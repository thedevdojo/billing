<?php

namespace Devdojo\Billing;

use Devdojo\Billing\Console\Commands\CancelExpiredSubscriptions;
use Devdojo\Billing\Console\Commands\SetPlanPriceIds;
use Devdojo\Billing\Http\Middleware\Subscribed;
use Devdojo\Billing\Http\Middleware\VerifyPaddleWebhookSignature;
use Devdojo\Billing\Http\Middleware\ViewBillingSetup;
use Devdojo\Billing\Livewire\Checkout;
use Devdojo\Billing\Livewire\Setup;
use Devdojo\Billing\Livewire\Update;
use Devdojo\Billing\Support\Config;
use Devdojo\Billing\Support\Config as BillingConfig;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Folio\Folio;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Stripe\StripeClient;

class BillingServiceProvider extends ServiceProvider
{
    /**
     * Register the application services.
     */
    public function register(): void
    {
        // Automatically apply the package configuration.
        $this->mergeConfigFrom(__DIR__.'/../config/devdojo/billing/keys.php', 'devdojo.billing.keys');
        $this->mergeConfigFrom(__DIR__.'/../config/devdojo/billing/language.php', 'devdojo.billing.language');
        $this->mergeConfigFrom(__DIR__.'/../config/devdojo/billing/style.php', 'devdojo.billing.style');
        $this->mergeConfigFrom(__DIR__.'/../config/devdojo/billing/settings.php', 'devdojo.billing.settings');

        // One shared, container-resolved Stripe client: every call site asks
        // the container instead of newing one up, so tests (and hosts) can
        // swap in a double with app()->instance(StripeClient::class, …).
        $this->app->bind(StripeClient::class, function () {
            return new StripeClient(Config::stripe('secret_key'));
        });

        // Make sure Livewire assets are injected for the billing pages even when
        // the host disables Livewire auto-injection (Octane-compatible).
        config()->set('livewire.inject_assets', true);
    }

    /**
     * Bootstrap the application services.
     */
    public function boot(): void
    {
        // Always register the user morph alias (also relied on by devdojo/accounts)
        // and the migrations/commands, regardless of the feature toggle, so data
        // and schema stay intact when billing is turned off and back on.
        $this->registerMorphMap();

        if ($this->app->runningInConsole()) {
            $this->commands([
                CancelExpiredSubscriptions::class,
                SetPlanPriceIds::class,
            ]);

            $this->registerPublishing();
        }

        // Feature toggle (default-on when no foundation config is present).
        if (! config('foundation.features.billing', true)) {
            return;
        }

        $this->registerMiddleware();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'billing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->registerComponentPaths();
        $this->registerBillingFolioDirectory();
        $this->registerVoltDirectory();
        $this->registerLivewireComponents();
        $this->registerBladeDirectives();
    }

    private function registerMiddleware(): void
    {
        Route::middlewareGroup('view-billing-setup', [ViewBillingSetup::class]);

        $router = $this->app['router'];
        $router->aliasMiddleware('subscribed', Subscribed::class);
        $router->aliasMiddleware('paddle-webhook-signature', VerifyPaddleWebhookSignature::class);
    }

    private function registerComponentPaths(): void
    {
        // Registered without a prefix so the existing <x-billing.button> /
        // <x-billing.billing_cycle_toggle> references resolve unchanged.
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components');
    }

    private function registerBillingFolioDirectory(): void
    {
        $pagesDirectory = __DIR__.'/../resources/views/pages';
        if (File::exists($pagesDirectory)) {
            Folio::path($pagesDirectory)->middleware([
                '*' => [
                    //
                ],
            ]);
        }
    }

    private function registerVoltDirectory(): void
    {
        $pagesDirectory = __DIR__.'/../resources/views/pages';
        if (File::exists($pagesDirectory)) {
            $this->app->booted(function () use ($pagesDirectory) {
                Volt::mount($pagesDirectory);
            });
        }
    }

    private function registerLivewireComponents(): void
    {
        Livewire::component('billing.checkout', Checkout::class);
        Livewire::component('billing.update', Update::class);
        Livewire::component('billing.setup.appearance', Setup\Appearance::class);
        Livewire::component('billing.setup.language', Setup\Language::class);
        Livewire::component('billing.setup.keys', Setup\Keys::class);
    }

    private function registerMorphMap(): void
    {
        $userModel = BillingConfig::userModel();

        if (! $userModel) {
            return;
        }

        // Register the user morph alias non-destructively so we coexist with
        // the host's morph map. We intentionally register ONLY 'users' (and not
        // 'user') so the User's getMorphClass() stays 'users' — the alias Spatie
        // role pivots are stored under. The subscriptions table uses the literal
        // string 'user' for billable_type, but that is only ever read back via an
        // explicit belongsTo relationship (never a morphTo), so it needs no alias.
        $map = Relation::morphMap();

        if (! array_key_exists('users', $map)) {
            Relation::morphMap(['users' => $userModel]);
        }
    }

    private function registerBladeDirectives(): void
    {
        Blade::if('subscriber', function () {
            return ! auth()->guest() && auth()->user()->subscriber();
        });

        Blade::if('notsubscriber', function () {
            return ! auth()->guest() && ! auth()->user()->subscriber();
        });

        Blade::if('subscribed', function ($plan) {
            return ! auth()->guest() && auth()->user()->subscribedToPlan($plan);
        });

        Blade::if('canUseFeature', function (string $feature, int $amount = 1) {
            return ! auth()->guest() && auth()->user()->canUseFeature($feature, $amount);
        });

        Blade::if('featureNearLimit', function (string $feature, float $threshold = 0.8) {
            return ! auth()->guest() && auth()->user()->featureNearLimit($feature, $threshold);
        });

        Blade::if('featureLimitReached', function (string $feature) {
            return ! auth()->guest() && auth()->user()->featureLimitReached($feature);
        });
    }

    private function registerPublishing(): void
    {
        $this->publishes([
            __DIR__.'/../config/' => config_path('/'),
        ], 'billing:config');

        $this->publishes([
            __DIR__.'/../public' => public_path('billing'),
        ], 'billing:assets');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'billing:migrations');

        $this->publishes([
            __DIR__.'/../resources/views/components/elements' => resource_path('views/components/billing/elements'),
        ], 'billing:components');
    }
}
