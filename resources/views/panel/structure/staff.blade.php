@extends('layouts.panel')
@section('title', 'Personel')
@section('content')
<h1>Personel i PIN-y</h1>
<p class="muted">Kelnerzy logują się w skanerze krótkim PIN-em (4 lub 6 cyfr). PIN jest unikalny tylko w obrębie lokalu — ten sam PIN może istnieć w innym lokalu. Jedna osoba może pracować w wielu lokalach z różnymi rolami (WAITER / MANAGER).</p>
<div class="card table-wrap"><table class="t"><thead><tr><th>Pracownik</th><th>Lokale i role</th><th>Nadaj / zmień PIN</th><th></th></tr></thead><tbody>
@forelse ($staff as $s)
<tr><td>{{ $s->name }} @unless ($s->active)<span class="badge danger">zablokowany</span>@endunless<br><small>{{ $s->email }} {{ $s->phone }}</small></td>
<td>@foreach ($s->locations as $l)<div class="row"><span>{{ $l->name }}: <strong>{{ $l->pivot->role === 'MANAGER' ? 'Manager' : 'Kelner' }}</strong> @unless ($l->pivot->active)<span class="badge danger">wył.</span>@endunless</span>
<form method="post" action="/personel/przypisanie/{{ $l->pivot->id }}">@csrf<button class="btn small ghost">{{ $l->pivot->active ? 'Zablokuj' : 'Odblokuj' }}</button></form></div>@endforeach</td>
<td><form method="post" action="/personel/{{ $s->id }}/pin" class="row">@csrf
    <select name="location_id" style="max-width:150px">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
    <select name="role" style="max-width:120px"><option value="WAITER">Kelner</option><option value="MANAGER">Manager</option></select>
    <input name="pin" inputmode="numeric" pattern="\d{4}|\d{6}" placeholder="PIN" style="max-width:90px" required><button class="btn small">Zapisz</button></form></td>
<td><form method="post" action="/personel/{{ $s->id }}/blokada">@csrf<button class="btn small ghost">{{ $s->active ? 'Blokuj' : 'Aktywuj' }}</button></form></td></tr>
@empty <tr><td colspan="4" class="muted">Brak personelu.</td></tr> @endforelse</tbody></table></div>
<form method="post" action="/personel" class="card row">@csrf<input name="name" placeholder="Imię i nazwisko" required style="max-width:240px"><input name="email" type="email" placeholder="E-mail (opcjonalnie)" style="max-width:220px"><input name="phone" placeholder="Telefon" style="max-width:160px"><button class="btn">Dodaj pracownika</button></form>
@endsection
