<?php

namespace Devdojo\Billing\Tests\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stand-in for a host "feature" model (e.g. Wave\ApiKey) so the
 * HasPlanFeatures usage-counting can be exercised in isolation.
 */
class ApiKey extends Model
{
    protected $table = 'api_keys';

    protected $guarded = [];
}
