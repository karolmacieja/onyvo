@extends('layouts.panel')
@section('title', 'Bramki płatnicze')
@section('content')
<h1>Bramki płatnicze sklepu WWW</h1>
<p class="muted">Każda sieć podpina <strong>własną</strong> bramkę (Przelewy24, Tpay, PayU, Stripe). Wpłaty trafiają bezpośrednio na konto wybranej spółki — operator OVYLY nie pośredniczy w przepływie środków (brak ryzyka PSD2/KNF).</p>
<div class="card table-wrap"><table class="t"><thead><tr><th>Dostawca</th><th>Spółka</th><th>Tryb</th><th>Status</th><th>Adres powiadomień (webhook)</th></tr></thead><tbody>
@forelse ($gateways as $g)<tr><td>{{ $providers[$g->provider] ?? $g->provider }}</td><td>{{ $g->legalEntity->name }}</td><td>{{ $g->sandbox ? 'testowy' : 'produkcyjny' }}</td><td>{!! $g->active ? '<span class="badge ok">aktywna</span>' : '<span class="badge">nieaktywna</span>' !!}</td><td class="mono"><small>{{ $webhookBase.$g->id }}</small></td></tr>
@empty <tr><td colspan="5" class="muted">Brak bramki — sklep WWW nie przyjmie zamówień.</td></tr> @endforelse</tbody></table></div>
<form method="post" action="/bramki" class="card" style="max-width:760px">@csrf<h3>Podłącz bramkę</h3>
    <div class="grid grid-2">
        <x-field name="provider" label="Dostawca" type="select" :options="$providers" required />
        <x-field name="legal_entity_id" label="Spółka przyjmująca wpłaty" type="select" :options="$entities" required />
    </div>
    <x-field name="sandbox" label="Tryb testowy (sandbox)" type="checkbox" :value="true" />
    <fieldset><legend>Stripe</legend><div class="grid grid-2"><x-field name="secret_key" label="Secret key" /><x-field name="webhook_secret" label="Webhook signing secret" /></div></fieldset>
    <fieldset><legend>Przelewy24</legend><div class="grid grid-2"><x-field name="merchant_id" label="ID sprzedawcy" /><x-field name="pos_id" label="ID punktu (POS)" /><x-field name="crc" label="Klucz CRC" /><x-field name="api_key" label="Klucz API (raportów)" /></div></fieldset>
    <fieldset><legend>Tpay</legend><div class="grid grid-2"><x-field name="client_id" label="Client ID (Open API)" /><x-field name="client_secret" label="Client secret" type="password" /><x-field name="tpay_merchant_id" label="ID sprzedawcy Tpay" /><x-field name="security_code" label="Kod bezpieczeństwa (powiadomienia)" type="password" /></div>
        <p class="muted">W panelu Tpay ustaw adres powiadomień na adres webhooka z tabeli powyżej (pojawi się po zapisaniu).</p></fieldset>
    <fieldset><legend>PayU</legend><div class="grid grid-2"><x-field name="payu_pos_id" label="Id punktu płatności (pos_id)" /><x-field name="payu_client_id" label="client_id (OAuth)" /><x-field name="payu_client_secret" label="client_secret" type="password" /><x-field name="second_key" label="Drugi klucz (MD5)" type="password" /></div></fieldset>
    <button class="btn">Zapisz i aktywuj</button>
</form>
@endsection
