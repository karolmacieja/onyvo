@extends('layouts.scanner')
@section('title', 'Potwierdzenie')
@php use App\Support\Money; @endphp
@section('content')
<div class="card" style="text-align:center">
    <div class="badge ok">ZREALIZOWANO</div>
    @if ($group->count() > 1)
        <div class="amount-big">{{ Money::format(-(int) $group->sum('amount')) }}</div>
        <div class="muted">{{ $group->count() }} vouchery na jednym rachunku</div>
        <table class="t" style="margin:10px 0;text-align:left">
            @foreach ($group as $g)<tr><td class="mono">{{ $g->voucher->code }}</td><td>{{ Money::format(-(int) $g->amount) }}</td><td class="muted">saldo {{ Money::format((int) $g->balance_after) }}</td></tr>@endforeach
        </table>
    @else
        <div class="amount-big">{{ Money::format(-(int) $tx->amount) }}</div>
        <div>Pozostałe saldo: <strong>{{ Money::format((int) $tx->balance_after) }}</strong></div>
    @endif
    <div class="muted">Rachunek POS: {{ $tx->currentReceiptNumber() }}@if ($tx->bill_total) · rachunek {{ Money::format((int) $tx->bill_total) }}@endif @if ($tx->surcharge) · dopłata gościa {{ Money::format((int) $tx->surcharge) }}@endif</div>
    @if ($tx->service_amount)<div class="banner yellow" style="margin-top:10px"><strong>DOBIJ DO RACHUNKU SERWIS: {{ Money::format((int) $tx->service_amount) }}</strong><br>Voucher jednorazowy jest wart więcej niż rachunek — reszta to serwis.</div>@endif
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
    @if ($group->count() > 1)<p class="muted">Storno anuluje wszystkie vouchery z tego rachunku.</p>@endif
    <x-field name="reason" label="Powód" required />
    <x-field name="manager_pin" label="PIN managera (po 15 minutach)" type="password" attrs='inputmode="numeric"' />
    <button class="btn danger">Anuluj realizację</button>
</form></details>
@endsection
