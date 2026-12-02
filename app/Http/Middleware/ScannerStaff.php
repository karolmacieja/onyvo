<?php

namespace App\Http\Middleware;

use App\Models\LocationStaff;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Staff signed in with a PIN on this device; idle timeout logs them out. */
class ScannerStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $device = app('scannerDevice');
        $id = $request->session()->get('scanner_staff_id');
        $last = (int) $request->session()->get('scanner_staff_seen', 0);
        $idle = (int) config('oryvo.scanner.staff_idle_minutes', 30) * 60;
        $role = $id ? LocationStaff::with('staffMember')->find($id) : null;
        if (! $role || $role->location_id !== $device->location_id || ! $role->active || time() - $last > $idle) {
            $request->session()->forget(['scanner_staff_id', 'scanner_staff_seen']);

            return redirect('/pin');
        }
        $request->session()->put('scanner_staff_seen', time());
        app()->instance('scannerStaff', $role);
        View::share('staffRole', $role);

        return $next($request);
    }
}
