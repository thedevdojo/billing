<?php

namespace Devdojo\Billing\Tests\Models;

use Devdojo\Billing\Traits\HasPlanFeatures;
use Devdojo\Billing\Traits\HasSubscriptions;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Minimal host User stub used to prove the billing traits work against an
 * application that provides its own User model + Spatie roles.
 */
class User extends Authenticatable
{
    use HasPlanFeatures, HasRoles, HasSubscriptions, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected $casts = [
        'trial_ends_at' => 'datetime',
    ];
}
