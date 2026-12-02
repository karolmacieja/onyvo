@extends('layouts.base', ['titleSuffix' => 'Skaner OVYLY'])
@push('head')<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#14232B">@endpush
@section('body')
<header class="app-header">
    <a href="/" class="brand-name">OVYLY<span style="color:var(--mint)">.</span> <small style="font-weight:500;opacity:.7">Skaner</small></a>
    @isset($device)<div style="text-align:right;font-size:.82rem">{{ $device->location->name }}@isset($staffRole)<br>{{ $staffRole->staffMember->name }} · {{ $staffRole->isManager() ? 'Manager' : 'Kelner' }}@endisset</div>@endisset
</header>
<div class="scanner">
    <x-flash />
    @yield('content')
</div>
@isset($staffRole)
<nav class="app-nav">
    <a href="/" class="{{ request()->is('/') ? 'active' : '' }}"><x-icon name="house" size="22" />Menu</a>
    <a href="/skanuj" class="{{ request()->is('skanuj') ? 'active' : '' }}"><x-icon name="scan-line" size="22" />Skanuj</a>
    <a href="/historia" class="{{ request()->is('historia') ? 'active' : '' }}"><x-icon name="history" size="22" />Historia</a>
    <a href="/zmiana" class="{{ request()->is('zmiana') ? 'active' : '' }}"><x-icon name="receipt-text" size="22" />Zmiana</a>
    <form method="post" action="/wyloguj" style="display:contents">@csrf<button><x-icon name="log-out" size="22" />Wyloguj</button></form>
</nav>
@endisset
<script src="/js/scanner.js?v=1"></script>
@endsection
