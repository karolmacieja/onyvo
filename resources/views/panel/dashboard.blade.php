@extends('layouts.panel')
@section('title', 'Pulpit')
@php
    use App\Support\Money;
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', ' ').' %';
    $f = fn ($x) => \App\Services\Tenancy\Features::enabled($company, $x);
    $hour = (int) now()->format('G');
    $hello = $hour < 12 ? 'Dzień dobry' : ($hour < 18 ? 'Cześć' : 'Dobry wieczór');
    $first = explode(' ', auth('panel')->user()->name)[0];
    $txLabel = ['ISSUE' => 'Sprzedaż vouchera', 'REDEEM' => 'Realizacja', 'VOID' => 'Storno', 'REFUND' => 'Zwrot', 'EXPIRE' => 'Wygaśnięcie', 'MIGRATE_IMPORT' => 'Import'];
@endphp
@section('content')
<div class="greeting">
    <div>
        <h1>{{ $hello }}, {{ $first }}</h1>
        <p>Tak wygląda dziś {{ $company->displayName() }} — {{ now()->translatedFormat('l, j F') }}.</p>
    </div>
    @if ($unread)<a class="btn ghost" href="/opinie"><x-icon name="message-square" size="16" />{{ $unread }} {{ $unread === 1 ? 'nowa wiadomość' : 'nowe wiadomości' }} od gości</a>@endif
</div>

<div class="quick">
    @if ($f('vouchers.promo'))<a href="/promo"><span class="ico"><x-icon name="sparkles" /></span>Podaruj voucher</a>@endif
    @if ($f('vouchers'))<a href="/vouchery"><span class="ico"><x-icon name="search" /></span>Znajdź voucher</a>@endif
    @if ($f('rewards'))<a href="/klienci"><span class="ico"><x-icon name="users" /></span>Twoi goście</a>@endif
    @if ($f('marketing'))<a href="/kampanie"><span class="ico"><x-icon name="send" /></span>Wyślij kampanię</a>@endif
    <a href="/raporty/shift-cash"><span class="ico"><x-icon name="receipt-text" /></span>Rozliczenie dnia</a>
</div>

<div class="grid grid-3">
    <div class="stat"><span class="ico"><x-icon name="shopping-bag" /></span><span class="label">Sprzedaż voucherów dziś</span><span class="value">{{ Money::format($stats['sold_today']) }}</span><span class="hint">w tym miesiącu {{ Money::format($stats['sold_month']) }}</span></div>
    <div class="stat"><span class="ico navy"><x-icon name="ticket" /></span><span class="label">Zrealizowano dziś</span><span class="value">{{ Money::format($stats['redeemed_today']) }}</span><span class="hint">w Twoich lokalach</span></div>
    <div class="stat"><span class="ico warm"><x-icon name="wallet" /></span><span class="label">Vouchery w rękach gości</span><span class="value">{{ Money::format($stats['liability']) }}</span><span class="hint">do wykorzystania w lokalach</span></div>
    <div class="stat"><span class="ico"><x-icon name="heart" /></span><span class="label">Goście w programie</span><span class="value">{{ $stats['members'] }}</span><span class="hint">aktywnych w 30 dni: {{ $kpi['active_customers'] }}</span></div>
    <div class="stat"><span class="ico blue"><x-icon name="repeat" /></span><span class="label">Wracają ponownie</span><span class="value">{{ $pct($kpi['repeat_rate']) }}</span><span class="hint">gości z 2+ wizytami w 30 dni</span></div>
    <div class="stat"><span class="ico navy"><x-icon name="scan-line" /></span><span class="label">Skany kart dziś</span><span class="value">{{ $stats['scans_today'] }}</span><span class="hint">vouchery wykorzystane: {{ $pct($kpi['voucher_redemption']) }}</span></div>
</div>

<div class="grid grid-2" style="margin-top:18px;">
    <div class="card">
        <div class="spread"><h3>Ostatnio w lokalach</h3><a class="btn small ghost" href="/vouchery">Wszystkie <x-icon name="arrow-right" size="14" /></a></div>
        <div class="feed">
        @forelse ($recent as $r)
            <a class="feed-item" href="/vouchery/{{ $r->voucher_id }}" style="text-decoration:none">
                <span class="ico {{ $r->amount > 0 ? 'in' : '' }}"><x-icon name="{{ $r->type === 'ISSUE' ? 'shopping-bag' : ($r->type === 'REDEEM' ? 'ticket' : 'history') }}" size="18" /></span>
                <span class="body"><strong>{{ $txLabel[$r->type] ?? $r->type }}</strong><small>{{ $r->location ?? 'Sklep online' }} · {{ \Carbon\Carbon::parse($r->created_at)->diffForHumans() }}</small></span>
                <span class="amount">{{ $r->amount > 0 ? '+' : '' }}{{ Money::format((int) $r->amount) }}</span>
            </a>
        @empty
            <div class="empty"><div class="ico"><x-icon name="ticket" size="24" /></div>Gdy sprzedasz pierwszy voucher, zobaczysz go tutaj.</div>
        @endforelse
        </div>
    </div>
    <div class="card">
        <div class="spread"><h3>Opinie w Google</h3>@if ($f('reviews'))<a class="btn small ghost" href="/opinie">Szczegóły <x-icon name="arrow-right" size="14" /></a>@endif</div>
        <div class="feed">
        @forelse ($ratings as $r)
            <div class="feed-item"><span class="ico in"><x-icon name="star" size="18" /></span>
                <span class="body"><strong>{{ \App\Models\Location::find($r->location_id)?->name }}</strong><small>{{ $r->reviews_count }} opinii</small></span>
                <span class="amount">★ {{ number_format((float) $r->rating, 1, ',', '') }}</span></div>
        @empty
            <div class="empty"><div class="ico"><x-icon name="star" size="24" /></div>Dodaj Google Place ID w ustawieniach lokali, a pokażemy tu oceny Twoich restauracji.</div>
        @endforelse
        </div>
    </div>
</div>
@endsection
