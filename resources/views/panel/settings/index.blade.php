@extends('layouts.panel')
@section('title', 'Ustawienia')
@section('content')
<h1>Marka i ustawienia</h1>
<p>Sklep i aplikacja PWA gości: <a href="{{ $shopUrl }}" target="_blank">{{ $shopUrl }}</a></p>
<form method="post" action="/ustawienia" enctype="multipart/form-data" class="grid grid-2">@csrf
<div class="card">
    <h3>Marka (white-label)</h3>
    <x-field name="name" label="Nazwa firmy" :value="$company->name" required />
    <x-field name="app_name" label="Nazwa w aplikacji" :value="$company->brand('app_name')" />
    <x-field name="short_name" label="Krótka nazwa (ikona na ekranie)" :value="$company->brand('short_name')" />
    <x-field name="tagline" label="Hasło" :value="$company->brand('tagline')" />
    <div class="grid grid-2">
        <x-field name="primary_color" label="Kolor główny" type="color" :value="$company->brand('primary_color', '#14232B')" />
        <x-field name="accent_color" label="Kolor akcentu" type="color" :value="$company->brand('accent_color', '#45D6AF')" />
    </div>
    <x-field name="logo" label="Logo" type="file" attrs='accept="image/*"' />
    <x-field name="icon" label="Ikona aplikacji (kwadrat 512×512 PNG)" type="file" attrs='accept="image/png"' />
    <x-field name="in_oryvo_app" label="Obecność także we wspólnej aplikacji ORYVO App" type="checkbox" :value="$company->in_oryvo_app" hint="Gdy wyłączone, sieć działa wyłącznie w swojej aplikacji indywidualnej." />
</div>
<div class="card">
    <h3>Operacje i komunikacja</h3>
    <x-field name="contact_email" label="E-mail sieci (Reply-To wiadomości)" type="email" :value="$company->contact_email" />
    <x-field name="sms_sender" label="Nadawca SMS (max 11 znaków)" :value="$company->setting('sms_sender')" />
    <x-field name="pos_payment_name" label="Nazwa formy płatności w POS" :value="$company->setting('pos_payment_name', 'Voucher')" hint="Wyświetlana na zielonym banerze MPV, np. „Bon Grupa”." />
    <x-field name="receipt_regex" label="Format numeru rachunku POS (regex)" :value="$company->setting('receipt_regex')" hint="Domyślnie 3–30 znaków alfanumerycznych. Atrapy 0000/1111/1234 są zawsze blokowane." />
    <x-field name="shop_terms" label="Regulamin sprzedaży voucherów (sklep WWW)" type="textarea" :value="$company->setting('shop_terms')" />
</div>
<div><button class="btn">Zapisz</button></div>
</form>
<div class="card" style="margin-top:16px"><h3>Kody QR na stoliki / ladę</h3>
<p class="muted">Skan otwiera aplikację ORYVO od razu w kontekście Twojej sieci (deep link) albo — bez instalacji — Twoją aplikację w przeglądarce.</p>
<div class="grid grid-4">@foreach ($venueQr as $q)<div style="text-align:center"><div style="width:140px;margin:0 auto">{!! $q['svg'] !!}</div><strong>{{ $q['name'] }}</strong><br><small class="muted">{{ $q['url'] }}</small></div>@endforeach</div></div>
@endsection
