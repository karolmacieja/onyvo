@extends('layouts.base')
@php
    $u = auth('panel')->user();
    $c = $company ?? null;
    $f = fn (string $feature) => $c && \App\Services\Tenancy\Features::enabled($c, $feature);
    $is = fn (string $path) => request()->is(ltrim($path, '/')) || request()->is(ltrim($path, '/').'/*') ? 'active' : '';
    $exact = fn (string $path) => request()->is(ltrim($path, '/')) ? 'active' : '';
    $admin = $u->isSuperAdmin() || $u->isCompanyAdmin();
@endphp
@section('body')
<div class="shell">
    <aside class="sidebar">
        <a href="/" class="logo">OVYLY<b>.</b><small>Business</small></a>
        <nav>
            @if ($u->isSuperAdmin())
                <div class="group">Operator</div>
                <a class="{{ $exact('/operator') }}" href="/operator"><x-icon name="chart" size="18" />Pulpit</a>
                <a class="{{ $is('/operator/sieci') }}" href="/operator/sieci"><x-icon name="building-2" size="18" />Sieci</a>
                <a class="{{ $is('/operator/cennik') }}" href="/operator/cennik"><x-icon name="badge-percent" size="18" />Pakiety i cennik</a>
                <a class="{{ $is('/operator/rozliczenia') }}" href="/operator/rozliczenia"><x-icon name="receipt-text" size="18" />Abonamenty</a>
                <a class="{{ $is('/operator/raporty') }}" href="/operator/raporty"><x-icon name="file-text" size="18" />Raporty</a>
                <a class="{{ $is('/operator/monitoring') }}" href="/operator/monitoring"><x-icon name="shield-check" size="18" />Monitoring</a>
                <a class="{{ $is('/operator/demo') }}" href="/operator/demo"><x-icon name="message-square" size="18" />Zgłoszenia demo</a>
            @endif
            @if ($c)
                <div class="group">{{ $c->name }}</div>
                <a class="{{ request()->is('/') ? 'active' : '' }}" href="/"><x-icon name="layout-dashboard" size="18" />Pulpit</a>
                @if ($f('vouchers'))
                    <div class="group">Vouchery</div>
                    <a class="{{ $is('/vouchery') }}" href="/vouchery"><x-icon name="ticket" size="18" />Vouchery</a>
                    @if ($admin)
                        <a class="{{ $is('/zasoby/szablony') }}" href="/zasoby/szablony"><x-icon name="layers" size="18" />Rodzaje voucherów</a>
                        <a class="{{ $is('/wzory') }}" href="/wzory"><x-icon name="palette" size="18" />Wzory graficzne</a>
                        @if ($f('vouchers.paper'))<a class="{{ $is('/serie') }}" href="/serie"><x-icon name="printer" size="18" />Blankiety</a>@endif
                        @if ($f('vouchers.legacy'))<a class="{{ $is('/import') }}" href="/import"><x-icon name="upload" size="18" />Import starych bonów</a>@endif
                        @if ($f('vouchers.online'))<a class="{{ $is('/zamowienia') }}" href="/zamowienia"><x-icon name="shopping-bag" size="18" />Zamówienia online</a>@endif
                        <a class="{{ $is('/dokumenty') }}" href="/dokumenty"><x-icon name="file-text" size="18" />Dokumenty</a>
                        <a class="{{ $is('/clearing') }}" href="/clearing"><x-icon name="scale" size="18" />Clearing</a>
                    @endif
                    @if ($f('vouchers.promo'))<a class="{{ $is('/promo') }}" href="/promo"><x-icon name="sparkles" size="18" />Nagrody konkursowe</a>@endif
                @endif
                @if ($f('rewards'))
                    <div class="group">Lojalność</div>
                    <a class="{{ $is('/klienci') }}" href="/klienci"><x-icon name="users" size="18" />Klienci</a>
                    @if ($admin)
                        <a class="{{ $is('/lojalnosc') }}" href="/lojalnosc"><x-icon name="heart" size="18" />Program lojalnościowy</a>
                        <a class="{{ $is('/zasoby/nagrody') }}" href="/zasoby/nagrody"><x-icon name="gift" size="18" />Katalog nagród</a>
                        @if ($f('rewards.missions'))<a class="{{ $is('/zasoby/misje') }}" href="/zasoby/misje"><x-icon name="target" size="18" />Misje</a>@endif
                        @if ($f('rewards.contests'))<a class="{{ $is('/konkursy') }}" href="/konkursy"><x-icon name="trophy" size="18" />Konkursy</a>@endif
                        @if ($f('rewards.cards'))<a class="{{ $is('/karty') }}" href="/karty"><x-icon name="credit-card" size="18" />Karty fizyczne</a>@endif
                    @endif
                @elseif ($f('crm'))
                    <div class="group">Klienci</div>
                    <a class="{{ $is('/klienci') }}" href="/klienci"><x-icon name="users" size="18" />Klienci</a>
                @endif
                @if ($f('reviews'))
                    <div class="group">Opinie</div>
                    <a class="{{ $is('/opinie') }}" href="/opinie"><x-icon name="star" size="18" />Opinie Google</a>
                @endif
                @if ($f('bookings') || $f('marketing'))
                    <div class="group">Rozwój</div>
                    @if ($f('bookings'))<a class="{{ $is('/rezerwacje') }}" href="/rezerwacje"><x-icon name="calendar-days" size="18" />Rezerwacje</a>@if ($admin)<a class="{{ $is('/zasoby/stanowiska') }}" href="/zasoby/stanowiska"><x-icon name="armchair" size="18" />Stoliki i stanowiska</a>@endif @endif
                    @if ($f('marketing') && $admin)<a class="{{ $is('/kampanie') }}" href="/kampanie"><x-icon name="megaphone" size="18" />Kampanie</a><a class="{{ $is('/automatyzacje') }}" href="/automatyzacje"><x-icon name="zap" size="18" />Automatyzacje</a>@endif
                @endif
                <div class="group">Analityka</div>
                <a class="{{ $is('/raporty') }}" href="/raporty"><x-icon name="chart" size="18" />Raporty</a>
                <div class="group">Struktura</div>
                @if ($admin)
                    <a class="{{ $is('/zasoby/spolki') }}" href="/zasoby/spolki"><x-icon name="building-2" size="18" />Spółki</a>
                    <a class="{{ $is('/zasoby/lokale') }}" href="/zasoby/lokale"><x-icon name="map-pin" size="18" />Lokale</a>
                @endif
                <a class="{{ $is('/personel') }}" href="/personel"><x-icon name="user-round" size="18" />Zespół</a>
                @if ($f('staff'))
                    <a class="{{ request()->is('pracownicy/grafik') ? '' : $is('/pracownicy') }}" href="/pracownicy"><x-icon name="id-card" size="18" />Karty pracownicze</a>
                    <a class="{{ $is('/pracownicy/grafik') }}" href="/pracownicy/grafik"><x-icon name="calendar-days" size="18" />Grafik pracy</a>
                    @if ($admin)<a class="{{ $is('/zasoby/grupy-pracownicze') }}" href="/zasoby/grupy-pracownicze"><x-icon name="badge-percent" size="18" />Grupy świadczeń</a>@endif
                @endif
                <a class="{{ $is('/urzadzenia') }}" href="/urzadzenia"><x-icon name="tablet-smartphone" size="18" />Urządzenia</a>
                @if ($admin)
                    <div class="group">Ustawienia</div>
                    <a class="{{ $is('/ustawienia') }}" href="/ustawienia"><x-icon name="settings-2" size="18" />Wygląd i marka</a>
                    <a class="{{ $is('/moduly') }}" href="/moduly"><x-icon name="sliders-horizontal" size="18" />Moduły</a>
                    @if ($f('payments'))<a class="{{ $is('/bramki') }}" href="/bramki"><x-icon name="wallet" size="18" />Bramki płatnicze</a>@endif
                    <a class="{{ $is('/domeny') }}" href="/domeny"><x-icon name="globe" size="18" />Domeny</a>
                    @if ($f('integrations'))<a class="{{ $is('/integracje') }}" href="/integracje"><x-icon name="plug" size="18" />Integracje POS</a>@endif
                    <a class="{{ $is('/uzytkownicy') }}" href="/uzytkownicy"><x-icon name="users" size="18" />Dostęp do panelu</a>
                    <a class="{{ $is('/abonament') }}" href="/abonament"><x-icon name="receipt-text" size="18" />Abonament</a>
                    <a class="{{ $is('/audyt') }}" href="/audyt"><x-icon name="shield-check" size="18" />Historia zmian</a>
                @endif
            @endif
        </nav>
    </aside>
    <main class="main">
        <div class="topbar">
            <div>@yield('crumbs')</div>
            <div class="who">
                <span class="avatar">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                <span class="who-name"><strong>{{ $u->name }}</strong><small>{{ $u->roleLabel() }}{{ $c && ! $u->isSuperAdmin() ? '' : ($c ? ' · '.$c->name : '') }}</small></span>
                @if ($u->isSuperAdmin() && $c)
                    <form method="post" action="/operator/wyjdz" class="inline-form">@csrf<button class="btn small ghost">Wyjdź z sieci</button></form>
                @endif
                <form method="post" action="/wyloguj" class="inline-form">@csrf<button class="btn small ghost" title="Wyloguj"><x-icon name="log-out" size="16" />Wyloguj</button></form>
            </div>
        </div>
        <x-flash />
        @yield('content')
    </main>
</div>
@endsection
