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
    <div>@if ($me)<a href="/konto" class="avatar" style="background:rgba(255,255,255,.14);color:#fff" title="Moje konto">{{ mb_strtoupper(mb_substr($me->name ?: 'G', 0, 1)) }}</a>@else<a href="/logowanie" class="btn small accent">Zaloguj się</a>@endif</div>
</header>
<main class="app-body">
    <x-flash />
    @yield('content')
    <footer class="muted" style="margin-top:28px;font-size:.78rem;text-align:center">
        {{ $c->name }} · <a href="/regulamin">Regulamin</a> · <a href="/lokale">Lokale</a><br>
        Obsługiwane przez OVYLY — administrator danych: {{ config('ovyly.owner.name') }} ({{ config('ovyly.owner.iod_email') }}) wraz z {{ $c->name }} w zakresie programu.
    </footer>
</main>
@php
    // Bottom bar: at most 5 items; the loyalty card is the main action and always sits in the middle.
    $shopOn = $f('vouchers.online');
    $navItems = array_values(array_filter([
        ['/', 'house', 'Start', request()->is('/')],
        $f('vouchers') ? [$shopOn ? '/sklep' : '/vouchery', 'gift', 'Vouchery', request()->is('sklep*') || request()->is('vouchery*') || request()->is('v/*')] : null,
        $f('rewards') ? ['/nagrody', 'award', 'Nagrody', request()->is('nagrody*') || request()->is('misje') || request()->is('konkursy')] : null,
        $f('bookings') && ! ($f('rewards') && $f('vouchers')) ? ['/rezerwacje', 'calendar-days', 'Rezerwuj', request()->is('rezerwacj*')] : null,
        ['/konto', 'user-round', 'Konto', request()->is('konto') || request()->is('zgody') || request()->is('lokale') || request()->is('logowanie')],
    ]));
    $navCard = $f('rewards') ? ['/karta', 'qr-code', 'Karta', request()->is('karta')] : null;
    if ($navCard) { array_splice($navItems, intdiv(count($navItems), 2), 0, [$navCard + [4 => true]]); }
@endphp
<nav class="app-nav" aria-label="Menu aplikacji">
    @foreach ($navItems as $it)
        @if ($it[4] ?? false)
            <a href="{{ $it[0] }}" class="nav-card {{ $it[3] ? 'active' : '' }}" aria-label="Moja karta"><span class="nav-card-btn"><x-icon name="qr-code" size="26" /></span>{{ $it[2] }}</a>
        @else
            <a href="{{ $it[0] }}" class="{{ $it[3] ? 'active' : '' }}" @if ($it[3]) aria-current="page" @endif><x-icon :name="$it[1]" size="22" />{{ $it[2] }}</a>
        @endif
    @endforeach
</nav>
<script>window.OVYLY = { vapid: @json(config('ovyly.vapid.public')), loggedIn: {{ $me ? 'true' : 'false' }} };</script>
<script src="/js/app.js?v=1"></script>
@endsection
