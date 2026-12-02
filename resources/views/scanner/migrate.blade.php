@extends('layouts.scanner')
@section('title', 'Migracja w locie')
@section('content')
<h1>Migracja starego vouchera „w locie”</h1>
<div class="flash info">Tylko po weryfikacji autentyczności blankietu spoza ewidencji. Operacja jest w pełni audytowana (MIGRATE_IMPORT, LEGACY) i nie zmienia dzisiejszego raportu kasowego.</div>
<form method="post" action="/migracja" class="card">@csrf
    <x-field name="code" label="Kod / numer seryjny ze starego druku" :value="$code" required />
    <x-field name="tax_type" label="Typ" type="select" :options="['MPV' => 'MPV', 'SPV' => 'SPV', 'PROMO' => 'PROMO']" required />
    <x-field name="initial_value" label="Wartość pierwotna (zł)" required attrs='inputmode="decimal"' />
    <x-field name="remaining_value" label="Pozostałe saldo (zł)" required attrs='inputmode="decimal"' />
    <x-field name="expires_at" label="Data ważności z druku" type="date" required />
    <x-field name="note" label="Notatka (np. skąd pochodzi)" required />
    @unless ($staffRole->isManager())<x-field name="manager_pin" label="PIN managera" type="password" required attrs='inputmode="numeric"' />@endunless
    <button class="btn big block">Zmigruj i przejdź do realizacji</button>
</form>
@endsection
