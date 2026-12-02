@extends('layouts.tenant')
@section('title', 'Dane i powiadomienia')
@section('content')
<div class="page-head"><h1>Dane i powiadomienia</h1><p>Ty decydujesz, jak {{ app('tenant')->displayName() }} może się z Tobą kontaktować.</p></div>
<form method="post" action="/zgody" class="card">@csrf
    <x-field name="name" label="Imię" :value="auth('customer')->user()->name" />
    <h3>Oferty i nowości</h3>
    <p class="muted" style="margin-top:-6px">Zgody dotyczą tylko {{ app('tenant')->displayName() }}. Nie udostępniamy Twoich danych innym firmom korzystającym z OVYLY.</p>
    <x-field name="email" label="Oferty e-mailem" type="checkbox" :value="$m->consent_marketing_email" />
    <x-field name="sms" label="Oferty SMS" type="checkbox" :value="$m->consent_marketing_sms" />
    <x-field name="push" label="Powiadomienia w telefonie" type="checkbox" :value="$m->consent_marketing_push" />
    <button class="btn block">Zapisz</button>
</form>
<div class="menu-list">
    <form method="post" action="/wyloguj">@csrf<button><span class="ico"><x-icon name="log-out" size="20" /></span><span class="lbl">Wyloguj się</span></button></form>
    <form method="post" action="/opusc-program" onsubmit="return confirm('Opuścić program tej sieci? Zgody zostaną wycofane.')">@csrf<button class="danger"><span class="ico"><x-icon name="circle-x" size="20" /></span><span class="lbl">Opuść program<small>Twoje dane w innych sieciach zostaną bez zmian</small></span></button></form>
</div>
@endsection
