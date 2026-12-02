@extends('layouts.panel')
@section('title', 'Rezerwacje')
@section('content')
<div class="spread"><h1>Rezerwacje — {{ $date->format('d.m.Y') }}</h1>
<form class="row"><input type="date" name="date" value="{{ $date->toDateString() }}"><button class="btn ghost">Pokaż</button></form></div>
<div class="card table-wrap"><table class="t"><thead><tr><th>Godz.</th><th>Zasób</th><th>Gość</th><th>Osoby</th><th>Kontakt</th><th>Status</th><th></th></tr></thead><tbody>
@forelse ($bookings as $b)<tr><td>{{ $b->starts_at->format('H:i') }}–{{ $b->ends_at->format('H:i') }}</td><td>{{ $b->resource->name }}</td><td>{{ $b->guest_name }}@if ($b->note)<br><small>{{ $b->note }}</small>@endif</td><td>{{ $b->party_size }}</td><td>{{ $b->guest_phone }} {{ $b->guest_email }}</td><td><x-status :status="$b->status" /></td>
<td><form method="post" action="/rezerwacje/{{ $b->id }}/status" class="row">@csrf<select name="status" onchange="this.form.submit()">@foreach (['PENDING' => 'Oczekuje', 'CONFIRMED' => 'Potwierdzona', 'COMPLETED' => 'Zrealizowana', 'NO_SHOW' => 'Nie przyszedł', 'CANCELLED' => 'Anulowana'] as $k => $l)<option value="{{ $k }}" @selected($b->status === $k)>{{ $l }}</option>@endforeach</select></form></td></tr>
@empty <tr><td colspan="7" class="muted">Brak rezerwacji.</td></tr> @endforelse</tbody></table></div>
<form method="post" action="/rezerwacje" class="card">@csrf<h3>Dodaj rezerwację</h3>
<div class="grid grid-4">
    <x-field name="resource_id" label="Zasób" type="select" :options="$resources->mapWithKeys(fn ($r) => [$r->id => $r->location->name.' — '.$r->name])->all()" required />
    <x-field name="date" label="Data" type="date" :value="$date->toDateString()" required />
    <x-field name="time" label="Godzina" placeholder="18:00" required />
    <x-field name="party_size" label="Osoby" type="number" value="2" required />
    <x-field name="name" label="Gość" required /><x-field name="phone" label="Telefon" /><x-field name="email" label="E-mail" type="email" /><x-field name="note" label="Uwagi" />
</div><button class="btn">Dodaj</button></form>
<form method="post" action="/rezerwacje/ustawienia" class="card row">@csrf
    <label class="check"><input type="hidden" name="auto_confirm" value="0"><input type="checkbox" name="auto_confirm" value="1" @checked($company->setting('bookings.auto_confirm'))> Potwierdzaj automatycznie</label>
    <label style="margin:0">Przypomnienie (h przed)</label><input type="number" name="reminder_hours" value="{{ $company->setting('bookings.reminder_hours', 24) }}" style="max-width:90px">
    <label style="margin:0">Odwołanie online do (h przed)</label><input type="number" name="cancel_hours" value="{{ $company->setting('bookings.cancel_hours', 2) }}" style="max-width:90px">
    <button class="btn small">Zapisz</button>
    <span class="muted">Gość dostaje SMS / e-mail: przyjęcie, potwierdzenie, przypomnienie i link do odwołania.</span>
</form>
@endsection
