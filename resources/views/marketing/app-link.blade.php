@extends('layouts.base', ['titleSuffix' => $company->displayName()])
@section('title', $company->displayName())
@php $primary = $company->brand('primary_color', '#14232B'); @endphp
@section('body')
<div style="min-height:100vh;background:{{ $primary }};display:flex;align-items:center;justify-content:center;padding:16px">
<div class="card" style="max-width:420px;width:100%;text-align:center">
    <h1>{{ $company->displayName() }}</h1>
    <p class="muted">{{ $company->brand('tagline', 'Karta lojalnościowa, vouchery i nagrody w telefonie.') }}</p>
    @if ($dedicated['ios'] || $dedicated['android'])
        <p><strong>Aplikacja {{ $company->displayName() }}</strong></p>
        <div class="row" style="justify-content:center">@if ($dedicated['ios'])<a class="btn" href="{{ $dedicated['ios'] }}">App Store</a>@endif @if ($dedicated['android'])<a class="btn" href="{{ $dedicated['android'] }}">Google Play</a>@endif</div>
    @endif
    @if ($company->in_oryvo_app)
        <a class="btn accent big block" style="margin-top:12px" href="{{ $deepLink }}" id="openApp">Otwórz w aplikacji ORYVO</a>
        <div class="row" style="justify-content:center;margin-top:8px">@if ($stores['ios'])<a class="btn small ghost" href="{{ $stores['ios'] }}">Pobierz z App Store</a>@endif @if ($stores['android'])<a class="btn small ghost" href="{{ $stores['android'] }}">Pobierz z Google Play</a>@endif</div>
    @endif
    <a class="btn ghost block" style="margin-top:12px" href="{{ $pwa }}">Kontynuuj w przeglądarce (bez instalacji)</a>
</div></div>
@endsection
