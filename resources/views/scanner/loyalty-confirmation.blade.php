@extends('layouts.scanner')
@section('title', 'Naliczono')
@section('content')
<div class="card" style="text-align:center">
    <div class="badge ok">NALICZONO</div>
    <div class="amount-big">+{{ $tx->points }} pkt @if ($tx->stamps)· +{{ $tx->stamps }} piecz.@endif</div>
    <div>Saldo klienta: <strong>{{ $tx->membership->points_balance }} pkt · {{ $tx->membership->stamps_balance }} piecz.</strong></div>
    <div class="muted">{{ $tx->membership->user->name }} · rachunek {{ \App\Support\Money::format((int) $tx->bill_amount) }}</div>
</div>
<div class="row"><button class="btn big" style="flex:1" onclick="window.print()">Drukuj potwierdzenie</button><a class="btn big ghost" href="/skanuj">Następny</a></div>
@if ($reviewQr)<div class="card" style="text-align:center;margin-top:12px"><div style="width:140px;margin:0 auto">{!! $reviewQr !!}</div><small>Oceń wizytę w Google</small></div>@endif
<details class="card"><summary>Storno naliczenia</summary>
<form method="post" action="/lojalnosc/storno/{{ $tx->id }}" style="margin-top:10px">@csrf<x-field name="reason" label="Powód" required /><x-field name="manager_pin" label="PIN managera (po 15 min)" type="password" /><button class="btn danger">Anuluj naliczenie</button></form></details>
@endsection
