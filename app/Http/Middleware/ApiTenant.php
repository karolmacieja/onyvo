<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API tenant context: already resolved by Host (PWA), or `X-Tenant-ID` (white-label apps, native apps). */
class ApiTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->get('tenant_by_host')) {
            $id = $request->header('X-Tenant-ID');
            $company = $id ? Company::where('uuid', $id)->orWhere('slug', $id)->first() : null;
            if (! $company) {
                return response()->json(['error' => 'tenant.missing', 'message' => 'Brak lub nieznany nagłówek X-Tenant-ID.'], 400);
            }
            app()->instance('tenant', $company);
        }
        if (! app('tenant')->isOperational()) {
            return response()->json(['error' => 'tenant.suspended', 'message' => 'Sieć jest nieaktywna.'], 503);
        }

        return $next($request);
    }
}
