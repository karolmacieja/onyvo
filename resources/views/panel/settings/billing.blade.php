@extends('layouts.panel')
@section('title', 'Abonament')
@php use App\Support\Money; @endphp
@section('content')
<h1>Abonament OVYLY</h1>
<p class="muted">Cena = opłata podstawowa (pakiet lub suma modułów) + składnik za aktywnych użytkowników (aktywność w ostatnich 30 dniach) + dodatki − rabat.</p>
<div class="grid grid-3">
    <div class="stat"><div class="label">Bieżąca opłata miesięczna (netto)</div><div class="value">{{ Money::format($quote['total']) }}</div></div>
    <div class="stat"><div class="label">Aktywni użytkownicy (30 dni)</div><div class="value">{{ $quote['active_users'] }}</div></div>
    <div class="stat"><div class="label">Wszyscy klienci programu</div><div class="value">{{ $registered }}</div></div>
</div>
<div class="card"><h3>Symulacja opłaty</h3><table class="t"><tbody>@foreach ($quote['lines'] as [$label, $amount])<tr><td>{{ $label }}</td><td class="num">{{ Money::format($amount) }}</td></tr>@endforeach<tr class="total"><td>Razem</td><td class="num">{{ Money::format($quote['total']) }}</td></tr></tbody></table></div>
<div class="card"><h3>Rozliczenia</h3><table class="t"><thead><tr><th>Okres</th><th class="num">Kwota</th><th>Status</th></tr></thead><tbody>@forelse ($periods as $p)<tr><td>{{ $p->period }}</td><td class="num">{{ Money::format((int) $p->total) }}</td><td><x-status :status="$p->status" /></td></tr>@empty<tr><td colspan="3" class="muted">Brak rozliczeń.</td></tr>@endforelse</tbody></table></div>
@endsection
