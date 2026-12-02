@extends('layouts.tenant')
@section('title', 'Moje konto i zgody')
@section('content')
<h1>Moje konto</h1>
<form method="post" action="/zgody" class="card">@csrf
    <x-field name="name" label="Imię" :value="auth('customer')->user()->name" />
    <h3>Zgody marketingowe — tylko {{ app('tenant')->displayName() }}</h3>
    <p class="muted">Każda sieć ma osobne zgody. Nie udostępniamy Twoich danych innym firmom korzystającym z ORYVO.</p>
    <x-field name="email" label="Oferty e-mailem" type="checkbox" :value="$m->consent_marketing_email" />
    <x-field name="sms" label="Oferty SMS" type="checkbox" :value="$m->consent_marketing_sms" />
    <x-field name="push" label="Powiadomienia push" type="checkbox" :value="$m->consent_marketing_push" />
    <button class="btn">Zapisz</button>
</form>
<div class="card spread"><form method="post" action="/wyloguj">@csrf<button class="btn ghost">Wyloguj</button></form>
<form method="post" action="/opusc-program" onsubmit="return confirm('Opuścić program tej sieci? Zgody zostaną wycofane.')">@csrf<button class="btn danger small">Opuść program</button></form></div>
@endsection
