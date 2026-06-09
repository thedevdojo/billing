<?php

namespace Devdojo\Billing\Support;

use Spatie\Permission\Models\Role;

/**
 * Centralizes configuration reads for the billing package.
 *
 * Every value prefers the package namespace (devdojo.billing.*) and falls back
 * to the legacy Wave namespace (wave.*) so applications that have not yet
 * migrated their configuration keep working during the transition.
 */
class Config
{
    /**
     * The host application's User model class.
     */
    public static function userModel(): string
    {
        return config('devdojo.billing.settings.user_model')
            ?? config('wave.user_model')
            ?? config('auth.providers.users.model');
    }

    /**
     * The Role model class used for plan -> role mapping.
     */
    public static function roleModel(): string
    {
        return config('devdojo.billing.settings.role_model') ?? Role::class;
    }

    /**
     * The role assigned to a user when their subscription ends.
     */
    public static function defaultRole(): string
    {
        return config('devdojo.billing.settings.default_role')
            ?? config('wave.default_user_role', 'registered');
    }

    /**
     * The active billing provider ("stripe" or "paddle").
     */
    public static function billingProvider(): string
    {
        return config('devdojo.billing.settings.billing_provider')
            ?? config('wave.billing_provider', 'stripe');
    }

    /**
     * Read a Stripe credential, falling back to the legacy wave.stripe.* keys.
     */
    public static function stripe(string $key): mixed
    {
        return config("devdojo.billing.keys.stripe.{$key}")
            ?? config("wave.stripe.{$key}");
    }

    /**
     * Read a Paddle credential, falling back to the legacy wave.paddle.* keys.
     */
    public static function paddle(string $key): mixed
    {
        return config("devdojo.billing.keys.paddle.{$key}")
            ?? config("wave.paddle.{$key}");
    }

    /**
     * Whether admins bypass feature limits.
     */
    public static function limitsAdminBypass(): bool
    {
        return config('limits.admin_bypass')
            ?? config('devdojo.billing.settings.limits.admin_bypass', true);
    }

    /**
     * The usage configuration for a given feature (model + column).
     */
    public static function limitFeature(string $feature): ?array
    {
        return config("limits.features.{$feature}")
            ?? config("devdojo.billing.settings.limits.features.{$feature}");
    }

    /**
     * Default feature limits for users without a plan.
     */
    public static function limitDefaults(): array
    {
        return config('limits.defaults')
            ?? config('devdojo.billing.settings.limits.defaults', []);
    }
}
