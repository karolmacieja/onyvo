@extends('layouts.panel')
@section('title', 'Zasady programu')
@section('content')
<h1>Zasady programu lojalnościowego</h1>
<form method="post" action="/lojalnosc" class="card" style="max-width:640px">@csrf
    <x-field name="program_name" label="Nazwa programu" :value="$rules['program_name'] ?? ''" placeholder="np. Klub Bistro" />
    <x-field name="mode" label="Mechanika" type="select" :options="['POINTS' => 'Punkty', 'STAMPS' => 'Pieczątki', 'BOTH' => 'Punkty i pieczątki']" :value="$rules['mode']" required />
    <x-field name="points_per_pln" label="Punkty za każdy wydany 1 zł" type="number" :value="$rules['points_per_pln']" required />
    <x-field name="stamp_threshold" label="1 pieczątka za każde … zł (0 = jedna pieczątka za wizytę)" :value="\App\Support\Money::decimal((int) ($rules['stamp_threshold'] ?? 0))" required />
    <x-field name="stamps_card_size" label="Pieczątek na karcie" type="number" :value="$rules['stamps_card_size'] ?? 10" required />
    <x-field name="welcome_points" label="Punkty powitalne" type="number" :value="$rules['welcome_points']" required />
    <button class="btn">Zapisz</button>
</form>
<p class="muted">Nagrody: <a href="/zasoby/nagrody">katalog nagród</a> (z wyborem lokali). Kody QR: stała karta klienta do nabijania punktów, dynamiczny token 60 s do wydawania nagród.</p>
@endsection
