<?php

namespace App\Http\Middleware;

use App\Services\Scanner\DeviceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Scanner / POS API: `X-Device-Token` identifies the paired device (and so the location and company). */
class ApiDevice
{
    public function __construct(private readonly DeviceService $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $device = $this->devices->resolveToken($request->header('X-Device-Token'));
        if (! $device) {
            return response()->json(['error' => 'device.unauthorized', 'message' => 'Urządzenie niesparowane lub odpięte.'], 401);
        }
        app()->instance('scannerDevice', $device);
        if (! $request->attributes->get('tenant_by_host')) {
            app()->instance('tenant', $device->location->company);
        } elseif (app('tenant')->id !== $device->company_id) {
            return response()->json(['error' => 'device.tenant_mismatch', 'message' => 'Urządzenie należy do innej sieci.'], 403);
        }

        return $next($request);
    }
}
