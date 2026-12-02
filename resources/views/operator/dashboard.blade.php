@extends('layouts.panel')
@section('title', 'Operator')
@php use App\Support\Money; $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ').' %'; @endphp
@section('content')
<h1>Panel Operatora OVYLY</h1>
<h2>8 kluczowych wskaźników</h2>
<div class="grid grid-4">
    <div class="stat"><div class="label">Aktywne firmy</div><div class="value">{{ $kpi['active_companies'] }}</div></div>
    <div class="stat"><div class="label">Aktywni klienci (30 dni)</div><div class="value">{{ $kpi['active_customers'] }}</div></div>
    <div class="stat"><div class="label">Repeat Rate</div><div class="value">{{ $pct($kpi['repeat_rate']) }}</div></div>
    <div class="stat"><div class="label">Voucher Redemption</div><div class="value">{{ $pct($kpi['voucher_redemption']) }}</div></div>
    <div class="stat"><div class="label">Booking Conversion</div><div class="value">{{ $pct($kpi['booking_conversion']) }}</div></div>
    <div class="stat"><div class="label">MRR</div><div class="value">{{ Money::format($kpi['mrr']) }}</div></div>
    <div class="stat"><div class="label">Churn (bieżący miesiąc)</div><div class="value">{{ $pct($kpi['churn']) }}</div></div>
    <div class="stat"><div class="label">CAC</div><div class="value">{{ $kpi['cac'] !== null ? Money::format($kpi['cac']) : '—' }}</div></div>
</div>
<h2>Skala</h2>
<div class="grid grid-4">
    <div class="stat"><div class="label">Sieci</div><div class="value">{{ $companies }}</div></div>
    <div class="stat"><div class="label">Lokale fizyczne</div><div class="value">{{ $locations }}</div></div>
    <div class="stat"><div class="label">Globalne konta klientów</div><div class="value">{{ $users }}</div></div>
    <div class="stat"><div class="label">GMV voucherów (miesiąc)</div><div class="value">{{ Money::format($gmv) }}</div></div>
</div>
<div class="row" style="margin-top:16px">
    @if ($failures)<a class="badge danger" href="/operator/monitoring">{{ $failures }} błędów wysyłek / integracji (24 h)</a>@endif
    @if ($demos)<a class="badge warn" href="/operator/demo">{{ $demos }} nowych zgłoszeń demo</a>@endif
</div>
@endsection
