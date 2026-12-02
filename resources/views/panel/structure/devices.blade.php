@extends('layouts.panel')
@section('title', 'Urządzenia')
@section('content')
<h1>Urządzenia (skaner kelnerski)</h1>
@if ($pairing)
<div class="card" style="border:2px solid var(--mint)">
    <h3>Sparuj urządzenie z lokalem {{ $pairing['location'] }}</h3>
    <div class="row" style="align-items:flex-start">
        <div style="width:180px">{!! $pairing['qr'] !!}</div>
        <div><p>Zeskanuj kod na tablecie / telefonie albo otwórz <strong>{{ \App\Support\Hosts::scanner() }}/parowanie</strong> i wpisz kod:</p>
        <div class="amount-big mono">{{ $pairing['code'] }}</div><p class="muted">Kod jednorazowy, ważny do {{ $pairing['expires'] }}.</p></div>
    </div>
</div>
@endif
<form method="post" action="/urzadzenia" class="card row">@csrf
    <select name="location_id" style="max-width:220px">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
    <input name="name" placeholder="Nazwa, np. Tablet bar" required style="max-width:220px"><button class="btn">Utwórz kod parowania</button>
</form>
<div class="card table-wrap"><table class="t"><thead><tr><th>Urządzenie</th><th>Lokal</th><th>Sparowano</th><th>Ostatnio aktywne</th><th>Status</th><th></th></tr></thead><tbody>
@forelse ($devices as $d)<tr><td>{{ $d->name }}<br><small class="muted">{{ \Illuminate\Support\Str::limit($d->user_agent, 60) }}</small></td><td>{{ $d->location->name }}</td><td>{{ $d->paired_at?->format('d.m.Y H:i') ?? 'oczekuje' }}</td><td>{{ $d->last_seen_at?->diffForHumans() }}</td>
<td>@if ($d->revoked_at)<span class="badge danger">odpięte</span>@elseif ($d->paired_at)<span class="badge ok">aktywne</span>@else<span class="badge warn">parowanie</span>@endif</td>
<td>@unless ($d->revoked_at)<form method="post" action="/urzadzenia/{{ $d->id }}/odepnij" onsubmit="return confirm('Odpiąć urządzenie? Dostęp zostanie unieważniony natychmiast.')">@csrf<button class="btn small danger">Odepnij</button></form>@endunless</td></tr>
@empty <tr><td colspan="6" class="muted">Brak urządzeń.</td></tr> @endforelse</tbody></table></div>
@endsection
