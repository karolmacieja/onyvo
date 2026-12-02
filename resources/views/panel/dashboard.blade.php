@extends('layouts.panel')
@section('title', 'Pulpit')
@php use App\Support\Money; $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ').' %'; @endphp
@section('content')
<h1>{{ $company->name }}</h1>
<div class="grid grid-3">
    <div class="stat"><div class="label">Sprzedaż voucherów dziś</div><div class="value">{{ Money::format($stats['sold_today']) }}</div></div>
    <div class="stat"><div class="label">Realizacje dziś</div><div class="value">{{ Money::format($stats['redeemed_today']) }}</div></div>
    <div class="stat"><div class="label">Sprzedaż w tym miesiącu</div><div class="value">{{ Money::format($stats['sold_month']) }}</div></div>
    <div class="stat"><div class="label">Vouchery w obiegu (zobowiązanie)</div><div class="value">{{ Money::format($stats['liability']) }}</div></div>
    <div class="stat"><div class="label">Klienci programu</div><div class="value">{{ $stats['members'] }}</div></div>
    <div class="stat"><div class="label">Skany kart dziś</div><div class="value">{{ $stats['scans_today'] }}</div></div>
</div>
<h2>Wskaźniki ORYVO (30 dni)</h2>
<div class="grid grid-4">
    <div class="stat"><div class="label">Aktywni klienci</div><div class="value">{{ $kpi['active_customers'] }}</div></div>
    <div class="stat"><div class="label">Repeat Rate</div><div class="value">{{ $pct($kpi['repeat_rate']) }}</div></div>
    <div class="stat"><div class="label">Voucher Redemption</div><div class="value">{{ $pct($kpi['voucher_redemption']) }}</div></div>
    <div class="stat"><div class="label">Booking Conversion</div><div class="value">{{ $pct($kpi['booking_conversion']) }}</div></div>
</div>
<div class="grid grid-2" style="margin-top:16px;">
    <div class="card">
        <h3>Ostatnie operacje</h3>
        <table class="t"><tbody>
        @forelse ($recent as $r)
            <tr><td>{{ substr($r->created_at, 5, 11) }}</td><td>{{ $r->type }}</td><td><a href="/vouchery/{{ $r->voucher_id }}">{{ $r->code }}</a></td><td>{{ $r->location }}</td><td class="num">{{ Money::format((int) $r->amount) }}</td></tr>
        @empty <tr><td class="muted">Brak operacji.</td></tr> @endforelse
        </tbody></table>
    </div>
    <div class="card">
        <h3>Opinie Google</h3>
        @forelse ($ratings as $r)
            <div class="spread"><span>{{ $r->location_id ? \App\Models\Location::find($r->location_id)?->name : '' }}</span><strong>★ {{ number_format((float) $r->rating, 1, ',', '') }} ({{ $r->reviews_count }})</strong></div>
        @empty <p class="muted">Brak danych — uzupełnij Google Place ID lokali.</p> @endforelse
        @if ($unread)<p><a class="badge warn" href="/opinie">{{ $unread }} nieprzeczytanych wiadomości od gości</a></p>@endif
    </div>
</div>
@endsection
