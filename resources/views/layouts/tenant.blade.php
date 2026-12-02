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
    <a href="/">@if ($c->brand('logo_path'))<img src="/storage/{{ $c->brand('logo_path') }}" alt="{{ $c->displayName() }}">@else<strong>{{ $c->displayName() }}</strong>@endif</a>
    <div>@if ($me)<a href="/zgody" style="font-size:.85rem">Moje konto</a>@else<a href="/logowanie" class="btn small accent">Zaloguj</a>@endif</div>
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
    <a href="/" class="{{ request()->is('/') ? 'active' : '' }}">Start</a>
    @if ($f('vouchers.online'))<a href="/sklep" class="{{ request()->is('sklep*') ? 'active' : '' }}">Sklep</a>@endif
    @if ($f('rewards'))<a href="/karta" class="{{ request()->is('karta') ? 'active' : '' }}">Karta</a><a href="/nagrody" class="{{ request()->is('nagrody*') ? 'active' : '' }}">Nagrody</a>@endif
    @if ($f('vouchers'))<a href="/vouchery" class="{{ request()->is('vouchery') ? 'active' : '' }}">Vouchery</a>@endif
    @if ($f('bookings'))<a href="/rezerwacje" class="{{ request()->is('rezerwacje') ? 'active' : '' }}">Rezerwuj</a>@endif
</nav>
<script>window.OVYLY = { vapid: @json(config('ovyly.vapid.public')), loggedIn: {{ $me ? 'true' : 'false' }} };</script>
<script src="/js/app.js?v=1"></script>
@endsection
