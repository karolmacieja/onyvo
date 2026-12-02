@extends('layouts.panel')
@section('title', 'Operator')
@php use App\Support\Money; $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ').' %'; @endphp
@section('content')
<div class="greeting"><div><h1>Platforma OVYLY</h1><p>Najważniejsze liczby wszystkich sieci w jednym miejscu.</p></div><a class="btn accent" href="/operator/sieci/nowa"><x-icon name="plus" size="16" />Dodaj sieć</a></div>
<h2>8 kluczowych wskaźników</h2>
<div class="grid grid-4">
    <div class="stat"><span class="ico"><x-icon name="building-2" /></span><span class="label">Aktywne firmy</span><div class="value">{{ $kpi['active_companies'] }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="users" /></span><span class="label">Aktywni klienci (30 dni)</span><div class="value">{{ $kpi['active_customers'] }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="repeat" /></span><span class="label">Repeat Rate</span><div class="value">{{ $pct($kpi['repeat_rate']) }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="ticket" /></span><span class="label">Voucher Redemption</span><div class="value">{{ $pct($kpi['voucher_redemption']) }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="calendar-days" /></span><span class="label">Booking Conversion</span><div class="value">{{ $pct($kpi['booking_conversion']) }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="trending-up" /></span><span class="label">MRR</span><div class="value">{{ Money::format($kpi['mrr']) }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="circle-alert" /></span><span class="label">Churn (bieżący miesiąc)</span><div class="value">{{ $pct($kpi['churn']) }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="target" /></span><span class="label">CAC</span><div class="value">{{ $kpi['cac'] !== null ? Money::format($kpi['cac']) : '—' }}</div></div>
</div>
<h2>Skala</h2>
<div class="grid grid-4">
    <div class="stat"><span class="ico"><x-icon name="building-2" /></span><span class="label">Sieci</span><div class="value">{{ $companies }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="map-pin" /></span><span class="label">Lokale fizyczne</span><div class="value">{{ $locations }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="user-round" /></span><span class="label">Globalne konta klientów</span><div class="value">{{ $users }}</div></div>
    <div class="stat"><span class="ico"><x-icon name="shopping-bag" /></span><span class="label">GMV voucherów (miesiąc)</span><div class="value">{{ Money::format($gmv) }}</div></div>
</div>
<div class="row" style="margin-top:16px">
    @if ($failures)<a class="badge danger" href="/operator/monitoring">{{ $failures }} błędów wysyłek / integracji (24 h)</a>@endif
    @if ($demos)<a class="badge warn" href="/operator/demo">{{ $demos }} nowych zgłoszeń demo</a>@endif
</div>
@endsection
