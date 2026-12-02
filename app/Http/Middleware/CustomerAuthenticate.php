<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Customer PWA session on a tenant host (OTP login). */
class CustomerAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('customer')->check()) {
            return redirect()->guest('/logowanie');
        }
        Auth::shouldUse('customer');

        return $next($request);
    }
}
