@extends('layouts.scanner')
@section('title', 'Wydanie konkursowe')
@section('content')
<h1>Wydanie konkursowe / marketingowe</h1>
<x-banner :b="$banner" />
@if ($templates->isEmpty())<div class="flash info">Brak szablonów PROMO — dodaj je w panelu.</div>@else
<form method="post" action="/promo" class="card">@csrf
    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <x-field name="template_id" label="Kampania / nagroda" type="select" :options="$templates->pluck('name', 'id')->all()" required />
    <x-field name="campaign_name" label="Nazwa kampanii" required />
    <x-field name="recipient_name" label="Obdarowany" /><x-field name="recipient_email" label="E-mail" type="email" /><x-field name="recipient_phone" label="Telefon" type="tel" />
    <x-field name="assign_to" label="Opcjonalnie: przypisz do konta klienta" />
    @unless ($staffRole->isManager())<x-field name="manager_pin" label="PIN managera" type="password" required attrs='inputmode="numeric"' />@endunless
    <button class="btn big block">Wydaj (0 zł)</button>
</form>
@endif
@endsection
