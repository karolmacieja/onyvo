@php
    $c = app('tenant');
    $primary = $c->brand('primary_color', '#14232B');
    $accent = $c->brand('accent_color', '#45D6AF');
    $me = auth('customer')->user();
    $f = fn ($x) => \App\Services\Tenancy\Features::enabled($c, $x);
@endphp
@extends('layouts.base', ['titleSuffix' => $c->displayName()])
@push('head')
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ $primary }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $c->brand('short_name') ?: $c->displayName() }}">
    <link rel="apple-touch-icon" href="{{ $c->brand('icon_path') ? '/storage/'.$c->brand('icon_path') : '/icons/ovyly-192.png' }}">
    <style>:root{--primary: {{ $primary }}; --accent: {{ $accent }};}</style>
@endpush
@section('body')
<header class="app-header">
    <a href="/">@if ($c->brand('logo_path'))<img src="/storage/{{ $c->brand('logo_path') }}" alt="{{ $c->displayName() }}">@else<span class="brand-name">{{ $c->displayName() }}</span>@endif</a>
    <div>@if ($me)<a href="/zgody" class="avatar" style="background:rgba(255,255,255,.14);color:#fff" title="Moje konto">{{ mb_strtoupper(mb_substr($me->name ?: 'G', 0, 1)) }}</a>@else<a href="/logowanie" class="btn small accent">Zaloguj się</a>@endif</div>
</header>
<main class="app-body">
    <x-flash />
    @yield('content')
    <footer class="muted" style="margin-top:28px;font-size:.78rem;text-align:center">
        {{ $c->name }} · <a href="/regulamin">Regulamin</a> · <a href="/lokale">Lokale</a><br>
        Obsługiwane przez OVYLY — administrator danych: {{ config('ovyly.owner.name') }} ({{ config('ovyly.owner.iod_email') }}) wraz z {{ $c->name }} w zakresie programu.
    </footer>
</main>
<nav class="app-nav">
    <a href="/" class="{{ request()->is('/') ? 'active' : '' }}"><x-icon name="house" size="22" />Start</a>
    @if ($f('vouchers.online'))<a href="/sklep" class="{{ request()->is('sklep*') ? 'active' : '' }}"><x-icon name="gift" size="22" />Vouchery</a>@endif
    @if ($f('rewards'))<a href="/karta" class="nav-card {{ request()->is('karta') ? 'active' : '' }}" aria-label="Moja karta"><span class="nav-card-btn"><x-icon name="qr-code" size="26" /></span>Karta</a><a href="/nagrody" class="{{ request()->is('nagrody*') ? 'active' : '' }}"><x-icon name="award" size="22" />Nagrody</a>@endif
    @if ($f('vouchers'))<a href="/vouchery" class="{{ request()->is('vouchery') ? 'active' : '' }}"><x-icon name="wallet" size="22" />Portfel</a>@endif
    @if ($f('bookings'))<a href="/rezerwacje" class="{{ request()->is('rezerwacje') ? 'active' : '' }}"><x-icon name="calendar-days" size="22" />Rezerwuj</a>@endif
</nav>
<script>window.OVYLY = { vapid: @json(config('ovyly.vapid.public')), loggedIn: {{ $me ? 'true' : 'false' }} };</script>
<script src="/js/app.js?v=1"></script>
@endsection
