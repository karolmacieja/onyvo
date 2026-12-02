@extends('layouts.tenant')
@section('title', 'Logowanie')
@section('content')
<div class="card">
@if ($step === 'start')
    <div class="center-card"><div class="big-ico"><x-icon name="sparkles" size="28" /></div></div>
    <h1 style="text-align:center">Zaloguj się lub dołącz</h1>
    <p class="muted">Bez hasła — wyślemy jednorazowy kod SMS lub e-mail. Jedno konto działa we wszystkich lokalach korzystających z OVYLY, ale ta sieć widzi tylko Twoją aktywność u siebie.</p>
    <form method="post" action="/logowanie">@csrf
        <x-field name="identifier" label="Numer telefonu lub e-mail" required attrs='autocomplete="tel email" autofocus' />
        <button class="btn big block accent">Wyślij kod</button>
    </form>
@else
    <div class="center-card"><div class="big-ico"><x-icon name="lock" size="28" /></div></div>
    <h1 style="text-align:center">Wpisz kod</h1>
    @if (session('dev_otp'))<div class="flash info">Tryb deweloperski — kod: <strong>{{ session('dev_otp') }}</strong></div>@endif
    <form method="post" action="/logowanie/kod">@csrf
        <x-field name="code" label="Kod (6 cyfr)" required attrs='inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus' />
        <label class="check"><input type="checkbox" name="consent_terms" value="1" required> <span>Akceptuję regulamin programu {{ app('tenant')->displayName() }}.</span></label>
        <label class="check"><input type="checkbox" name="consent_email" value="1"> <span>Chcę otrzymywać oferty e-mailem od {{ app('tenant')->displayName() }} (opcjonalnie).</span></label>
        <label class="check"><input type="checkbox" name="consent_sms" value="1"> <span>Chcę otrzymywać oferty SMS od {{ app('tenant')->displayName() }} (opcjonalnie).</span></label>
        <button class="btn big block accent">Zaloguj</button>
    </form>
    <form method="post" action="/logowanie/od-nowa">@csrf<button class="btn small ghost">Zmień numer / e-mail</button></form>
@endif
</div>
@endsection
