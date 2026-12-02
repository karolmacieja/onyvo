@extends('layouts.base', ['titleSuffix' => 'Skaner OVYLY'])
@push('head')<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#14232B">@endpush
@section('body')
<header class="app-header">
    <a href="/"><strong>OVYLY<span style="color:var(--mint)">.</span></strong> <small>Skaner</small></a>
    @isset($device)<div style="text-align:right;font-size:.82rem">{{ $device->location->name }}@isset($staffRole)<br>{{ $staffRole->staffMember->name }} · {{ $staffRole->isManager() ? 'Manager' : 'Kelner' }}@endisset</div>@endisset
</header>
<div class="scanner">
    <x-flash />
    @yield('content')
</div>
@isset($staffRole)
<nav class="app-nav">
    <a href="/">Menu</a><a href="/skanuj">Skanuj</a><a href="/historia">Historia</a><a href="/zmiana">Zmiana</a>
    <form method="post" action="/wyloguj" style="display:inline">@csrf<button style="background:none;border:none;color:var(--muted);font-size:.75rem;padding:4px 8px">Wyloguj</button></form>
</nav>
@endisset
<script src="/js/scanner.js?v=1"></script>
@endsection
