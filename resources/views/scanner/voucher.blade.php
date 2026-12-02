@extends('layouts.scanner')
@section('title', 'Voucher')
@php use App\Support\Money; $v = $voucher; @endphp
@section('content')
<div class="card">
    <div class="spread"><span class="mono">{{ $v->code }}</span><x-status :status="$v->status" /></div>
    <div class="amount-big">{{ Money::format((int) $v->balance) }}</div>
    <div class="muted">{{ $v->template?->name ?? $v->type->label() }} · {{ $v->tax_mode->value }}@if ($v->vat_rate) {{ $v->vat_rate }}%@endif @if ($v->is_legacy) · LEGACY @endif · ważny do {{ $v->expires_at?->format('d.m.Y') ?? '—' }}</div>
    @if ($allowed_locations)<div class="muted">Ważny tylko w: {{ implode(', ', $allowed_locations) }}</div>@endif
</div>
@if (! $redeemable)
    @foreach ($problems as $p)<div class="flash error">{{ $p }}</div>@endforeach
    <a class="btn big block ghost" href="/skanuj">Skanuj inny kod</a>
@else
    <x-banner :b="$banner" />
    @if ($v->scope_text || $v->exclusions_text || $v->campaign_note)
        <div class="banner blue">
            @if ($v->scope_text)<div><strong>ZAKRES DOZWOLONY:</strong> {{ $v->scope_text }}</div>@endif
            @if ($v->exclusions_text)<div><strong>WYKLUCZENIA:</strong> {{ $v->exclusions_text }}</div>@endif
            @if ($v->campaign_note)<div><strong>NOTATKA KAMPANII:</strong> {{ $v->campaign_note }}</div>@endif
        </div>
    @endif
    <form method="post" action="/realizuj" class="card" id="redeemForm" data-balance="{{ (int) $v->balance }}" data-mode="{{ $v->tax_mode->value }}" data-single="{{ $single_use ? 1 : 0 }}">@csrf
        <input type="hidden" name="code" value="{{ $v->code }}">
        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <x-field name="bill_total" label="Kwota całego rachunku (zł) — kalkulator dopłaty" attrs='inputmode="decimal" id="billTotal"' />
        @if ($single_use)
            <p class="muted">Voucher jednorazowy — zostanie wykorzystany w całości ({{ Money::format((int) $v->balance) }}).@if ($v->tax_mode->value !== 'PROMO') Gdy rachunek jest niższy, resztę dobij do rachunku jako serwis.@endif</p>
        @else
            <x-field name="amount" label="Kwota do pobrania z vouchera (zł)" required attrs='inputmode="decimal" id="amount"' />
        @endif
        <div class="card" id="calc" style="background:var(--light)" hidden></div>
        <x-field name="pos_receipt_number" label="Numer rachunku z POS (obowiązkowy)" required attrs='autocomplete="off"' />
        @if ($requires_scope_confirmation)
            <x-field name="scope_confirmed" type="checkbox" label="Potwierdzam zgodność pozycji na rachunku z zakresem bonu" />
        @endif
        <button class="btn big block accent">Zrealizuj</button>
    </form>
    <form method="post" action="/rachunek/dodaj">@csrf
        <input type="hidden" name="code" value="{{ $v->code }}">
        @php $billCount = count((array) session('bill.codes', [])); @endphp
        <button class="btn big block {{ $billCount ? 'accent' : 'ghost' }}">{{ $billCount ? 'Dodaj do otwartego rachunku ('.$billCount.' '.($billCount === 1 ? 'voucher' : 'vouchery').')' : 'Dodaj do rachunku z kilkoma voucherami' }}</button>
    </form>
@endif
@endsection
