<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** feature:vouchers.paper - hides a switched-off module on every surface (data stays untouched). */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $company = app()->bound('panelCompany') ? app('panelCompany') : (app()->bound('tenant') ? app('tenant') : null);
        if ($company && ! Features::enabled($company, $feature)) {
            if ($request->expectsJson() || $request->is('api/*') || $request->is('v1/*')) {
                return response()->json(['error' => 'feature.disabled', 'message' => 'Funkcja wyłączona w pakiecie sieci.'], 403);
            }
            abort(404);
        }

        return $next($request);
    }
}
