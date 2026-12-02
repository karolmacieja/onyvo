<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** panel.role:SUPERADMIN | panel.role:admin (OWNER, ADMIN, SUPERADMIN) | panel.role:any */
class PanelRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user('panel');
        $ok = match ($role) {
            'SUPERADMIN' => $user->isSuperAdmin(),
            'admin' => $user->isSuperAdmin() || $user->isCompanyAdmin(),
            default => true,
        };
        abort_unless($ok, 403, 'Brak uprawnień do tej sekcji.');

        return $next($request);
    }
}
