@extends('layouts.tenant')
@section('title', 'Rezerwacje')
@section('content')
<div class="page-head"><h1>Zarezerwuj</h1><p>Wybierz dzień i godzinę — potwierdzenie przyjdzie SMS-em.</p></div>
<form class="card row" style="align-items:flex-end"><div class="field" style="flex:1;min-width:160px;margin:0"><label for="bdate">Dzień</label><input id="bdate" type="date" name="date" value="{{ $date->toDateString() }}" min="{{ now()->toDateString() }}"></div><button class="btn ghost"><x-icon name="search" size="16" />Pokaż terminy</button></form>
@forelse ($resources as $r)
<div class="card">
    <div class="spread"><span style="display:flex;gap:12px;align-items:center"><span class="list-ico"><x-icon name="calendar-days" size="20" /></span><span><strong>{{ $r->name }}</strong><br><small class="muted">{{ $r->location->name }} · do {{ $r->capacity }} os.</small></span></span></div>
@if (count($slots[$r->id]))
<form method="post" action="/rezerwacje" style="margin-top:8px">@csrf<input type="hidden" name="resource_id" value="{{ $r->id }}"><input type="hidden" name="date" value="{{ $date->toDateString() }}">
<div class="slot-grid">@foreach ($slots[$r->id] as $s)<label><input type="radio" name="time" value="{{ $s }}" required><span>{{ $s }}</span></label>@endforeach</div>
<div class="grid grid-2"><x-field name="name" label="Imię" :value="auth('customer')->user()?->name" required /><x-field name="phone" label="Telefon" :value="auth('customer')->user()?->phone" required /><x-field name="party_size" label="Liczba osób" type="number" value="2" required /><x-field name="note" label="Uwagi" /></div>
<button class="btn accent block">Rezerwuję</button></form>
@else <p class="muted">Brak wolnych terminów tego dnia — wybierz inny dzień.</p> @endif
</div>
@empty <div class="card empty"><div class="ico"><x-icon name="calendar-days" size="24" /></div>Rezerwacje online są chwilowo niedostępne.</div> @endforelse
@endsection
