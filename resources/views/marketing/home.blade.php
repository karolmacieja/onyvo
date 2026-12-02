@extends('layouts.marketing')
@section('title', 'Customer Experience & Business Platform')
@php use App\Support\Money; @endphp
@section('hero')
<section class="hero"><div class="container">
    <h1>Goście wracają częściej. Vouchery sprzedają się same.</h1>
    <p>OVYLY to jedna aplikacja dla Twoich lokali: vouchery podarunkowe, program lojalnościowy, opinie w Google i rezerwacje. Dla gości — prosto w telefonie. Dla Ciebie — porządek w rozliczeniach.</p>
    <div class="row"><a class="btn accent big" href="/demo">Umów prezentację</a><a class="btn big ghost" style="color:#fff;background:rgba(255,255,255,.06);border-color:#3A5260" href="/cennik">Zobacz pakiety</a></div>
    <p style="margin-top:24px;color:#7FA095">Każda wizyta buduje wartość.</p>
</div></section>
@endsection
@section('content')
<section class="section" id="moduly">
<h2>Wszystko, czego potrzebuje Twoja sieć</h2><p class="muted" style="margin-top:-6px">Dla restauracji, kawiarni, hoteli, barberów, salonów beauty i studiów fitness.</p>
<div class="grid grid-3">
    <div class="card feature"><div class="ico"><x-icon name="ticket" size="24" /></div><h3>Vouchery podarunkowe</h3><p class="muted" style="margin:0">Sklep WWW z własną bramką płatności, vouchery papierowe aktywowane przy kasie, sprzedaż w lokalu i piękne wzory graficzne.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="heart" size="24" /></div><h3>Program lojalnościowy</h3><p class="muted" style="margin:0">Punkty, pieczątki, nagrody, misje i konkursy. Goście mają kartę w telefonie i w Apple / Google Wallet.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="tablet-smartphone" size="24" /></div><h3>Prosta obsługa na sali</h3><p class="muted" style="margin:0">Tablet przy barze, PIN kelnera i jasne podpowiedzi, co nabić na kasie. Bez szkoleń z księgowości.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="scale" size="24" /></div><h3>Rozliczenia bez arkuszy</h3><p class="muted" style="margin:0">Każdy grosz zapisany w księdze. Rozliczenia między lokalami i spółkami wyliczają się same.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="star" size="24" /></div><h3>Więcej opinii w Google</h3><p class="muted" style="margin:0">Zaproszenia do opinii po wizycie i kod QR na paragonie — zgodnie z zasadami Google.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="smartphone" size="24" /></div><h3>Aplikacja z Twoim logo</h3><p class="muted" style="margin:0">Każda sieć ma własną aplikację pod swoim adresem. Gość instaluje ją jednym kliknięciem.</p></div>
</div>
</section>
@if ($plans->isNotEmpty())
<section class="section"><h2>Pakiety</h2><div class="grid grid-3">
@foreach ($plans->where('is_custom', false)->take(3) as $p)<div class="plan"><h3>{{ $p->name }}</h3><div class="price">{{ Money::format((int) $p->base_fee) }}<small class="muted">/mies. netto</small></div><p class="muted">{{ $p->description }}</p></div>@endforeach
</div><p><a href="/cennik">Pełny cennik i kompozytor własnego pakietu →</a></p></section>
@endif
@endsection
