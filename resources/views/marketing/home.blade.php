@extends('layouts.marketing')
@section('title', 'Customer Experience & Business Platform')
@php use App\Support\Money; @endphp
@section('hero')
<section class="hero"><div class="container">
    <h1>Vouchery, lojalność i opinie dla sieci lokali — w jednej platformie.</h1>
    <p>ORYVO łączy przedsiębiorców z klientami: sprzedaż i realizacja voucherów (online, papierowych i w lokalu) z kontrolą kodów, program lojalnościowy z aplikacją PWA i Apple/Google Wallet, opinie w Google oraz automatyczny clearing między lokalami i spółkami.</p>
    <div class="row"><a class="btn accent big" href="/demo">Umów prezentację</a><a class="btn big ghost" style="color:#fff;border-color:#3A5260" href="/cennik">Zobacz pakiety</a></div>
    <p style="margin-top:24px;color:#7FA095">Every interaction creates value.</p>
</div></section>
@endsection
@section('content')
<section class="section" id="moduly">
<h2>Dla restauracji, kawiarni, hoteli, barberów, salonów beauty i studiów fitness</h2>
<div class="grid grid-3">
    <div class="card"><h3>Vouchers</h3><p>Sklep WWW z własną bramką płatniczą, blankiety papierowe aktywowane przy kasie, sprzedaż cyfrowa w lokalu, kreator wzorów graficznych, MPV / SPV / konkursowe, migracja starych bonów.</p></div>
    <div class="card"><h3>Księga i clearing</h3><p>Nieusuwalna księga operacji w groszach, idempotencja, dwupoziomowy clearing (między NIP-ami i między lokalami), raporty kasowe zmiany, zobowiązania i breakage.</p></div>
    <div class="card"><h3>Skaner kelnerski</h3><p>Tablet lub telefon sparowany z lokalem, PIN-y personelu, kolorowe podpowiedzi fiskalne, obowiązkowy numer rachunku POS, storno z kontrolą czasu i managera.</p></div>
    <div class="card"><h3>Rewards</h3><p>Punkty i pieczątki, katalog nagród z wyborem lokali, misje, konkursy, ręczne nagrody z audytem, dynamiczne kody QR 60 s, karty fizyczne.</p></div>
    <div class="card"><h3>Aplikacja dla gości</h3><p>Własna PWA każdej sieci na jej subdomenie lub domenie, Apple / Google Wallet, Web Push. Jedno konto klienta, osobne zgody RODO dla każdej firmy.</p></div>
    <div class="card"><h3>Reviews</h3><p>Zaproszenia do opinii w Google po wizycie, QR na wydruku, statystyki kliknięć per lokal i zmiana — zgodnie z zasadami Google, bez „review gatingu”.</p></div>
</div>
</section>
@if ($plans->isNotEmpty())
<section class="section"><h2>Pakiety</h2><div class="grid grid-3">
@foreach ($plans->where('is_custom', false)->take(3) as $p)<div class="plan"><h3>{{ $p->name }}</h3><div class="price">{{ Money::format((int) $p->base_fee) }}<small class="muted">/mies. netto</small></div><p class="muted">{{ $p->description }}</p></div>@endforeach
</div><p><a href="/cennik">Pełny cennik i kompozytor własnego pakietu →</a></p></section>
@endif
@endsection
