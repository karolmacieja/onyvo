<?php

namespace App\Http\Middleware;

use App\Services\Scanner\DeviceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Scanner web app: the paired device token lives in a long-lived httpOnly cookie. */
class ScannerDevice
{
    public function __construct(private readonly DeviceService $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $device = $this->devices->resolveToken($request->cookie(config('ovyly.scanner.device_cookie')));
        if (! $device) {
            return redirect('/parowanie');
        }
        app()->instance('scannerDevice', $device);
        View::share('device', $device);
        View::share('company', $device->location->company);

        return $next($request);
    }
}
