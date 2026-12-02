@extends('layouts.tenant')
@section('title', 'Moje vouchery')
@php use App\Support\Money; @endphp
@section('content')
<div class="page-head"><h1>Vouchery</h1><p>Twoje vouchery w {{ app('tenant')->displayName() }} — zawsze pod ręką.</p></div>
@include('tenant._tabs-vouchers')

@forelse ($vouchers as $v)
    @php
        $package = $v->type->value === 'ITEM_PACKAGE';
        $left = $v->initial_value > 0 ? max(0, min(100, (int) round($v->balance / $v->initial_value * 100))) : 0;
        $usable = $v->status->isRedeemable();
    @endphp
    <a class="v-card {{ $usable ? '' : 'off' }}" href="/v/{{ $v->public_token }}">
        <div class="top"><span class="name">{{ $v->template?->name ?? 'Voucher' }}</span><span class="badge">{{ $v->status->label() }}</span></div>
        <div class="bal">{{ $package ? 'Pakiet' : Money::format((int) $v->balance) }}</div>
        <small>@unless ($package)z {{ Money::format((int) $v->initial_value) }} · @endunless ważny do {{ $v->expires_at?->format('d.m.Y') ?? '—' }}</small>
        @unless ($package)<div class="meter" aria-hidden="true"><div style="width:{{ $left }}%"></div></div>@endunless
    </a>
    <div class="v-actions">
        @if ($usable)<a class="btn small accent" href="/v/{{ $v->public_token }}"><x-icon name="qr-code" size="16" />Pokaż kod</a>@endif
        <a class="btn small ghost" href="/v/{{ $v->public_token }}/pdf" target="_blank"><x-icon name="download" size="16" />PDF</a>
        @if ($usable && $v->isUntouched())
            <details><summary class="btn small ghost" style="list-style:none;display:inline-flex"><x-icon name="send" size="16" />Podaruj znajomemu</summary>
                <form method="post" action="/vouchery/{{ $v->id }}/podaruj" class="row" style="margin-top:10px">@csrf<input name="recipient" placeholder="Telefon lub e-mail znajomego" required style="flex:1;min-width:180px"><button class="btn small">Przekaż</button></form></details>
        @endif
    </div>
@empty
    <div class="card empty"><div class="ico"><x-icon name="wallet" size="24" /></div><strong style="color:var(--text)">Nie masz jeszcze voucherów</strong><br>Kupione i podarowane vouchery pojawią się tutaj.
        @if (\App\Services\Tenancy\Features::enabled(app('tenant'), 'vouchers.online'))<div style="margin-top:14px"><a class="btn accent" href="/sklep"><x-icon name="gift" size="18" />Kup voucher</a></div>@endif</div>
@endforelse

<div class="card" style="margin-top:8px"><h3 style="margin-top:0">Masz voucher z e-maila lub papierowy?</h3><p class="muted" style="margin-top:-4px">Wpisz kod, a voucher zapisze się na Twoim koncie.</p>
<form method="post" action="/vouchery/przypisz" class="row">@csrf<input name="code" placeholder="Kod vouchera" required style="flex:1;min-width:160px" autocapitalize="characters"><button class="btn">Dodaj</button></form></div>
@endsection
