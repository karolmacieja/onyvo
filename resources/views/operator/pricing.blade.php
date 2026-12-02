@extends('layouts.panel')
@section('title', 'Cennik')
@php use App\Support\Money; use App\Enums\Module; @endphp
@section('content')
<h1>Pakiety i cennik</h1>
<p class="muted">Formuła: Cena = opłata podstawowa (pakiet lub suma modułów w kompozytorze) + liczba aktywnych użytkowników × stawka (lub progi) + dodatki − rabat. Moduł opinii Google i podstawowa analityka są w każdym pakiecie (0 zł).</p>
@foreach ($plans->push(null) as $plan)
<form method="post" action="/operator/cennik/pakiet" class="card">@csrf
    <input type="hidden" name="id" value="{{ $plan?->id }}">
    <h3>{{ $plan ? $plan->name : 'Nowy pakiet' }}</h3>
    <div class="grid grid-4">
        <x-field name="slug" label="Kod" :value="$plan?->slug" required /><x-field name="name" label="Nazwa" :value="$plan?->name" required />
        <x-field name="base_fee" label="Opłata bazowa (zł/mies.)" :value="$plan ? Money::decimal((int) $plan->base_fee) : ''" required />
        <x-field name="per_user_fee" label="Za aktywnego użytkownika (zł)" :value="$plan ? Money::decimal((int) $plan->per_user_fee) : '0'" />
        <x-field name="included_users" label="Użytkownicy w cenie" type="number" :value="$plan?->included_users ?? 0" />
        <x-field name="user_tiers" label="Progi (np. 500:0, 2000:0.10, *:0.05)" :value="$plan?->user_tiers ? collect($plan->user_tiers)->map(fn ($t) => ($t['up_to'] ?? '*').':'.Money::decimal((int) $t['fee']))->implode(', ') : ''" />
        <x-field name="position" label="Kolejność" type="number" :value="$plan?->position ?? 0" />
    </div>
    <x-field name="description" label="Opis" :value="$plan?->description" />
    <div class="row">@foreach (Module::cases() as $m)<label class="check"><input type="checkbox" name="modules[]" value="{{ $m->value }}" @checked(in_array($m->value, $plan?->modules ?? [], true))> {{ ucfirst($m->value) }}</label>@endforeach</div>
    <div class="row"><x-field name="is_custom" label="Kompozytor (własny pakiet)" type="checkbox" :value="$plan?->is_custom" /><x-field name="active" label="Aktywny" type="checkbox" :value="$plan?->active ?? true" /></div>
    <button class="btn small">Zapisz pakiet</button>
</form>
@endforeach
<div class="grid grid-2">
<form method="post" action="/operator/cennik/moduly" class="card">@csrf<h3>Ceny modułów (kompozytor)</h3>
    @foreach (Module::cases() as $m)<div class="spread"><span>{{ $m->label() }}</span><input name="price[{{ $m->value }}]" value="{{ isset($modulePrices[$m->value]) ? Money::decimal((int) $modulePrices[$m->value]) : '' }}" style="max-width:120px" @disabled(in_array($m->value, Module::standard(), true)) placeholder="{{ in_array($m->value, Module::standard(), true) ? '0 (standard)' : '' }}"></div>@endforeach
    <button class="btn small" style="margin-top:8px">Zapisz</button>
</form>
<div class="card"><h3>Dodatki</h3>
    @foreach ($addons as $a)<div class="spread"><span>{{ $a->name }} <small class="muted">{{ $a->slug }}</small></span><span>{{ Money::format((int) $a->monthly_fee) }}/mies. @if ($a->setup_fee)+ {{ Money::format((int) $a->setup_fee) }} wdrożenie @endif</span></div>@endforeach
    <form method="post" action="/operator/cennik/dodatek" class="grid grid-2" style="margin-top:10px">@csrf<x-field name="slug" label="Kod" required /><x-field name="name" label="Nazwa" required /><x-field name="monthly_fee" label="Miesięcznie (zł)" required /><x-field name="setup_fee" label="Wdrożenie (zł)" /><button class="btn small">Zapisz dodatek</button></form>
</div>
</div>
<form method="post" action="/operator/cennik/koszty" class="card">@csrf<h3>Koszty pozyskania (do CAC)</h3>
    <div class="grid grid-4"><x-field name="period" label="Miesiąc" type="month" :value="now()->format('Y-m')" required /><x-field name="marketing_spend" label="Marketing (zł)" required /><x-field name="sales_spend" label="Sprzedaż (zł)" /></div>
    <button class="btn small">Zapisz</button>
    <table class="t" style="margin-top:10px">@foreach ($costs as $c)<tr><td>{{ $c->period }}</td><td class="num">{{ Money::format((int) $c->marketing_spend + (int) $c->sales_spend) }}</td></tr>@endforeach</table>
</form>
@endsection
