@extends('layouts.scanner')
@section('title', 'Świadczenie pracownicze')
@php use App\Support\Money; use App\Support\Labels; @endphp
@section('content')
<div class="card" style="text-align:center">
    <div class="badge {{ $voided ? 'danger' : 'ok' }}">{{ $voided ? 'ANULOWANO' : 'NALICZONO' }}</div>
    <div class="amount-big">{{ Money::format((int) $b->payable) }}</div>
    <div class="muted">płaci pracownik · {{ $b->employee->name }} · {{ Labels::benefit($b->type) }}</div>
</div>
@unless ($voided)<x-banner :b="$banner" />@endunless
<div class="card">
    <div class="spread"><span>Rachunek</span><strong>{{ Money::format((int) $b->bill_total) }}</strong></div>
    @if ($b->meal_amount)<div class="spread"><span>Posiłek pracowniczy</span><strong>−{{ Money::format((int) $b->meal_amount) }}</strong></div>@endif
    @if ($b->discount_amount)<div class="spread"><span>Rabat pracowniczy {{ $b->discount_percent }}%</span><strong>−{{ Money::format((int) $b->discount_amount) }}</strong></div>@endif
    <div class="spread"><span>Do zapłaty</span><strong>{{ Money::format((int) $b->payable) }}</strong></div>
    <div class="muted">Rachunek POS {{ $b->pos_receipt_number }} · {{ $b->on_duty ? 'w pracy' : 'poza pracą' }} · {{ $b->created_at->format('d.m.Y H:i') }}@if ($b->servedBy) · obsłużył(a) {{ $b->servedBy->name }}@endif</div>
</div>
<div class="row"><button class="btn big" style="flex:1" onclick="window.print()">Drukuj</button><a class="btn big ghost" href="/skanuj">Następny</a></div>
@unless ($voided)
<details class="card"><summary>Storno świadczenia</summary>
<form method="post" action="/pracownik/storno/{{ $b->id }}" style="margin-top:10px">@csrf<x-field name="reason" label="Powód" required /><x-field name="manager_pin" label="PIN managera (po 15 min)" type="password" /><button class="btn danger">Anuluj świadczenie</button></form></details>
@endunless
@endsection
