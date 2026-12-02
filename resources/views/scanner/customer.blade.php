@extends('layouts.scanner')
@section('title', 'Klient')
@section('content')
@if ($user)
<div class="card">
    <strong>{{ $user->name ?: 'Klient' }}</strong> <span class="muted">{{ $user->phone }}</span>
    @if ($membership)<div class="amount-big">{{ $membership->points_balance }} pkt · {{ $membership->stamps_balance }} piecz.</div>@else<div class="muted">Pierwsza wizyta w tej sieci — członkostwo zostanie utworzone.</div>@endif
</div>
@else
<div class="flash info">Nowa karta / numer — klient zostanie dodany do programu przy naliczeniu.</div>
@endif
<form method="post" action="/lojalnosc/nalicz" class="card">@csrf
    <input type="hidden" name="identifier" value="{{ $identifier }}">
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    @if (! empty($bind))<x-field name="bind_phone" label="Nowa karta — telefon lub e-mail klienta (aktywacja karty)" required attrs='inputmode="tel"' />@endif
    <x-field name="bill_amount" label="Kwota rachunku (zł)" required attrs='inputmode="decimal" autofocus' />
    <x-field name="pos_receipt_number" label="Numer rachunku POS (opcjonalnie)" />
    <button class="btn big block">Nalicz punkty / pieczątki</button>
</form>
@if ($rewards->isNotEmpty())
<div class="card"><h3>Nagrody klienta</h3>
@foreach ($rewards as $ur)<div class="spread"><span>{{ $ur->reward->name }}</span><span class="muted">{{ $ur->isUsableAt($device->location) ? 'do odbioru tutaj' : 'nie w tym lokalu' }}</span></div>@endforeach
<p class="muted">Wydanie nagrody wymaga dynamicznego kodu z aplikacji klienta (ważny 60 s).</p></div>
@endif
@endsection
