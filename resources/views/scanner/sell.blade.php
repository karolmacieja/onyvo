@extends('layouts.scanner')
@section('title', 'Sprzedaż vouchera')
@php use App\Support\Money; $default = $designs->firstWhere('is_default', true); @endphp
@section('content')
<h1>Sprzedaj voucher cyfrowy</h1>
<div id="saleBanners">
    <div data-mode="MPV"><x-banner :b="$banners['MPV']" /></div>
    @foreach ($templates->where('tax_mode.value', 'SPV') as $t)<div data-template="{{ $t->id }}" hidden><x-banner :b="$banners['SPV']($t->vat_rate)" /></div>@endforeach
</div>
<form method="post" action="/sprzedaz" class="card" id="sellForm">@csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <label>Rodzaj vouchera</label>
    <select name="template_id" required>
        @foreach ($templates as $t)<option value="{{ $t->id }}" data-mode="{{ $t->tax_mode->value }}" data-open="{{ $t->face_value ? 0 : 1 }}">{{ $t->name }} — {{ $t->face_value ? Money::format((int) $t->face_value) : 'kwota dowolna' }} ({{ $t->tax_mode->value }})</option>@endforeach
    </select>
    <div class="field" id="amountField"><label>Kwota (zł)</label><input name="amount" inputmode="decimal"></div>
    <label>Wzór graficzny</label>
    <select name="design_id">@foreach ($designs as $d)<option value="{{ $d->id }}" @selected($default?->id === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <h3>Wysyłka</h3>
    <x-field name="recipient_email" label="E-mail odbiorcy" type="email" />
    <x-field name="recipient_phone" label="lub telefon (SMS)" type="tel" />
    <details><summary>Dedykacja, imię, data wysyłki</summary>
        <x-field name="recipient_name" label="Imię odbiorcy" />
        <x-field name="dedication" label="Dedykacja" type="textarea" />
        <x-field name="send_at" label="Wyślij dnia (puste = teraz)" type="datetime-local" />
    </details>
    <h3>Płatność</h3>
    <div class="row">
        <label class="check"><input type="radio" name="payment_method" value="CASH" required> Gotówka</label>
        <label class="check"><input type="radio" name="payment_method" value="CARD"> Terminal</label>
    </div>
    <div class="field" id="receiptField" hidden><label>Numer paragonu / faktury z kasy (SPV)</label><input name="pos_receipt_number"></div>
    <details><summary>Nabywca: e-mail potwierdzenia, NIP (nota)</summary>
        <x-field name="purchaser_email" label="E-mail kupującego" type="email" />
        <x-field name="purchaser_nip" label="NIP (nota księgowa)" />
        <x-field name="purchaser_company" label="Nazwa firmy" />
    </details>
    <details><summary>Opcjonalnie: przypisz do konta klienta</summary>
        <x-field name="assign_to" label="Telefon, e-mail lub kod karty klienta" hint="Pomiń, aby wydać voucher na okaziciela." />
    </details>
    <button class="btn big block accent" style="margin-top:12px">Sprzedaj</button>
</form>
@endsection
