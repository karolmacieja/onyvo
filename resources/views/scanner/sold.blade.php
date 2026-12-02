@extends('layouts.scanner')
@section('title', 'Voucher sprzedany')
@php use App\Support\Money; @endphp
@section('content')
<x-banner :b="$banner" />
<div class="card" style="text-align:center">
    <div class="badge ok">VOUCHER WYDANY</div>
    <div class="amount-big">{{ Money::format((int) $voucher->initial_value) }}</div>
    <div class="mono">{{ $voucher->code }}</div>
    <p class="muted">Gość może zeskanować kod, aby zobaczyć voucher (PDF) na swoim telefonie i sprawdzić poprawność adresu.</p>
    <div style="width:220px;margin:0 auto">{!! $qr !!}</div>
    <p class="muted">Wysłano do: {{ $voucher->recipient_email }} {{ $voucher->recipient_phone }}@if ($voucher->visible_from) · {{ $voucher->visible_from->format('d.m.Y H:i') }}@endif</p>
</div>
<details class="card"><summary>Zmień e-mail / telefon i wyślij ponownie</summary>
<form method="post" action="/vouchery/{{ $voucher->id }}/wyslij-ponownie" style="margin-top:10px">@csrf
    <x-field name="email" label="Nowy e-mail" type="email" /><x-field name="phone" label="lub telefon" type="tel" />
    <x-field name="manager_pin" label="PIN managera (po 15 minutach)" type="password" attrs='inputmode="numeric"' />
    <button class="btn">Wyślij ponownie</button>
</form></details>
<a class="btn big block" href="/">Gotowe</a>
@endsection
