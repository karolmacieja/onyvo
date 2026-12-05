@extends('layouts.marketing')
@section('title', 'Customer Experience & Business Platform')
@php
    use App\Support\Money;
    // The nine platform modules, always shown under their product names (see the brand book).
    $modules = [
        ['Vouchers', 'ticket', 'Bony podarunkowe', 'Sklep online z płatnością, blankiety papierowe aktywowane przy kasie, sprzedaż w lokalu i własne wzory graficzne.', ['Sklep WWW', 'Wzory PDF', 'Rozliczenia sieci']],
        ['Rewards', 'award', 'Program lojalnościowy', 'Punkty, pieczątki, nagrody, misje i konkursy. Karta gościa w telefonie oraz w Apple i Google Wallet.', ['Punkty i pieczątki', 'Misje', 'Konkursy']],
        ['Reviews', 'star', 'Opinie w Google', 'Zaproszenie do opinii po wizycie i kod QR na paragonie, zgodnie z zasadami Google. Wyniki per lokal.', ['Zaproszenia', 'QR na stoliku', 'Ranking lokali']],
        ['Bookings', 'calendar-days', 'Rezerwacje', 'Stoliki, wizyty i usługi z potwierdzeniem i przypomnieniem SMS. Gość rezerwuje w aplikacji lokalu.', ['Grafik', 'Przypomnienia', 'Nieobecności']],
        ['CRM', 'users', 'Baza gości', 'Pełna historia każdego gościa: wizyty, zakupy, nagrody i zgody, osobno dla każdej firmy w sieci.', ['Profil gościa', 'Segmenty', 'Zgody RODO']],
        ['Marketing', 'megaphone', 'Kampanie i automaty', 'SMS, e-mail i push do wybranych segmentów oraz automaty: urodziny, powrót po przerwie, podziękowanie.', ['Kampanie', 'Automatyzacje', 'Push']],
        ['Analytics', 'chart', 'Raporty i KPI', 'Sprzedaż, realizacje, powracający goście i wyniki zmian. Eksport do PDF i Excela, raporty wysyłane mailem.', ['Pulpit KPI', 'Raporty', 'Eksport']],
        ['Payments', 'credit-card', 'Płatności online', 'Twoja własna bramka: Przelewy24, Tpay, PayU lub Stripe. Pieniądze trafiają prosto na Twoje konto.', ['P24', 'Tpay', 'PayU', 'Stripe']],
        ['Integrations', 'plug', 'Integracje', 'Otwarte API, aplikacja z Twoim logo, tablet przy kasie i gotowość na integracje z systemami POS.', ['API', 'Aplikacja', 'Skaner']],
    ];
@endphp
@section('hero')
<section class="hero"><div class="container">
    <p class="hero-tag">Every interaction creates value.</p>
    <h1>Jedna platforma do relacji z gośćmi w całej sieci lokali.</h1>
    <p>Vouchers, Rewards, Reviews, Bookings, CRM, Marketing, Analytics, Payments i Integrations: włączasz tylko te moduły, których potrzebujesz. Goście mają wszystko w jednej aplikacji, a Ty widzisz całość w jednym panelu.</p>
    <div class="row"><a class="btn accent big" href="/demo">Umów prezentację</a><a class="btn big ghost" style="color:#fff;background:rgba(255,255,255,.06);border-color:#3A5260" href="#moduly">Poznaj moduły</a></div>
    <div class="hero-modules">
        @foreach ($modules as [$name, $icon])<a href="#m-{{ strtolower($name) }}"><x-icon :name="$icon" size="16" /> {{ $name }}</a>@endforeach
    </div>
</div></section>
@endsection
@section('content')
<section class="section" id="moduly">
<h2>Moduły OVYLY</h2>
<p class="muted" style="margin-top:-6px">Dla restauracji, kawiarni, hoteli, barberów, salonów beauty i studiów fitness. Każdy moduł działa samodzielnie i współpracuje z pozostałymi.</p>
<div class="grid grid-3">
    @foreach ($modules as [$name, $icon, $sub, $desc, $tags])
    <div class="card feature module" id="m-{{ strtolower($name) }}">
        <div class="module-head"><div class="ico"><x-icon :name="$icon" size="24" /></div><div><h3>{{ $name }}</h3><span class="muted">{{ $sub }}</span></div></div>
        <p class="muted" style="margin:0">{{ $desc }}</p>
        <div class="module-tags">@foreach ($tags as $tag)<span>{{ $tag }}</span>@endforeach</div>
    </div>
    @endforeach
</div>
<div class="card feature module" id="m-staff" style="margin-top:16px">
    <div class="module-head"><div class="ico"><x-icon name="id-card" size="24" /></div><div><h3>Staff <span class="badge">dodatek</span></h3><span class="muted">Karty pracownicze</span></div></div>
    <p class="muted" style="margin:0">Imienna karta pracownika w telefonie. W dniu pracy posiłek pracowniczy do ustalonej kwoty, poza pracą rabat pracowniczy z miesięcznym limitem. Grafik, raport do rozliczeń płacowych.</p>
    <div class="module-tags"><span>Posiłki pracownicze</span><span>Rabaty</span><span>Grafik</span></div>
</div>
</section>
<section class="section">
<h2>Jak to działa razem</h2>
<div class="grid grid-3">
    <div class="card feature"><div class="ico"><x-icon name="smartphone" size="24" /></div><h3>Gość</h3><p class="muted" style="margin:0">Jedna aplikacja z Twoim logo: karta lojalnościowa, vouchery, nagrody, rezerwacje i opinie. Instalacja jednym kliknięciem.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="tablet-smartphone" size="24" /></div><h3>Obsługa</h3><p class="muted" style="margin:0">Tablet przy barze i PIN kelnera. Jeden skan obsługuje kartę, voucher i nagrodę, z podpowiedzią, co nabić na kasie.</p></div>
    <div class="card feature"><div class="ico"><x-icon name="layout-dashboard" size="24" /></div><h3>Właściciel</h3><p class="muted" style="margin:0">Jeden panel dla wszystkich lokali i spółek: wyniki, goście, kampanie i rozliczenia między lokalami bez arkuszy.</p></div>
</div>
</section>
@if ($plans->isNotEmpty())
<section class="section"><h2>Pakiety</h2><div class="grid grid-3">
@foreach ($plans->where('is_custom', false)->take(3) as $p)<div class="plan"><h3>{{ $p->name }}</h3><div class="price">{{ Money::format((int) $p->base_fee) }}<small class="muted">/mies. netto</small></div><p class="muted">{{ $p->description }}</p></div>@endforeach
</div><p><a href="/cennik">Pełny cennik i kompozytor własnego pakietu →</a></p></section>
@endif
@endsection
