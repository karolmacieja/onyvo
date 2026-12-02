<?php

use App\Http\Controllers\Marketing\MarketingController as M;
use Illuminate\Support\Facades\Route;

// {root}: B2B offer page for restaurant / service networks.
Route::get('/', [M::class, 'home']);
Route::get('/cennik', [M::class, 'pricing']);
Route::get('/demo', [M::class, 'demoForm']);
Route::post('/demo', [M::class, 'demo'])->middleware('throttle:public-forms');
Route::get('/polityka-prywatnosci', [M::class, 'privacy']);
Route::get('/regulamin', [M::class, 'terms']);
