@extends('layouts.tenant')
@section('title', 'Start')
@php use App\Support\Money; $c = app('tenant'); $me = auth('customer')->user(); @endphp
@section('content')
<div class="hello"><small>{{ $me ? 'Witaj ponownie' : 'Witaj w' }}</small><strong>{{ $me && $me->name ? $me->name : $c->displayName() }}</strong></div>

<div class="loyalty-card">
    @if ($m)
        <small>{{ $c->setting('loyalty.program_name', 'Twój program') }}</small>
        <div class="amount-big" style="margin:6px 0 2px">{{ $m->points_balance }} pkt</div>
        <small>{{ $m->stamps_balance }} pieczątek · {{ $m->visits_count }} wizyt</small>
        <div class="row" style="margin-top:16px"><a class="btn accent" href="/karta"><x-icon name="qr-code" size="18" />Pokaż kartę</a><a class="btn ghost" style="background:transparent;color:#fff;border-color:rgba(255,255,255,.3)" href="/nagrody">Nagrody</a></div>
    @else
        <div style="font-size:1.35rem;font-weight:800;line-height:1.25;max-width:22ch">{{ $c->brand('tagline', 'Zbieraj punkty przy każdej wizycie') }}</div>
        @if ($f('rewards'))
            <p style="margin:8px 0 16px;color:#C9DAD4">Dołącz w 30 sekund — bez hasła, wystarczy numer telefonu.</p>
            <a class="btn accent" href="/logowanie"><x-icon name="sparkles" size="18" />Dołącz do programu</a>
        @endif
    @endif
</div>

<div class="chip-row" style="margin:16px 0 4px">
    @if ($f('vouchers.online'))<a class="chip" href="/sklep"><x-icon name="gift" size="16" />Kup voucher</a>@endif
    @if ($f('rewards.missions') && $m)<a class="chip" href="/misje"><x-icon name="target" size="16" />Misje</a>@endif
    @if ($f('bookings'))<a class="chip" href="/rezerwacje"><x-icon name="calendar-days" size="16" />Zarezerwuj stolik</a>@endif
    <a class="chip" href="/lokale"><x-icon name="map-pin" size="16" />Nasze lokale</a>
</div>
<div id="installHint" class="list-card" hidden><span class="ico"><x-icon name="smartphone" size="22" /></span><span class="body"><strong>Dodaj aplikację do ekranu telefonu</strong><small>iPhone: Udostępnij → „Do ekranu początkowego”. Android: menu → „Zainstaluj aplikację”.</small></span></div>
@if ($c->setting('enterprise_app.app_store_url') || $c->setting('enterprise_app.play_url'))
<div class="list-card"><span class="ico"><x-icon name="smartphone" size="22" /></span><span class="body"><strong>Pobierz aplikację {{ $c->displayName() }}</strong></span>
<span class="row">@if ($c->setting('enterprise_app.app_store_url'))<a class="btn small" href="{{ $c->setting('enterprise_app.app_store_url') }}">App Store</a>@endif @if ($c->setting('enterprise_app.play_url'))<a class="btn small" href="{{ $c->setting('enterprise_app.play_url') }}">Google Play</a>@endif</span></div>
@endif

@if ($templates->isNotEmpty())
<h2>Podaruj komuś chwilę przyjemności</h2>
@foreach ($templates as $t)
<a class="list-card" href="/sklep#t{{ $t->id }}"><span class="ico"><x-icon name="gift" size="22" /></span><span class="body"><strong>{{ $t->name }}</strong><small>{{ $t->description ?: 'Voucher podarunkowy wysyłany e-mailem' }}</small></span><strong>{{ $t->face_value ? Money::format((int) $t->face_value) : 'od '.Money::format((int) ($t->min_amount ?? 5000)) }}</strong></a>
@endforeach
@endif

@if ($f('vouchers'))
<div class="card" style="margin-top:14px"><h3>Masz voucher z e-maila lub papierowy?</h3><p class="muted" style="margin-top:-4px">Dodaj go do konta, a zawsze będziesz mieć go w telefonie.</p>
<form method="post" action="/vouchery/przypisz" class="row">@csrf<input name="code" placeholder="Wpisz kod vouchera" required style="flex:1;min-width:180px"><button class="btn">Dodaj</button></form></div>
@endif

<h2>Odwiedź nas</h2>
@foreach ($locations as $l)
<div class="list-card"><span class="ico"><x-icon name="map-pin" size="22" /></span><span class="body"><strong>{{ $l->name }}</strong><small>{{ $l->address }} {{ $l->city }}</small></span>
@if ($f('reviews') && $l->googleReviewUrl())<a class="btn small ghost" href="/opinia/lokal/{{ $l->id }}?c=pwa"><x-icon name="star" size="14" />Oceń</a>@endif</div>
@endforeach
@endsection
