<?php

use App\Http\Controllers\Scanner\ScannerController as S;
use Illuminate\Support\Facades\Route;

// skaner.{root}: waiter web app (PWA, full screen on a tablet / phone).

Route::get('/manifest.webmanifest', fn () => response()->json([
    'name' => 'OVYLY Skaner', 'short_name' => 'Skaner', 'start_url' => '/', 'display' => 'standalone',
    'background_color' => '#14232B', 'theme_color' => '#14232B',
    'icons' => [['src' => '/icons/ovyly-192.png', 'sizes' => '192x192', 'type' => 'image/png'], ['src' => '/icons/ovyly-512.png', 'sizes' => '512x512', 'type' => 'image/png']],
])->header('Content-Type', 'application/manifest+json'));
Route::get('/parowanie', [S::class, 'pairForm']);
Route::post('/parowanie', [S::class, 'pair'])->middleware('throttle:pairing');

Route::middleware('scanner.device')->group(function () {
    Route::get('/pin', [S::class, 'pinForm']);
    Route::post('/pin', [S::class, 'pin']);
    Route::post('/wyloguj', [S::class, 'logout']);

    Route::middleware('scanner.staff')->group(function () {
        Route::get('/', [S::class, 'home']);
        Route::get('/skanuj', [S::class, 'scan']);
        Route::post('/podglad', [S::class, 'preview']);
        Route::post('/realizuj', [S::class, 'redeem']);
        Route::get('/rachunek', [S::class, 'bill']);
        Route::post('/rachunek/dodaj', [S::class, 'billAdd']);
        Route::post('/rachunek/usun', [S::class, 'billRemove']);
        Route::post('/rachunek/wyczysc', [S::class, 'billClear']);
        Route::post('/rachunek/realizuj', [S::class, 'billRedeem']);
        Route::get('/potwierdzenie/{id}', [S::class, 'confirmation'])->whereNumber('id');
        Route::get('/potwierdzenie/{id}/pdf', [S::class, 'confirmationPdf'])->whereNumber('id');
        Route::post('/storno/{id}', [S::class, 'void'])->whereNumber('id');
        Route::post('/korekta/{id}', [S::class, 'correctReceipt'])->whereNumber('id');
        Route::get('/sprzedaz', [S::class, 'sellForm']);
        Route::post('/sprzedaz', [S::class, 'sell']);
        Route::get('/sprzedaz/{id}', [S::class, 'sold'])->whereNumber('id');
        Route::post('/vouchery/{id}/wyslij-ponownie', [S::class, 'resend'])->whereNumber('id');
        Route::get('/blankiet', [S::class, 'paperForm']);
        Route::post('/blankiet', [S::class, 'activatePaper']);
        Route::get('/promo', [S::class, 'promoForm']);
        Route::post('/promo', [S::class, 'issuePromo']);
        Route::get('/migracja', [S::class, 'migrateForm']);
        Route::post('/migracja', [S::class, 'migrate']);
        Route::post('/lojalnosc/nalicz', [S::class, 'earn']);
        Route::post('/lojalnosc/nagroda', [S::class, 'redeemReward']);
        Route::get('/lojalnosc/potwierdzenie/{id}', [S::class, 'loyaltyConfirmation'])->whereNumber('id');
        Route::post('/lojalnosc/storno/{id}', [S::class, 'voidLoyalty'])->whereNumber('id');
        Route::get('/pracownik', [S::class, 'employee']);
        Route::post('/pracownik/obecnosc', [S::class, 'employeeCheckIn']);
        Route::post('/pracownik/nalicz', [S::class, 'employeeApply']);
        Route::get('/pracownik/potwierdzenie/{id}', [S::class, 'employeeConfirmation'])->whereNumber('id');
        Route::post('/pracownik/storno/{id}', [S::class, 'employeeVoid'])->whereNumber('id');
        Route::get('/historia', [S::class, 'history']);
        Route::get('/zmiana', [S::class, 'shift']);
        Route::post('/zmiana/zamknij', [S::class, 'closeShift']);
    });
});
