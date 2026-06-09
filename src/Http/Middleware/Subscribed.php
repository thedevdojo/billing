<?php

namespace Devdojo\Billing\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Subscribed
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();

        if (Auth::check() && ($user->subscriber() || (method_exists($user, 'isAdmin') && $user->isAdmin()))) {
            return $next($request);
        }

        return redirect()->route('billing');
    }
}
