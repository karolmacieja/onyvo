@extends('layouts.panel')
@section('title', 'Clearing')
@php use App\Support\Money; @endphp
@section('content')
<div class="spread"><h1>Dwupoziomowy clearing — {{ $month }}</h1>
<form class="row" method="get"><input type="month" name="month" value="{{ $month }}"><button class="btn ghost">Pokaż</button></form></div>
<div class="card">
    <div class="spread"><h3>Poziom 1 — clearing spółkowy (kompensata netto między NIP-ami)</h3>
    @if ($notes->isEmpty() && count($entities['net']))
        <form method="post" action="/clearing/noty">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="btn accent">Wystaw noty obciążeniowe</button></form>
    @endif</div>
    <table class="t"><thead><tr><th>Płaci (wystawca bonów)</th><th>Otrzymuje (realizujący)</th><th class="num">Kwota netto</th></tr></thead><tbody>
    @forelse ($entities['net'] as $n)<tr><td>{{ $n['payer'] }} ({{ $n['payer_nip'] }})</td><td>{{ $n['payee'] }} ({{ $n['payee_nip'] }})</td><td class="num">{{ Money::format($n['amount']) }}</td></tr>
    @empty <tr><td colspan="3" class="muted">Brak rozliczeń między spółkami w tym miesiącu.</td></tr> @endforelse</tbody></table>
    @if ($notes->isNotEmpty())<p>Wystawione noty: @foreach ($notes as $d)<a href="/dokumenty/{{ $d->id }}/pdf" target="_blank">{{ $d->number }}</a> @endforeach</p>@endif
</div>
<div class="card table-wrap"><h3>Poziom 2 — clearing lokalowy (zarządczy: P&L, food cost)</h3>
<table class="t"><thead><tr><th>Sprzedał</th><th>Zrealizował</th><th class="num">Realizacje</th><th class="num">Wartość</th><th class="num">LEGACY</th><th class="num">PROMO</th></tr></thead><tbody>
@forelse ($locations as $r)<tr><td>{{ $r['issuer'] }}</td><td>{{ $r['redeemer'] }}</td><td class="num">{{ $r['redemptions'] }}</td><td class="num">{{ Money::format($r['value']) }}</td><td class="num">{{ Money::format($r['legacy_value']) }}</td><td class="num">{{ Money::format($r['promo_value']) }}</td></tr>
@empty <tr><td colspan="6" class="muted">Brak realizacji.</td></tr> @endforelse</tbody></table>
<p class="muted">Pełne raporty z eksportem PDF/XLSX/CSV: <a href="/raporty/clearing-entities">clearing spółkowy</a>, <a href="/raporty/clearing-locations">clearing lokalowy</a>.</p>
</div>
@endsection
