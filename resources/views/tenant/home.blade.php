@extends('layouts.tenant')
@section('title', 'Start')
@php use App\Support\Money; $c = app('tenant'); @endphp
@section('content')
<div class="loyalty-card">
    <h1 style="margin-bottom:4px">{{ $c->displayName() }}</h1>
    <p style="margin:0;color:#D5E5DE">{{ $c->brand('tagline', 'Every interaction creates value.') }}</p>
    @if ($m)
        <div class="amount-big" style="margin-top:10px">{{ $m->points_balance }} pkt</div>
        <a class="btn accent" href="/karta">Pokaż kartę przy kasie</a>
    @elseif ($f('rewards'))
        <p style="margin-top:12px">Dołącz do programu i zbieraj punkty przy każdej wizycie.</p>
        <a class="btn accent" href="/logowanie">Dołącz w 30 sekund</a>
    @endif
</div>
@if ($c->setting('enterprise_app.app_store_url') || $c->setting('enterprise_app.play_url'))
<div class="card spread"><span><strong>Pobierz aplikację {{ $c->displayName() }}</strong></span><span class="row">@if ($c->setting('enterprise_app.app_store_url'))<a class="btn small" href="{{ $c->setting('enterprise_app.app_store_url') }}">App Store</a>@endif @if ($c->setting('enterprise_app.play_url'))<a class="btn small" href="{{ $c->setting('enterprise_app.play_url') }}">Google Play</a>@endif</span></div>
@endif
<div id="installHint" class="card" hidden><strong>Dodaj aplikację do ekranu początkowego</strong><p class="muted" style="margin:4px 0 0">iPhone: Udostępnij → „Do ekranu początkowego”. Android: menu ⋮ → „Zainstaluj aplikację”.</p></div>
@if ($templates->isNotEmpty())
<h2>Vouchery podarunkowe</h2>
<div class="grid grid-3">@foreach ($templates as $t)<a class="card" href="/sklep#t{{ $t->id }}" style="text-decoration:none"><strong>{{ $t->name }}</strong><div class="muted">{{ $t->face_value ? Money::format((int) $t->face_value) : 'dowolna kwota' }}</div></a>@endforeach</div>
<a class="btn block" href="/sklep">Kup voucher</a>
@endif
@if ($f('vouchers'))
<div class="card"><h3>Masz voucher papierowy lub z e-maila?</h3><p class="muted">Dodaj go do swojego konta, aby mieć go zawsze w telefonie.</p>
<form method="post" action="/vouchery/przypisz" class="row">@csrf<input name="code" placeholder="Kod vouchera" required style="max-width:240px"><button class="btn">Przypisz do mojego konta</button></form></div>
@endif
<h2>Nasze lokale</h2>
@foreach ($locations as $l)
<div class="card spread"><div><strong>{{ $l->name }}</strong><div class="muted">{{ $l->address }} {{ $l->city }}</div></div>
@if ($f('reviews') && $l->googleReviewUrl())<a class="btn small ghost" href="/opinia/lokal/{{ $l->id }}?c=pwa">★ Oceń nas w Google</a>@endif</div>
@endforeach
@endsection
