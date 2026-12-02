@extends('layouts.scanner')
@section('title', 'Potwierdzenie')
@php use App\Support\Money; @endphp
@section('content')
<div class="card" style="text-align:center">
    <div class="badge ok">ZREALIZOWANO</div>
    <div class="amount-big">{{ Money::format(-(int) $tx->amount) }}</div>
    <div>Pozostałe saldo: <strong>{{ Money::format((int) $tx->balance_after) }}</strong></div>
    <div class="muted">Rachunek POS: {{ $tx->currentReceiptNumber() }}@if ($tx->surcharge) · dopłata gościa {{ Money::format((int) $tx->surcharge) }}@endif</div>
    @if ($tx->fiscal_amount !== null)<div><strong>Do zafiskalizowania: {{ Money::format((int) $tx->fiscal_amount) }}</strong></div>@endif
</div>
<x-banner :b="$banner" />
<div class="row"><a class="btn big" style="flex:1" href="/potwierdzenie/{{ $tx->id }}/pdf" target="_blank">Drukuj / PDF dla gościa</a><a class="btn big ghost" href="/skanuj">Następny</a></div>
@if ($reviewQr)<div class="card" style="text-align:center;margin-top:12px"><div style="width:140px;margin:0 auto">{!! $reviewQr !!}</div><small>„Oceń wizytę w Google” — pokaż gościowi lub wydrukuj</small></div>@endif
<details class="card"><summary>Korekta numeru rachunku (PIN managera)</summary>
<form method="post" action="/korekta/{{ $tx->id }}" style="margin-top:10px">@csrf
    <x-field name="pos_receipt_number" label="Poprawny numer" required /><x-field name="reason" label="Powód" required value="literówka" />
    <x-field name="manager_pin" label="PIN managera" type="password" required attrs='inputmode="numeric"' />
    <button class="btn">Skoryguj</button>
</form></details>
<details class="card"><summary>Storno (VOID)</summary>
<form method="post" action="/storno/{{ $tx->id }}" style="margin-top:10px">@csrf
    <x-field name="reason" label="Powód" required />
    <x-field name="manager_pin" label="PIN managera (po 15 minutach)" type="password" attrs='inputmode="numeric"' />
    <button class="btn danger">Anuluj realizację</button>
</form></details>
@endsection
