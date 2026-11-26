# DevDojo Billing

Drop-in **subscriptions, plans, and checkout** for Laravel — backed by **Stripe** or
**Paddle**. Ships models, a branded checkout experience, a visual setup page, a Filament
admin resource, plan‑based feature limits, blade directives, middleware, and webhook
handling.

`devdojo/billing` is one of the feature packages bundled by
[`devdojo/foundation`](https://github.com/thedevdojo/foundation), but it works perfectly
well **standalone** in any Laravel app.

---

## Table of contents

- [Requirements](#requirements)
- [How it works](#how-it-works)
- [Installation](#installation)
- [Configuration](#configuration)
- [Wiring your User model](#wiring-your-user-model)
- [Plans & roles](#plans--roles)
- [The checkout experience](#the-checkout-experience)
- [The setup page](#the-setup-page)
- [Checking subscription status](#checking-subscription-status)
- [Blade directives](#blade-directives)
- [Protecting routes](#protecting-routes)
- [Plan-based feature limits](#plan-based-feature-limits)
- [Webhooks](#webhooks)
- [Filament admin](#filament-admin)
- [The Subscription & Plan models](#the-subscription--plan-models)
- [The scheduled command](#the-scheduled-command)
- [Customizing views & assets](#customizing-views--assets)
- [Using with DevDojo Foundation](#using-with-devdojo-foundation)
- [Configuration reference](#configuration-reference)
- [FAQ / troubleshooting](#faq--troubleshooting)

---

## Requirements

| Requirement | Notes |
| --- | --- |
| PHP `^8.2` | |
| Laravel `^10 / ^11 / ^12` | |
| `spatie/laravel-permission` `^6` | Plans map to roles; your `User` must use `HasRoles`. |
| `livewire/livewire` `^3` + `livewire/volt` | Powers the checkout & setup components. |
| `laravel/folio` `^1` | Powers the `/billing/*` pages. |
| `devdojo/config-writer` | Persists changes made on the setup page. |
| `stripe/stripe-php` `^16 / ^17` | Stripe API client. |
| `filament/filament` `^4` *(optional)* | Only needed for the bundled Plan admin resource. |

The checkout/update views also use a couple of Filament Blade components (modals). If you
intend to render the bundled checkout UI, install Filament; otherwise you can build your
own UI on top of the models and traits.

---

## How it works

The package owns the **billing domain** and leans on your application for the **User** and
**roles**:

```
┌──────────────────────────────────────────────────────────────┐
│ devdojo/billing                                              │
│                                                              │
│  Plan ──belongsTo──▶ Role (Spatie, provided by your app)     │
│   │                                                          │
│   └─hasMany─▶ Subscription ──belongsTo──▶ User (your app)    │
│                                                              │
│  Traits added to your User:                                  │
│   • HasSubscriptions   (subscriber(), plan(), invoices()…)   │
│   • HasPlanFeatures    (canUseFeature(), featureLimit()…)    │
│                                                              │
│  Providers: Stripe + Paddle  •  Webhooks  •  /billing/* UI   │
│  •  Filament PlanResource  •  Blade directives  •  Command   │
└──────────────────────────────────────────────────────────────┘
```

- A **Plan** has pricing IDs (Stripe price / Paddle price), prices, a currency, feature
  limits, and an associated **role**.
- When a user checks out, a **Subscription** is created and the user is granted the plan's
  role. When the subscription is cancelled, the user is returned to the default role.
- Your `User` model gains subscription helpers and feature-limit helpers via two traits.

---

## Installation

```bash
composer require devdojo/billing
```

Publish the migrations and config, then migrate:

```bash
php artisan vendor:publish --tag=billing:migrations
php artisan vendor:publish --tag=billing:config
php artisan migrate
```

> Migrations are **publish-only** (not auto-loaded) so the `plans` and `subscriptions`
> tables live in your app's `database/migrations` and are yours to edit.

Add your credentials to `.env`:

```env
BILLING_PROVIDER=stripe          # stripe | paddle

# Stripe
STRIPE_PUBLISHABLE_KEY=pk_test_...
STRIPE_SECRET_KEY=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...

# Paddle (only if BILLING_PROVIDER=paddle)
PADDLE_VENDOR_ID=
PADDLE_API_KEY=
PADDLE_ENV=sandbox               # sandbox | production
PADDLE_PUBLIC_KEY=               # client-side token
PADDLE_WEBHOOK_SECRET=
```

Finally, [wire your User model](#wiring-your-user-model) and (optionally)
[register the Filament admin](#filament-admin).

---

## Configuration

Publishing `billing:config` writes four files under `config/devdojo/billing/`:

| File | Holds | Config key |
| --- | --- | --- |
| `keys.php` | Stripe & Paddle credentials | `devdojo.billing.keys` |
| `settings.php` | Provider, host models, default role, portal return route, limit defaults | `devdojo.billing.settings` |
| `style.php` | Accent color + logo height for the checkout/setup UI | `devdojo.billing.style` |
| `language.php` | Editable copy for the checkout page | `devdojo.billing.language` |

All configuration is read through `Devdojo\Billing\Support\Config`, which prefers the
`devdojo.billing.*` keys and falls back to the legacy `wave.*` keys — so the package is a
drop-in replacement in existing Wave apps.

See the full [configuration reference](#configuration-reference) below.

---

## Wiring your User model

Add the two traits to your `User` model. It must also use Spatie's `HasRoles`.

```php
use Devdojo\Billing\Traits\HasSubscriptions;
use Devdojo\Billing\Traits\HasPlanFeatures;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles, HasSubscriptions, HasPlanFeatures;
}
```

If your `User` class isn't discoverable from `config('auth.providers.users.model')`, set it
explicitly:

```env
BILLING_USER_MODEL="App\\Models\\User"
BILLING_DEFAULT_ROLE=registered
```

---

## Plans & roles

Each plan is tied to a **role**. Create your roles (Spatie) and a default role, then create
plans that point at them.

```php
use Spatie\Permission\Models\Role;
use Devdojo\Billing\Models\Plan;

Role::firstOrCreate(['name' => 'registered', 'guard_name' => 'web']); // default role
$pro = Role::firstOrCreate(['name' => 'pro', 'guard_name' => 'web']);

Plan::create([
    'name' => 'Pro',
    'description' => 'Everything you need to scale.',
    'features' => ['Unlimited projects', 'Priority support'],
    'monthly_price' => '19',
    'yearly_price' => '190',
    'monthly_price_id' => 'price_123',   // Stripe price ID or Paddle price ID
    'yearly_price_id' => 'price_456',
    'currency' => '$',
    'active' => true,
    'role_id' => $pro->id,
    'limits' => ['projects' => 25, 'api_keys' => 10],
]);
```

When a user subscribes to this plan they are granted the `pro` role
(`syncRoles([])` + `assignRole('pro')`). When the subscription ends they are returned to
`config('devdojo.billing.settings.default_role')` (default `registered`).

---

## The checkout experience

The package registers a cohesive `/billing/*` area (Laravel Folio pages):

| URL | What |
| --- | --- |
| `/billing` | Redirects to `/billing/checkout`. Named route: `billing`. |
| `/billing/checkout` | Branded checkout — your logo, all active plans, a monthly/yearly toggle, and subscribe buttons. |
| `/billing/invoices` | The signed-in user's invoices. |
| `/billing/setup` | Gated visual configuration screen (see below). |

The checkout page embeds the `billing.checkout` Livewire component. You can drop that same
component into any of your own pages:

```blade
{{-- Show the plan picker to non-subscribers --}}
@notsubscriber
    <livewire:billing.checkout />
@endnotsubscriber

{{-- Show "manage subscription" to subscribers --}}
@subscriber
    <livewire:billing.update />
@endsubscriber
```

### What happens on checkout

- **Stripe** — clicking *Subscribe* creates a Stripe Checkout Session (with the plan,
  cycle, and user in the metadata) and redirects to Stripe. On success Stripe sends a
  `checkout.session.completed` webhook which creates the `Subscription` and assigns the
  plan's role. The user is returned to `/subscription/welcome` (success) or
  `/settings/subscription` (cancel) — provide those pages in your app.
- **Paddle** — clicking *Subscribe* opens the Paddle.js overlay. On
  `checkout.completed` the component verifies the transaction, creates the `Subscription`,
  assigns the role, and resolves the Paddle subscription id.

---

## The setup page

Visit **`/billing/setup`** for an auth-style visual configuration screen with three tabs:

- **Appearance** — accent color and logo height.
- **Language** — the checkout heading, description, sidebar copy, and an optional banner.
- **Payment Keys** — choose the provider and enter your Stripe / Paddle credentials.

Changes are written straight to `config/devdojo/billing/*.php` via `devdojo/config-writer`
and take effect on the next request.

The page is protected by the `view-billing-setup` middleware: it is visible **in your local
environment**, or to any user passing the `viewBillingSetup` Gate:

```php
// app/Providers/AppServiceProvider.php
Gate::define('viewBillingSetup', fn ($user) => $user->isAdmin());
```

---

## Checking subscription status

The `HasSubscriptions` trait adds these methods to your `User`:

```php
$user->subscriber();                 // bool — has an active subscription? (cached 5 min)
$user->subscribedToPlan('Pro');      // bool — active sub to a plan by name? (cached)
$user->onTrial();                    // bool — on trial and not yet subscribed?
$user->plan();                       // Plan|null — the current plan (null when not subscribed)
$user->planInterval();               // 'Monthly' | 'Yearly' | 'Lifetime' — null when not subscribed
$user->latestSubscription();         // Subscription|null — most recent active
$user->subscription;                 // HasOne — active subscription relation
$user->subscriptions;                // HasMany — all of the user's subscriptions
$user->switchPlans($plan);           // sync roles to a new plan's role
$user->invoices();                   // array — invoices from Stripe/Paddle ([] when there are none)
$user->clearUserCache();             // bust the subscriber/role caches
```

> Subscriber checks are cached for 5 minutes. Call `$user->clearUserCache()` after you
> change a user's subscription outside the normal flow.

---

## Blade directives

```blade
@subscriber            ...  @endsubscriber          {{-- has an active subscription --}}
@notsubscriber         ...  @endnotsubscriber        {{-- has no active subscription --}}
@subscribed('Pro')     ...  @endsubscribed           {{-- subscribed to a specific plan --}}

@canUseFeature('projects')      ... @endcanUseFeature       {{-- under the plan limit --}}
@featureNearLimit('projects')   ... @endfeatureNearLimit    {{-- ≥ 80% of the limit --}}
@featureLimitReached('projects')... @endfeatureLimitReached {{-- at/over the limit --}}
```

---

## Protecting routes

Use the `subscribed` middleware to require an active subscription (admins pass through):

```php
Route::middleware(['auth', 'subscribed'])->group(function () {
    Route::get('/app', AppController::class);
});
```

Non-subscribers are redirected to the `billing` route (`/billing/checkout`).

---

## Plan-based feature limits

Define numeric limits per plan in the `limits` JSON column:

```php
'limits' => [
    'projects' => 25,   // allow 25
    'api_keys' => 0,    // disabled
    'seats'    => -1,   // explicitly unlimited
],
```

| Value | Meaning |
| --- | --- |
| positive int | the limit |
| `0` | feature disabled |
| `-1` | explicitly unlimited |
| key absent / `null` | unlimited |

Tell the package how to **count usage** for each feature in `config/limits.php`:

```php
// config/limits.php
return [
    'admin_bypass' => true,   // admins ignore all limits
    'defaults' => [           // limits for users without a plan
        'projects' => 1,
    ],
    'features' => [
        'projects' => ['model' => \App\Models\Project::class, 'column' => 'user_id'],
        'api_keys' => ['model' => \App\Models\ApiKey::class, 'column' => 'user_id'],
    ],
];
```

Then use the `HasPlanFeatures` helpers:

```php
$user->featureLimit('projects');        // 25 | 0 | null (unlimited)
$user->featureUsage('projects');        // current count
$user->canUseFeature('projects');       // bool — room for 1 more?
$user->canUseFeature('projects', 5);    // bool — room for 5 more?
$user->featureRemaining('projects');    // int | null
$user->featureLimitReached('projects'); // bool
$user->featureUsagePercent('projects'); // 0–100 | null
$user->featureNearLimit('projects');    // ≥ 80% by default
$user->allFeatureLimits();              // array of the plan's limits
```

Guard an action:

```php
abort_unless($user->canUseFeature('projects'), 403, 'Upgrade to create more projects.');
```

---

## Webhooks

The package exposes two webhook endpoints (paths are stable so they're safe to register in
your provider dashboards):

| Provider | Endpoint | Events handled |
| --- | --- | --- |
| Stripe | `POST /webhook/stripe` | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `customer.subscription.updated`, `customer.subscription.deleted` |
| Paddle | `POST /webhook/paddle` | `subscription.canceled` |

**Stripe** verifies the signature with `STRIPE_WEBHOOK_SECRET`. Locally:

```bash
stripe listen --forward-to localhost:8000/webhook/stripe
# put the printed whsec_... into STRIPE_WEBHOOK_SECRET
```

**Paddle** verifies the `Paddle-Signature` header (`PADDLE_WEBHOOK_SECRET`) via the
`paddle-webhook-signature` middleware.

The Stripe customer portal is available at `GET /stripe/portal` (named `stripe.portal`); it
returns the user to `config('devdojo.billing.settings.portal_return_route')`
(default `settings.subscription`).

---

## Filament admin

If you use Filament, register the plugin in your panel to get a **Plans** resource at
`/admin/plans`:

```php
use Devdojo\Billing\Filament\BillingPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(BillingPlugin::make());
}
```

The resource manages plan details, pricing IDs, status/sort order, feature limits, and the
associated role. Filament is an optional dependency — the package works without it.

---

## The Subscription & Plan models

```php
use Devdojo\Billing\Models\Plan;
use Devdojo\Billing\Models\Subscription;
```

**Plan**

```php
Plan::getActivePlans();        // active plans, ordered, with roles (cached 30 min)
Plan::getByName('Pro');        // a plan by name (cached)
Plan::clearCache();            // bust the plan caches
$plan->role;                   // the associated Spatie Role
$plan->subscriptions;          // subscriptions on this plan
$plan->getLimit('projects');   // int | null
$plan->hasLimit('projects');   // bool
```

**Subscription**

```php
$subscription->user;     // the billable user
$subscription->plan;     // the plan
$subscription->cancel(); // mark cancelled + reset the user to the default role
```

Subscriptions are polymorphic (`billable_*`) and store vendor identifiers
(`vendor_slug`, `vendor_customer_id`, `vendor_subscription_id`, …), the `cycle`
(`month`/`year`/`onetime`), `status`, and trial/end dates.

---

## The scheduled command

`subscriptions:cancel-expired` cancels active subscriptions whose `ends_at` has passed:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('subscriptions:cancel-expired')->hourly();
```

---

## Customizing views & assets

Publish the bundled checkout/update components and reusable elements to override them:

```bash
php artisan vendor:publish --tag=billing:components   # → resources/views/components/billing/elements
php artisan vendor:publish --tag=billing:assets       # → public/billing
```

The package's views live under the `billing::` namespace
(e.g. `billing::livewire.billing.checkout`). The `x-billing.button` and
`x-billing.billing_cycle_toggle` Blade components are registered automatically.

---

## Using with DevDojo Foundation

When the [`devdojo/foundation`](https://github.com/thedevdojo/foundation) metapackage is
installed, billing **self-gates** on its feature flag:

```php
// config/foundation.php
'features' => [
    'billing' => true,   // flip to false (or toggle at /foundation/setup) to disable
],
```

When billing is disabled its routes, checkout UI, Livewire components, blade directives, and
Filament resource are not registered — but its **migrations and the `users` morph alias stay
active**, so toggling it off and back on is instant and lossless.

Standalone (no Foundation present), the flag is absent and billing defaults to **on**.

---

## Configuration reference

### `config/devdojo/billing/settings.php`

```php
return [
    'billing_provider'    => env('BILLING_PROVIDER', 'stripe'), // stripe | paddle
    'user_model'          => env('BILLING_USER_MODEL'),         // null → auth.providers.users.model
    'role_model'          => \Spatie\Permission\Models\Role::class,
    'default_role'        => env('BILLING_DEFAULT_ROLE', 'registered'),
    'portal_return_route' => 'settings.subscription',
    'highlight_plan'      => env('BILLING_HIGHLIGHT_PLAN'),         // plan name the checkout rings "Most popular"; null → middle tier
    'limits' => [
        'admin_bypass' => true,
        'defaults'     => [],
        'features'     => [],
    ],
];
```

### `config/devdojo/billing/keys.php`

```php
return [
    'stripe' => [
        'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),
        'secret_key'      => env('STRIPE_SECRET_KEY'),
        'webhook_secret'  => env('STRIPE_WEBHOOK_SECRET'),
    ],
    'paddle' => [
        'vendor_id'      => env('PADDLE_VENDOR_ID'),
        'api_key'        => env('PADDLE_API_KEY'),
        'env'            => env('PADDLE_ENV'),
        'public_key'     => env('PADDLE_PUBLIC_KEY'),
        'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),
    ],
];
```

### `config/devdojo/billing/style.php`

```php
return [
    'color'       => 'blue', // black|white|red|green|blue|yellow|orange|pink|purple
    'logo_height' => '36',
];
```

### `config/devdojo/billing/language.php`

```php
return [
    'subscriptions' => [
        'header'              => 'Subscribe to a Plan Below',
        'description'         => 'Select a plan below.',
        'sidebar_description' => 'Welcome to the checkout page for your SaaS product.',
        'notification'        => '',
    ],
];
```

### Publish tags

| Tag | Publishes to |
| --- | --- |
| `billing:config` | `config/devdojo/billing/*` |
| `billing:migrations` | `database/migrations` |
| `billing:assets` | `public/billing` |
| `billing:components` | `resources/views/components/billing/elements` |

---

## FAQ / troubleshooting

**Admin users get a 403 / lose access after extracting billing.**
Plans store the user's role via Spatie's morph alias. The package registers only the
`users` morph alias (matching Spatie role pivots) and leaves it on even when billing is
toggled off. Make sure your `User` uses `HasRoles` and that roles were seeded under the
`web` guard.

**`route('settings.subscription')` not found from the Stripe portal.**
The portal return URL is configurable — set
`config('devdojo.billing.settings.portal_return_route')` to a route your app defines.

**The checkout view errors about a Filament component.**
The bundled checkout/update views use Filament modal components. Install
`filament/filament`, or render your own UI on top of the models/traits.

**Where do `plans` / `subscriptions` tables come from?**
They are publish-only migrations — run
`php artisan vendor:publish --tag=billing:migrations && php artisan migrate`.

---

## License

MIT © [DevDojo](https://devdojo.com)
