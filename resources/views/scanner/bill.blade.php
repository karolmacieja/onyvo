@extends('layouts.scanner')
@section('title', 'Kilka voucherów na jeden rachunek')
@php use App\Support\Money; $needsScope = collect($items)->contains(fn ($i) => $i['requires_scope_confirmation']); @endphp
@section('content')
<div class="topbar"><h1>Jeden rachunek, kilka voucherów</h1></div>
<p class="muted">Vouchery są wykorzystywane w kolejności dodania. Jednorazowy zawsze w całości: gdy jest wart więcej niż rachunek, resztę dobijasz do rachunku jako serwis. Wielokrotny tylko do kwoty, która została do zapłaty; reszta zostaje na voucherze.</p>

@forelse ($items as $i)
    @php $v = $i['voucher']; @endphp
    <div class="card spread" style="gap:12px">
        <div>
            <div class="mono">{{ $v->code }}</div>
            <div class="muted">{{ $v->template?->name ?? $v->type->label() }} · {{ $v->tax_mode->value }} · {{ $i['single_use'] ? 'jednorazowy' : 'wielokrotny' }}</div>
            @foreach ($i['problems'] as $p)<div class="flash error">{{ $p }}</div>@endforeach
        </div>
        <div style="text-align:right">
            <div class="amount" style="font-weight:800;font-size:1.2rem">{{ Money::format((int) $v->balance) }}</div>
            <form method="post" action="/rachunek/usun">@csrf<input type="hidden" name="code" value="{{ $v->code }}"><button class="btn small ghost">Usuń</button></form>
        </div>
    </div>
@empty
    <div class="card center-card"><p class="muted">Rachunek jest pusty. Zeskanuj pierwszy voucher i wybierz „Dodaj do rachunku z kilkoma voucherami”.</p></div>
@endforelse

<a class="btn big block ghost" href="/skanuj" style="margin-bottom:12px">Skanuj kolejny voucher</a>

@if (count($items))
    @foreach (collect($items)->unique(fn ($i) => $i['voucher']->tax_mode->value) as $i)<x-banner :b="$i['banner']" />@endforeach
    <form method="post" action="/rachunek/realizuj" class="card" id="billForm"
          data-items='@json(collect($items)->map(fn ($i) => ["balance" => (int) $i["voucher"]->balance, "mode" => $i["voucher"]->tax_mode->value, "single" => $i["single_use"]])->values())'>@csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
        <x-field name="bill_total" label="Kwota całego rachunku (zł)" required attrs='inputmode="decimal"' />
        <div class="card" id="calc" style="background:var(--light)" hidden></div>
        <x-field name="pos_receipt_number" label="Numer rachunku z POS (obowiązkowy)" required attrs='autocomplete="off"' />
        @if ($needsScope)
            <x-field name="scope_confirmed" type="checkbox" label="Potwierdzam zgodność pozycji na rachunku z zakresem bonów" />
        @endif
        <button class="btn big block accent">Zrealizuj {{ count($items) }} {{ count($items) === 1 ? 'voucher' : 'vouchery' }}</button>
    </form>
    <form method="post" action="/rachunek/wyczysc">@csrf<button class="btn block ghost">Wyczyść rachunek</button></form>
@endif
@endsection
