@extends('layouts.panel')
@section('title', 'Integracje POS')
@section('content')
<h1>Integracje POS</h1>
<p class="muted">System działa niezależnie od oprogramowania kasowego (iD POS, POSbistro, GoPOS, Storyous, S4H…): obsługa wprowadza formę płatności w POS ręcznie, a numer rachunku w skanerze. Natywna integracja z iD POS (Etap 3) jest odłożona na późniejszy etap; poniższe połączenie to symulator POS do testów API kasowego.</p>
<div class="card"><table class="t"><thead><tr><th>Lokal</th><th>Dostawca</th><th>Status</th><th>Ostatnio OK</th></tr></thead><tbody>
@forelse ($connections as $c)<tr><td>{{ $c->location->name }}</td><td>Symulator POS</td><td>{{ $c->active ? 'aktywne' : 'wyłączone' }}</td><td>{{ $c->last_ok_at }}</td></tr>@empty<tr><td colspan="4" class="muted">Brak połączeń.</td></tr>@endforelse</tbody></table></div>
<form method="post" action="/integracje" class="card" style="max-width:640px">@csrf
    <x-field name="location_id" label="Lokal" type="select" :options="$locations->pluck('name', 'id')->all()" required />
    <x-field name="provider" label="System" type="select" :options="['mock' => 'Symulator POS (testy)']" required />
    <button class="btn">Zapisz</button>
</form>
@endsection
