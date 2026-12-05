@extends('layouts.scanner')
@section('title', 'Karta pracownicza')
@php use App\Support\Money; use App\Models\EmployeeAttendance; @endphp
@section('content')
<div class="card">
    <div class="spread"><span class="badge info">KARTA PRACOWNICZA</span><span class="mono">{{ $employee->card_code }}</span></div>
    <div class="amount-big" style="font-size:1.7rem">{{ $employee->name }}</div>
    <div class="muted">{{ $group?->name ?? 'bez grupy' }} · {{ $group?->summary() }}</div>
    <div style="margin-top:10px">
        @if ($duty)
            <span class="badge ok">W PRACY DZIŚ</span> <span class="muted">({{ EmployeeAttendance::SOURCES[$duty->source] ?? $duty->source }})</span>
        @else
            <span class="badge">POZA PRACĄ</span>
        @endif
        @if ($group?->hasMeals()) <span class="badge {{ $meals_left ? 'ok' : 'warn' }}">posiłki dziś: {{ $meals_left }}/{{ $group->meals_per_day }}</span>@endif
        @if ($discount_left !== null) <span class="badge {{ $discount_left ? '' : 'warn' }}">limit rabatów: zostało {{ Money::format($discount_left) }}</span>@endif
    </div>
</div>

@if ($problems)
    @foreach ($problems as $p)<div class="flash error">{{ $p }}</div>@endforeach
    <a class="btn big block ghost" href="/skanuj">Skanuj inny kod</a>
@else
    @if ($self)
        <div class="flash info">To Twoja karta — naliczenie wymaga PIN-u innego managera.</div>
    @endif
    <form method="post" action="/pracownik/nalicz" class="card" id="employeeForm" data-rules='@json($rules)'>@csrf
        <input type="hidden" name="code" value="{{ $employee->card_code }}">
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <x-field name="bill_total" label="Kwota całego rachunku (zł)" required attrs='inputmode="decimal" autofocus' />
        <div class="card" id="calc" style="background:var(--light)" hidden></div>
        <x-field name="pos_receipt_number" label="Numer rachunku z POS (obowiązkowy)" required attrs='autocomplete="off"' />
        @if ($self)<x-field name="manager_pin" label="PIN innego managera" type="password" required attrs='inputmode="numeric"' />@endif
        <button class="btn big block accent">Nalicz {{ $duty && $meals_left ? 'posiłek / rabat' : 'rabat' }} pracowniczy</button>
    </form>
    @if (! $duty)
        <details class="card"><summary>Pracownik jest dziś w pracy, a nie ma go w grafiku?</summary>
            <form method="post" action="/pracownik/obecnosc" style="margin-top:10px">@csrf
                <input type="hidden" name="code" value="{{ $employee->card_code }}">
                @unless ($staffRole->isManager() && ! $self)<x-field name="manager_pin" label="PIN managera" type="password" required attrs='inputmode="numeric"' />@endunless
                <button class="btn">Potwierdź obecność w pracy dziś</button>
            </form>
        </details>
    @endif
@endif
@endsection
