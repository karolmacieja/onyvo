<?php

use App\Exceptions\DomainException;
use App\Http\Middleware;
use App\Support\Hosts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware as MiddlewareConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        using: function () {
            // Host-based routing (see docs/architecture.md). Domain groups are registered before the
            // catch-all tenant group, so platform hosts always win.
            $root = config('oryvo.root_domain');

            Route::middleware('api')->domain('api.'.$root)->prefix('v1')->group(base_path('routes/api.php'));
            Route::middleware('web')->domain('panel.'.$root)->group(base_path('routes/panel.php'));
            Route::middleware('web')->domain('skaner.'.$root)->group(base_path('routes/scanner.php'));
            Route::middleware('web')->domain('www.'.$root)->get('/{any?}', fn () => redirect()->away(Hosts::url($root)))->where('any', '.*');
            Route::middleware('web')->domain($root)->group(base_path('routes/marketing.php'));

            // Tenant hosts: {slug}.{root} and connected custom domains. Same-origin API for the PWA under /api/v1.
            Route::middleware(['api', 'tenant'])->prefix('api/v1')->name('tenant-api.')->group(base_path('routes/api.php'));
            Route::middleware(['web', 'tenant'])->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (MiddlewareConfig $middleware): void {
        $middleware->alias([
            'tenant' => Middleware\ResolveTenant::class,
            'panel.auth' => Middleware\PanelAuthenticate::class,
            'panel.company' => Middleware\PanelCompanyContext::class,
            'panel.role' => Middleware\PanelRole::class,
            'feature' => Middleware\RequireFeature::class,
            'scanner.device' => Middleware\ScannerDevice::class,
            'scanner.staff' => Middleware\ScannerStaff::class,
            'api.tenant' => Middleware\ApiTenant::class,
            'api.device' => Middleware\ApiDevice::class,
            'customer' => Middleware\CustomerAuthenticate::class,
        ]);
        $middleware->web(append: [Middleware\SecurityHeaders::class]);
        $middleware->validateCsrfTokens(except: ['v1/webhooks/*', 'api/v1/*']);
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn () => '/logowanie');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('v1/*') || $request->expectsJson(),
        );
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || $request->is('v1/*') || $request->expectsJson()) {
                return response()->json(['error' => $e->key, 'message' => $e->getMessage()], $e->status);
            }

            return back()->withInput($request->except(['pin', 'manager_pin', 'password', 'code']))
                ->with('error', $e->getMessage())->with('error_key', $e->key);
        });
    })->create();
