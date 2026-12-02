@extends('layouts.tenant')
@section('title', 'Płatność testowa')
@section('content')
<div class="card center-card"><div class="big-ico"><x-icon name="credit-card" size="30" /></div><h1>Bramka testowa</h1><p>Kwota: <strong>{{ \App\Support\Money::format((int) $order->amount) }}</strong></p><p class="muted">Tryb deweloperski — w produkcji płatność obsługuje bramka sieci (Przelewy24 / Stripe).</p>
<form method="post" class="row" style="justify-content:center">@csrf<button class="btn accent" name="result" value="paid">Zapłać</button><button class="btn ghost" name="result" value="failed">Odrzuć</button></form></div>
@endsection
