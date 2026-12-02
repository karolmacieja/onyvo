@extends('layouts.tenant')
@section('title', 'Sklep z voucherami')
@php use App\Support\Money; $default = $designs->firstWhere('is_default', true) ?? $designs->first(); @endphp
@section('content')
<h1>Kup voucher</h1>
@if (! $gateway)<div class="flash error">Sklep jest chwilowo nieczynny (brak skonfigurowanej płatności).</div>@endif
<form method="post" action="/sklep/zamow" class="stack" id="shopForm">@csrf
<div class="card">
    <label>Wybierz voucher</label>
    @foreach ($templates as $t)
        <label class="check" id="t{{ $t->id }}" style="border:1px solid var(--border);border-radius:10px;padding:10px;margin-bottom:8px">
            <input type="radio" name="template_id" value="{{ $t->id }}" data-open="{{ $t->face_value ? 0 : 1 }}" data-options="{{ json_encode(array_map(fn ($a) => Money::decimal($a), $t->amount_options ?? [])) }}" required @checked($loop->first)>
            <span><strong>{{ $t->name }}</strong> — {{ $t->face_value ? Money::format((int) $t->priceFor((int) $t->face_value)) : 'kwota do wyboru' }}<br>
            <small class="muted">{{ $t->description }} @if ($t->location_scope === 'SELECTED_LOCATIONS')· ważny w: {{ $t->locations->pluck('name')->implode(', ') }}@endif · ważność {{ $t->validity_days }} dni @if ($t->exclusions_text)· {{ $t->exclusions_text }}@endif</small></span>
        </label>
    @endforeach
    <div class="field" id="shopAmount" hidden><label>Kwota (zł)</label><input name="amount" inputmode="decimal" list="amountOptions"><datalist id="amountOptions"></datalist></div>
</div>
@if ($designs->isNotEmpty())
<div class="card">
    <label>Wzór graficzny</label>
    <select name="design_id" id="designSelect">@foreach ($designs as $d)<option value="{{ $d->id }}" @selected($default?->id === $d->id)>{{ $d->name }}</option>@endforeach</select>
    <div class="preview-wrap" style="margin-top:10px;overflow:auto"><div id="designPreview" style="transform-origin:top left"></div></div>
</div>
@endif
<div class="card">
    <h3>Dla kogo?</h3>
    <x-field name="recipient_name" label="Imię obdarowanego (opcjonalnie)" />
    <x-field name="recipient_email" label="E-mail odbiorcy (puste = na Twój e-mail)" type="email" />
    <x-field name="recipient_phone" label="Telefon odbiorcy (SMS, opcjonalnie)" type="tel" />
    <x-field name="dedication" label="Dedykacja" type="textarea" />
    <x-field name="send_at" label="Wyślij w wybranym dniu (opcjonalnie)" type="datetime-local" />
    @auth('customer')<x-field name="for_me" label="Dodaj voucher do mojego konta" type="checkbox" />@endauth
</div>
<div class="card">
    <h3>Twoje dane</h3>
    <x-field name="buyer_email" label="Twój e-mail (potwierdzenie)" type="email" :value="auth('customer')->user()?->email" required />
    <x-field name="buyer_name" label="Imię i nazwisko" />
    <details><summary>Kupuję na firmę (nota księgowa / faktura)</summary><x-field name="buyer_company" label="Nazwa firmy" /><x-field name="buyer_nip" label="NIP" /></details>
    <x-field name="quantity" label="Liczba voucherów" type="number" value="1" />
    <label class="check"><input type="checkbox" name="terms" value="1" required> <span>Akceptuję <a href="/regulamin" target="_blank">regulamin sprzedaży voucherów</a>.</span></label>
    <button class="btn big block accent" @disabled(! $gateway)>Przejdź do płatności</button>
    <p class="muted" style="font-size:.8rem">Płatność trafia bezpośrednio do {{ app('tenant')->name }}. Niewykorzystany voucher kupiony online możesz zwrócić w ciągu 14 dni.</p>
</div>
</form>
@endsection
