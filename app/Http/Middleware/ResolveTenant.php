<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\Domain;
use App\Support\Hosts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant hosts: {slug}.{root} (wildcard DNS + SSL) or an ACTIVE custom domain (Domain Pointer / Cloudflare for SaaS).
 * Binds the company as `tenant` in the container.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = self::companyForHost($request->getHost());
        abort_if(! $company, 404);
        app()->instance('tenant', $company);
        URL::defaults([]);

        if (! $company->isOperational() && ! $request->is('api/*')) {
            return response()->view('tenant.suspended', ['company' => $company], 503);
        }

        return $next($request);
    }

    public static function companyForHost(string $host): ?Company
    {
        $host = strtolower($host);
        $id = Cache::remember('tenant-host:'.$host, 60, function () use ($host) {
            $label = Hosts::subdomainLabel($host);
            if ($label !== null) {
                if (in_array($label, config('oryvo.reserved_slugs'), true)) {
                    return 0;
                }

                return (int) Company::where('slug', $label)->value('id');
            }

            return (int) Domain::where('hostname', $host)->where('status', 'ACTIVE')->value('company_id');
        });

        return $id ? Company::find($id) : null;
    }
}
