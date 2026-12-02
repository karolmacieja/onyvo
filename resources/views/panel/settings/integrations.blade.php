@extends('layouts.panel')
@section('title', 'Integracje POS')
@section('content')
<h1>Integracje POS</h1>
<p class="muted">Etapy 1–2 działają niezależnie od systemu kasowego (iD POS, POSbistro, GoPOS, Storyous, S4H…): obsługa wprowadza formę płatności ręcznie, a numer rachunku w skanerze. Etap 3: natywna integracja z modułem integracji iD POS (pobieranie rachunku, płatność voucherem, rabaty, weryfikacja kategorii <code>external_pos_category_ids</code>, flagi MPV/SPV) — wymaga umowy partnerskiej z ID.POS Polska; do tego czasu dostępny jest symulator.</p>
<div class="card"><table class="t"><thead><tr><th>Lokal</th><th>Dostawca</th><th>Status</th><th>Ostatnio OK</th></tr></thead><tbody>
@forelse ($connections as $c)<tr><td>{{ $c->location->name }}</td><td>{{ $c->provider === 'mock' ? 'Symulator POS' : 'iD POS' }}</td><td>{{ $c->active ? 'aktywne' : 'wyłączone' }}</td><td>{{ $c->last_ok_at }}</td></tr>@empty<tr><td colspan="4" class="muted">Brak połączeń.</td></tr>@endforelse</tbody></table></div>
<form method="post" action="/integracje" class="card" style="max-width:640px">@csrf
    <x-field name="location_id" label="Lokal" type="select" :options="$locations->pluck('name', 'id')->all()" required />
    <x-field name="provider" label="System" type="select" :options="['mock' => 'Symulator POS (testy)', 'idpos' => 'iD POS (Moduł Integracji)']" required />
    <x-field name="api_url" label="Adres modułu integracji" type="url" /><x-field name="api_key" label="Klucz API" />
    <button class="btn">Zapisz</button>
</form>
@endsection
