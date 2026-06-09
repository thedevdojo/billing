<?php

namespace Devdojo\Billing\Filament;

use Devdojo\Billing\Filament\Resources\Plans\PlanResource;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Registers the billing package's Filament resources (the Plan admin UI) into
 * a host panel. Register it in your AdminPanelProvider:
 *
 *     ->plugin(\Devdojo\Billing\Filament\BillingPlugin::make())
 */
class BillingPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'devdojo-billing';
    }

    public function register(Panel $panel): void
    {
        if (! config('foundation.features.billing', true)) {
            return;
        }

        $panel->resources([
            PlanResource::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
