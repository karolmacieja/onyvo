@extends('layouts.marketing')
@section('title', 'Regulamin')
@php $o = config('oryvo.owner'); @endphp
@section('content')
<section class="section" style="max-width:820px">
<h1>Regulamin platformy ORYVO</h1>
<p><em>Wersja robocza — do weryfikacji prawnej.</em></p>
<p>Usługodawca: {{ $o['name'] }}, {{ $o['address'] }}. Autor systemu: {{ $o['author'] }}.</p>
<p>Platforma ORYVO świadczy usługi SaaS dla przedsiębiorców (moduły: Vouchers, Rewards, Reviews, Bookings, CRM, Marketing, Analytics, Payments, Integrations) oraz udostępnia klientom końcowym aplikacje do korzystania z programów lojalnościowych i voucherów poszczególnych firm. Sprzedawcą voucherów i organizatorem programu lojalnościowego jest każdorazowo dana firma; płatności trafiają bezpośrednio na jej rachunek.</p>
</section>
@endsection
