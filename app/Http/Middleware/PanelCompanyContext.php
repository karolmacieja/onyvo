<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Company context of the panel: company users always work in their own company; the SuperAdmin picks a company
 * ("wejdź do sieci") which is kept in the session.
 */
class PanelCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('panel');
        $company = $user->isSuperAdmin()
            ? Company::find($request->session()->get('panel_company_id'))
            : $user->company;
        if (! $company) {
            return redirect('/operator')->with('error', 'Wybierz sieć, aby przejść do jej panelu.');
        }
        app()->instance('panelCompany', $company);
        View::share('company', $company);

        return $next($request);
    }
}
