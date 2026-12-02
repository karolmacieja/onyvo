@extends('layouts.panel')
@section('title', 'Wydanie konkursowe')
@section('content')
<h1>Wydanie konkursowe / promocyjne (0 zł)</h1>
<x-banner :b="\App\Services\Vouchers\FiscalHints::forSale(\App\Enums\TaxMode::Promo, null)" />
@if ($templates->isEmpty())
    <div class="card">Najpierw utwórz <a href="/zasoby/szablony/nowy">rodzaj vouchera</a> z reżimem PROMO.</div>
@else
<form method="post" action="/promo" class="card" style="max-width:720px;">@csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <x-field name="template_id" label="Rodzaj vouchera" type="select" :options="$templates->pluck('name', 'id')->all()" required />
    <x-field name="campaign_name" label="Nazwa kampanii marketingowej" required hint="np. Konkurs Instagram — luty" />
    <div class="grid grid-2">
        <x-field name="recipient_name" label="Imię obdarowanego" />
        <x-field name="recipient_email" label="E-mail" type="email" />
        <x-field name="recipient_phone" label="Telefon" type="tel" />
        <x-field name="assign_to" label="Przypisz do konta (opcjonalnie)" hint="telefon / e-mail / kod karty" />
    </div>
    <x-field name="dedication" label="Dedykacja" type="textarea" />
    <x-field name="design_id" label="Wzór graficzny" type="select" :options="$designs->pluck('name', 'id')->all()" />
    <x-field name="quantity" label="Liczba voucherów (seria bez adresata)" type="number" value="1" />
    <button class="btn">Wydaj</button>
</form>
@endif
@endsection
