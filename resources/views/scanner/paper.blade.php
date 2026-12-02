@extends('layouts.scanner')
@section('title', 'Aktywacja blankietu')
@section('content')
<h1>Aktywuj blankiet papierowy</h1>
<p class="muted">Zeskanuj kod z wydrukowanego blankietu. Nieaktywny blankiet (GENERATED) nie może być zrealizowany w żadnym lokalu.</p>
<form method="post" action="/blankiet" class="card">@csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <x-field name="code" label="Kod blankietu" :value="$code" required attrs='autocapitalize="characters"' />
    <x-field name="amount" label="Kwota (dla blankietów in blanco)" attrs='inputmode="decimal"' />
    <x-field name="expires_at" label="Termin ważności (puste = domyślny)" type="date" />
    <div class="row"><label class="check"><input type="radio" name="payment_method" value="CASH"> Gotówka</label><label class="check"><input type="radio" name="payment_method" value="CARD"> Terminal</label></div>
    <x-field name="pos_receipt_number" label="Numer paragonu (bony SPV)" />
    <x-field name="purchaser_nip" label="NIP nabywcy (opcjonalnie)" />
    <x-field name="assign_to" label="Opcjonalnie: przypisz do konta klienta" />
    <x-field name="manager_pin" label="PIN managera (blankiety konkursowe)" type="password" attrs='inputmode="numeric"' />
    <button class="btn big block accent">Aktywuj</button>
</form>
<div class="banner red"><div class="title">BON MPV: NIE NABIJAJ NA KASĘ FISKALNĄ</div><div>Bon SPV: zafiskalizuj sprzedaż i wpisz numer paragonu.</div></div>
@endsection
