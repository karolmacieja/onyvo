@extends('layouts.tenant')
@section('title', 'Rezerwacje')
@section('content')
<h1>Zarezerwuj</h1>
<form class="row card"><input type="date" name="date" value="{{ $date->toDateString() }}" min="{{ now()->toDateString() }}"><button class="btn ghost">Pokaż terminy</button></form>
@forelse ($resources as $r)
<div class="card"><strong>{{ $r->location->name }} — {{ $r->name }}</strong> <span class="muted">do {{ $r->capacity }} os.</span>
@if (count($slots[$r->id]))
<form method="post" action="/rezerwacje" style="margin-top:8px">@csrf<input type="hidden" name="resource_id" value="{{ $r->id }}"><input type="hidden" name="date" value="{{ $date->toDateString() }}">
<div class="row">@foreach ($slots[$r->id] as $s)<label class="check"><input type="radio" name="time" value="{{ $s }}" required> {{ $s }}</label>@endforeach</div>
<div class="grid grid-2"><x-field name="name" label="Imię" :value="auth('customer')->user()?->name" required /><x-field name="phone" label="Telefon" :value="auth('customer')->user()?->phone" required /><x-field name="party_size" label="Liczba osób" type="number" value="2" required /><x-field name="note" label="Uwagi" /></div>
<button class="btn">Rezerwuję</button></form>
@else <p class="muted">Brak wolnych terminów tego dnia.</p> @endif
</div>
@empty <p class="muted">Rezerwacje online są niedostępne.</p> @endforelse
@endsection
