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

// Stage 4A: venue QR codes point here. Opens the ORYVO App (universal / app link) or falls back to the company PWA.
Route::get('/c/{slug}', [M::class, 'appLink'])->where('slug', '[a-z0-9-]+');
Route::get('/.well-known/apple-app-site-association', [M::class, 'appleAssociation']);
Route::get('/.well-known/assetlinks.json', [M::class, 'assetLinks']);
