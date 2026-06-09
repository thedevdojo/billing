<?php

namespace Devdojo\Billing\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Gate;

class ViewBillingSetup
{
    public function handle($request, Closure $next)
    {
        if (! app()->isLocal() && ! Gate::allows('viewBillingSetup')) {
            return redirect('billing/checkout');
        }

        if (app()->isLocal() || Gate::allows('viewBillingSetup')) {
            return $next($request);
        }

        abort(403);
    }
}
