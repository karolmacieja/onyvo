@extends('layouts.scanner')
@section('title', 'Nagroda')
@section('content')
<h1>Odbiór nagrody</h1>
<p class="muted">Kod dynamiczny jest jednorazowy i ważny 60 sekund (ochrona przed zrzutami ekranu).</p>
<form method="post" action="/lojalnosc/nagroda" class="card">@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <button class="btn big block accent">Wydaj nagrodę</button>
</form>
@endsection
