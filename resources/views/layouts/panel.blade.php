@extends('layouts.base')
@php
    $u = auth('panel')->user();
    $c = $company ?? null;
    $f = fn (string $feature) => $c && \App\Services\Tenancy\Features::enabled($c, $feature);
    $is = fn (string $path) => request()->is(ltrim($path, '/')) || request()->is(ltrim($path, '/').'/*') ? 'active' : '';
    $admin = $u->isSuperAdmin() || $u->isCompanyAdmin();
@endphp
@section('body')
<div class="shell">
    <aside class="sidebar">
        <a href="/" class="logo">ORYVO<b>.</b> <small style="font-weight:400;color:#7FA095;font-size:.7rem;">Business</small></a>
        <nav>
            @if ($u->isSuperAdmin())
                <div class="group">Operator</div>
                <a class="{{ $is('/operator') }}" href="/operator">Pulpit KPI</a>
                <a class="{{ $is('/operator/sieci') }}" href="/operator/sieci">Sieci (tenanci)</a>
                <a class="{{ $is('/operator/cennik') }}" href="/operator/cennik">Pakiety i cennik</a>
                <a class="{{ $is('/operator/rozliczenia') }}" href="/operator/rozliczenia">Rozliczenia abonamentów</a>
                <a class="{{ $is('/operator/raporty') }}" href="/operator/raporty">Raporty platformy</a>
                <a class="{{ $is('/operator/monitoring') }}" href="/operator/monitoring">Monitoring</a>
                <a class="{{ $is('/operator/demo') }}" href="/operator/demo">Zgłoszenia demo</a>
            @endif
            @if ($c)
                <div class="group">{{ $c->name }}</div>
                <a class="{{ request()->is('/') ? 'active' : '' }}" href="/">Pulpit</a>
                @if ($f('vouchers'))
                    <div class="group">Vouchery</div>
                    <a class="{{ $is('/vouchery') }}" href="/vouchery">Vouchery</a>
                    @if ($admin)
                        <a class="{{ $is('/zasoby/szablony') }}" href="/zasoby/szablony">Rodzaje voucherów</a>
                        <a class="{{ $is('/wzory') }}" href="/wzory">Wzory graficzne</a>
                        @if ($f('vouchers.paper'))<a class="{{ $is('/serie') }}" href="/serie">Blankiety papierowe</a>@endif
                        @if ($f('vouchers.legacy'))<a class="{{ $is('/import') }}" href="/import">Migracja (import)</a>@endif
                        @if ($f('vouchers.online'))<a class="{{ $is('/zamowienia') }}" href="/zamowienia">Zamówienia online</a>@endif
                        <a class="{{ $is('/dokumenty') }}" href="/dokumenty">Dokumenty</a>
                        <a class="{{ $is('/clearing') }}" href="/clearing">Clearing</a>
                    @endif
                    @if ($f('vouchers.promo'))<a class="{{ $is('/promo') }}" href="/promo">Wydanie konkursowe</a>@endif
                @endif
                @if ($f('rewards'))
                    <div class="group">Lojalność</div>
                    <a class="{{ $is('/klienci') }}" href="/klienci">Klienci</a>
                    @if ($admin)
                        <a class="{{ $is('/lojalnosc') }}" href="/lojalnosc">Zasady programu</a>
                        <a class="{{ $is('/zasoby/nagrody') }}" href="/zasoby/nagrody">Katalog nagród</a>
                        @if ($f('rewards.missions'))<a class="{{ $is('/zasoby/misje') }}" href="/zasoby/misje">Misje</a>@endif
                        @if ($f('rewards.contests'))<a class="{{ $is('/konkursy') }}" href="/konkursy">Konkursy</a>@endif
                        @if ($f('rewards.cards'))<a class="{{ $is('/karty') }}" href="/karty">Karty fizyczne</a>@endif
                    @endif
                @elseif ($f('crm'))
                    <div class="group">Klienci</div>
                    <a class="{{ $is('/klienci') }}" href="/klienci">Klienci</a>
                @endif
                @if ($f('reviews'))
                    <div class="group">Opinie</div>
                    <a class="{{ $is('/opinie') }}" href="/opinie">Opinie Google</a>
                @endif
                @if ($f('bookings') || $f('marketing'))
                    <div class="group">Rozwój</div>
                    @if ($f('bookings'))<a class="{{ $is('/rezerwacje') }}" href="/rezerwacje">Rezerwacje</a>@if ($admin)<a class="{{ $is('/zasoby/stanowiska') }}" href="/zasoby/stanowiska">Stoliki / stanowiska</a>@endif @endif
                    @if ($f('marketing') && $admin)<a class="{{ $is('/kampanie') }}" href="/kampanie">Kampanie</a><a class="{{ $is('/automatyzacje') }}" href="/automatyzacje">Automatyzacje</a>@endif
                @endif
                <div class="group">Analityka</div>
                <a class="{{ $is('/raporty') }}" href="/raporty">Raporty</a>
                <div class="group">Struktura</div>
                @if ($admin)
                    <a class="{{ $is('/zasoby/spolki') }}" href="/zasoby/spolki">Spółki (NIP)</a>
                    <a class="{{ $is('/zasoby/lokale') }}" href="/zasoby/lokale">Lokale</a>
                @endif
                <a class="{{ $is('/personel') }}" href="/personel">Personel i PIN-y</a>
                <a class="{{ $is('/urzadzenia') }}" href="/urzadzenia">Urządzenia</a>
                @if ($admin)
                    <div class="group">Ustawienia</div>
                    <a class="{{ $is('/ustawienia') }}" href="/ustawienia">Marka i ustawienia</a>
                    <a class="{{ $is('/moduly') }}" href="/moduly">Moduły (Feature Flags)</a>
                    @if ($f('payments'))<a class="{{ $is('/bramki') }}" href="/bramki">Bramki płatnicze</a>@endif
                    <a class="{{ $is('/domeny') }}" href="/domeny">Domeny</a>
                    @if ($f('integrations'))<a class="{{ $is('/integracje') }}" href="/integracje">Integracje POS</a>@endif
                    <a class="{{ $is('/uzytkownicy') }}" href="/uzytkownicy">Użytkownicy panelu</a>
                    <a class="{{ $is('/abonament') }}" href="/abonament">Abonament</a>
                    <a class="{{ $is('/audyt') }}" href="/audyt">Dziennik audytu</a>
                @endif
            @endif
        </nav>
    </aside>
    <main class="main">
        <div class="topbar">
            <div>@yield('crumbs')</div>
            <div class="row who">
                <span>{{ $u->name }} · {{ $u->roleLabel() }}</span>
                @if ($u->isSuperAdmin() && $c)
                    <form method="post" action="/operator/wyjdz" class="inline-form">@csrf<button class="btn small ghost">Wyjdź z sieci</button></form>
                @endif
                <form method="post" action="/wyloguj" class="inline-form">@csrf<button class="btn small ghost">Wyloguj</button></form>
            </div>
        </div>
        <x-flash />
        @yield('content')
    </main>
</div>
@endsection
