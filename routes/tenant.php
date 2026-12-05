<?php

use App\Http\Controllers\Tenant\TenantController as T;
use Illuminate\Support\Facades\Route;

// {slug}.{root} and custom domains: voucher shop + customer PWA of one company.

Route::get('/', [T::class, 'home']);
Route::get('/manifest.webmanifest', [T::class, 'manifest']);
Route::get('/sw.js', [T::class, 'serviceWorker']);
Route::get('/regulamin', [T::class, 'terms']);
Route::get('/lokale', [T::class, 'locations']);
Route::get('/konto', [T::class, 'account']);

Route::get('/sklep', [T::class, 'shop']);
Route::get('/sklep/wzor/{id}', [T::class, 'designPreview'])->whereNumber('id');
Route::post('/sklep/zamow', [T::class, 'order'])->middleware('throttle:public-forms');
Route::get('/sklep/zamowienie/{uuid}', [T::class, 'orderStatus']);
Route::get('/sklep/platnosc-testowa/{uuid}', [T::class, 'mockPayment']);
Route::post('/sklep/platnosc-testowa/{uuid}', [T::class, 'mockPaymentSubmit']);

Route::get('/v/{token}', [T::class, 'voucher']);
Route::get('/v/{token}/pdf', [T::class, 'voucherPdf']);
Route::get('/karta-pracownicza/{token}', [T::class, 'employeeCard']);

Route::get('/opinia/lokal/{id}', [T::class, 'reviewLocation'])->whereNumber('id');
Route::get('/opinia/{token}', [T::class, 'reviewInvitation']);
Route::get('/kontakt/{location}', [T::class, 'contactForm'])->whereNumber('location');
Route::post('/kontakt/{location}', [T::class, 'contact'])->whereNumber('location')->middleware('throttle:public-forms');

Route::get('/rezerwacje', [T::class, 'bookingForm']);
Route::post('/rezerwacje', [T::class, 'book'])->middleware('throttle:public-forms');
Route::get('/rezerwacja/{token}', [T::class, 'booking']);
Route::post('/rezerwacja/{token}/odwolaj', [T::class, 'cancelBooking']);

Route::get('/logowanie', [T::class, 'loginForm']);
Route::post('/logowanie', [T::class, 'requestCode'])->middleware('throttle:otp');
Route::post('/logowanie/kod', [T::class, 'verifyCode'])->middleware('throttle:otp-verify');
Route::post('/logowanie/od-nowa', [T::class, 'resetLogin']);

Route::middleware('customer')->group(function () {
    Route::post('/wyloguj', [T::class, 'logout']);
    Route::get('/karta', [T::class, 'card']);
    Route::get('/token', [T::class, 'token']);
    Route::get('/nagrody', [T::class, 'rewards']);
    Route::get('/nagrody/kod/{target}', [T::class, 'rewardCode']);
    Route::get('/misje', [T::class, 'missions']);
    Route::get('/konkursy', [T::class, 'contests']);
    Route::post('/konkursy/{id}/dolacz', [T::class, 'joinContest'])->whereNumber('id');
    Route::get('/vouchery', [T::class, 'myVouchers']);
    Route::post('/vouchery/przypisz', [T::class, 'claim']);
    Route::post('/vouchery/{id}/podaruj', [T::class, 'transfer'])->whereNumber('id');
    Route::get('/zgody', [T::class, 'consents']);
    Route::post('/zgody', [T::class, 'saveConsents']);
    Route::post('/opusc-program', [T::class, 'leave']);
    Route::post('/push', [T::class, 'pushSubscribe']);
    Route::get('/wallet/apple/{kind}/{token?}', [T::class, 'appleWallet'])->whereIn('kind', ['karta', 'voucher']);
    Route::get('/wallet/google/{kind}/{token?}', [T::class, 'googleWallet'])->whereIn('kind', ['karta', 'voucher']);
});
