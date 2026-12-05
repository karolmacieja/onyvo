<?php

use App\Http\Controllers\Api\AppApiController as A;
use App\Http\Controllers\Api\AppleWalletController;
use App\Http\Controllers\Api\CustomerApiController as C;
use App\Http\Controllers\Api\PublicApiController as P;
use App\Http\Controllers\Api\ScannerApiController as S;
use Illuminate\Support\Facades\Route;

/*
 * OVYLY Core REST API v1 — api.{root}/v1/* and, same-origin for the PWA, {tenant-host}/api/v1/*.
 * Tenant context: Host (PWA), X-Tenant-ID (white-label / native apps), or the paired device (scanner, POS).
 */

Route::middleware('throttle:api')->group(function () {
    Route::get('/health', fn () => ['ok' => true, 'time' => now()->toIso8601String()]);
    Route::post('/webhooks/payments/{gateway}', [P::class, 'paymentWebhook'])->whereNumber('gateway');

    // Identity (global, works without a tenant too: shared OVYLY App).
    Route::post('/auth/otp', [P::class, 'otpRequest'])->middleware('throttle:otp');
    Route::post('/auth/verify', [P::class, 'otpVerify'])->middleware('throttle:otp-verify');
    // Apple Wallet web service (webServiceURL = {api}/v1/wallet/apple)
    Route::prefix('wallet/apple/v1')->group(function () {
        $w = AppleWalletController::class;
        Route::post('/devices/{device}/registrations/{passType}/{serial}', [$w, 'register']);
        Route::delete('/devices/{device}/registrations/{passType}/{serial}', [$w, 'unregister']);
        Route::get('/devices/{device}/registrations/{passType}', [$w, 'serials']);
        Route::get('/passes/{passType}/{serial}', [$w, 'latest']);
        Route::post('/log', [$w, 'log']);
    });

    // Stage 4A/4B native apps: discovery, deep-link profiles, push tokens.
    Route::get('/discover', [A::class, 'discover']);
    Route::get('/companies/{slug}', [A::class, 'company']);
    Route::get('/employee-cards/{token}', [A::class, 'employeeCard'])->where('token', '[A-Za-z0-9]{40}');
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [C::class, 'me']);
        Route::get('/me/wallet', [C::class, 'wallet']);
        Route::post('/me/push-tokens', [A::class, 'registerPush']);
        Route::post('/me/logout', [A::class, 'unregisterPush']);
    });

    Route::middleware('api.tenant')->group(function () {
        Route::get('/config', [P::class, 'config']);
        Route::get('/templates', [P::class, 'templates']);
        Route::get('/designs', [P::class, 'designs']);
        Route::get('/locations', [P::class, 'locations']);
        Route::post('/orders', [P::class, 'createOrder']);
        Route::get('/orders/{uuid}', [P::class, 'order']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me/card', [C::class, 'card']);
            Route::get('/me/token', [C::class, 'token']);
            Route::get('/me/rewards', [C::class, 'rewards']);
            Route::get('/me/vouchers', [C::class, 'vouchers']);
            Route::post('/me/vouchers/claim', [C::class, 'claim']);
            Route::post('/me/vouchers/{id}/transfer', [C::class, 'transfer'])->whereNumber('id');
            Route::get('/me/missions', [C::class, 'missions']);
            Route::get('/contests', [C::class, 'contests']);
            Route::post('/contests/{id}/join', [C::class, 'joinContest'])->whereNumber('id');
            Route::put('/me/consents', [C::class, 'consents']);
            Route::post('/me/memberships', [A::class, 'join']);
            Route::get('/me/history', [A::class, 'history']);
        });
    });

    // Scanner / POS
    Route::post('/scanner/pair', [S::class, 'pair'])->middleware('throttle:pairing');
    Route::middleware('api.device')->prefix('scanner')->group(function () {
        Route::post('/session', [S::class, 'session']);
        Route::post('/preview', [S::class, 'preview']);
        Route::post('/redeem', [S::class, 'redeem']);
        Route::post('/redeem-many', [S::class, 'redeemMany']);
        Route::post('/transactions/{id}/void', [S::class, 'void'])->whereNumber('id');
        Route::post('/transactions/{id}/receipt', [S::class, 'correctReceipt'])->whereNumber('id');
        Route::post('/sell', [S::class, 'sell']);
        Route::post('/paper/activate', [S::class, 'activatePaper']);
        Route::post('/loyalty/earn', [S::class, 'earn']);
        Route::post('/loyalty/reward', [S::class, 'redeemReward']);
        Route::post('/identify', [S::class, 'identify']);
        Route::post('/employee', [S::class, 'employee']);
        Route::post('/employee/apply', [S::class, 'employeeApply']);
        Route::post('/employee/check-in', [S::class, 'employeeCheckIn']);
        Route::post('/employee/benefits/{id}/void', [S::class, 'employeeVoid'])->whereNumber('id');
        Route::get('/shift', [S::class, 'shiftSummary']);
        Route::get('/pos/bills/{number}', [S::class, 'posBill']);
        Route::post('/pos/bills/{number}/voucher', [S::class, 'posApplyVoucher']);
    });
});
