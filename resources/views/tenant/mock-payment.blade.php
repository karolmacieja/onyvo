@extends('layouts.tenant')
@section('title', 'Płatność testowa')
@section('content')
<div class="card"><h1>Bramka testowa</h1><p>Kwota: <strong>{{ \App\Support\Money::format((int) $order->amount) }}</strong></p><p class="muted">Tryb deweloperski — w produkcji płatność obsługuje bramka sieci (Przelewy24 / Stripe).</p>
<form method="post" class="row">@csrf<button class="btn accent" name="result" value="paid">Zapłać</button><button class="btn ghost" name="result" value="failed">Odrzuć</button></form></div>
@endsection
