@extends('layouts.panel')
@section('title', $company ? $company->name : 'Nowa sieć')
@php use App\Support\Money; use App\Enums\Module; $p = $company?->pricing ?? []; @endphp
@section('content')
<h1>{{ $company ? $company->name : 'Nowa sieć' }}</h1>
<form method="post" action="/operator/sieci{{ $company ? '/'.$company->id : '' }}" class="grid grid-2">@csrf
<div class="card">
    <h3>Firma</h3>
    <x-field name="name" label="Nazwa" :value="$company?->name" required />
    <x-field name="slug" label="Subdomena" :value="$company?->slug" required hint="np. bistro → bistro.{{ config('oryvo.root_domain') }}" />
    <x-field name="industry" label="Branża" type="select" :value="$company?->industry ?? 'gastro'" required :options="['gastro' => 'Restauracje, kawiarnie, bary', 'hotel' => 'Hotele i noclegi', 'beauty' => 'Barberzy i salony beauty', 'fitness' => 'Siłownie i fitness', 'services' => 'Pozostałe usługi']" />
    <x-field name="status" label="Status" type="select" :value="$company?->status ?? 'TRIAL'" required :options="['TRIAL' => 'Okres próbny', 'ACTIVE' => 'Aktywna', 'SUSPENDED' => 'Zawieszona', 'CANCELLED' => 'Rezygnacja']" />
    <x-field name="trial_ends_at" label="Koniec okresu próbnego" type="date" :value="$company?->trial_ends_at?->format('Y-m-d')" />
    <x-field name="contact_email" label="E-mail kontaktowy" type="email" :value="$company?->contact_email" />
    <x-field name="in_oryvo_app" label="Obecność we wspólnej ORYVO App" type="checkbox" :value="$company?->in_oryvo_app ?? true" />
    @unless ($company)
        <h3>Pierwsza spółka i właściciel</h3>
        <x-field name="entity_name" label="Nazwa spółki" required /><x-field name="entity_nip" label="NIP" required />
        <x-field name="owner_name" label="Właściciel — imię i nazwisko" required /><x-field name="owner_email" label="E-mail logowania" type="email" required />
        <x-field name="owner_password" label="Hasło startowe" type="password" required />
    @endunless
</div>
<div class="card">
    <h3>Pakiet i uprawnienia (poziom 1)</h3>
    <x-field name="plan_id" label="Pakiet" type="select" :value="$company?->plan_id" :options="$plans->pluck('name', 'id')->all()" hint="Pusty / „Własny” = kompozytor modułów poniżej." />
    <label>Moduły objęte umową (entitlements)</label>
    @foreach (Module::cases() as $m)
        <label class="check"><input type="checkbox" name="entitled_modules[]" value="{{ $m->value }}" @checked(in_array($m->value, $company?->entitled_modules ?? [], true) || in_array($m->value, Module::standard(), true)) @disabled(in_array($m->value, Module::standard(), true))> {{ $m->label() }} @if (in_array($m->value, Module::standard(), true))<span class="badge">w standardzie</span>@endif</label>
    @endforeach
    <p class="muted">Gdy nic nie zaznaczysz, zostaną użyte moduły wybranego pakietu.</p>
    <h3>Indywidualne warunki</h3>
    <div class="grid grid-3">
        <x-field name="base_fee" label="Opłata bazowa (zł)" :value="isset($p['base_fee']) ? Money::decimal($p['base_fee']) : ''" />
        <x-field name="per_user_fee" label="Za użytkownika (zł)" :value="isset($p['per_user_fee']) ? Money::decimal($p['per_user_fee']) : ''" />
        <x-field name="discount_percent" label="Rabat %" type="number" :value="$p['discount_percent'] ?? ''" />
    </div>
    <label>Dodatki</label>
    @foreach ($addons as $a)<label class="check"><input type="checkbox" name="addons[]" value="{{ $a->id }}" @checked($company?->addons->contains($a))> {{ $a->name }} ({{ Money::format((int) $a->monthly_fee) }}/mies.)</label>@endforeach
    <h3>Dedykowana aplikacja (Enterprise, Etap 4B)</h3>
    <p class="muted">Wydanie z tego samego kodu (`mobile/`, profil EAS z ORYVO_TENANT_ID tej sieci) na kontach deweloperskich klienta.</p>
    <div class="grid grid-2">
        <x-field name="ea_ios_bundle" label="iOS bundle id" :value="$company?->setting('enterprise_app.ios_bundle')" />
        <x-field name="ea_android_package" label="Android package" :value="$company?->setting('enterprise_app.android_package')" />
        <x-field name="ea_app_store_url" label="Link App Store" :value="$company?->setting('enterprise_app.app_store_url')" />
        <x-field name="ea_play_url" label="Link Google Play" :value="$company?->setting('enterprise_app.play_url')" />
    </div>
</div>
<div><button class="btn">Zapisz</button></div>
</form>
@endsection
