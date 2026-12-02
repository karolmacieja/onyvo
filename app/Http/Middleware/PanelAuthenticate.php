<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PanelAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('panel')->user();
        if (! $user) {
            return redirect()->guest('/logowanie');
        }
        if ($user->blocked_at) {
            Auth::guard('panel')->logout();

            return redirect('/logowanie')->with('error', 'Konto zostało zablokowane.');
        }
        Auth::shouldUse('panel');

        return $next($request);
    }
}
