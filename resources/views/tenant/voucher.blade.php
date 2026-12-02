@extends('layouts.tenant')
@section('title', 'Voucher')
@php use App\Support\Money; @endphp
@section('content')
<div class="card" style="text-align:center">
    <div class="spread"><x-status :status="$v->status" /><span class="muted">ważny do {{ $v->expires_at?->format('d.m.Y') ?? '—' }}</span></div>
    <div class="amount-big">{{ $v->type->value === 'ITEM_PACKAGE' ? ($v->template?->name ?? 'Pakiet') : Money::format((int) $v->balance) }}</div>
    @if ($v->type->value !== 'ITEM_PACKAGE' && $v->balance != $v->initial_value)<div class="muted">z {{ Money::format((int) $v->initial_value) }}</div>@endif
    <div class="qr-box" style="width:240px;margin:12px auto">{!! $qr !!}</div>
    <div class="mono" style="font-size:1.2rem">{{ $v->code }}</div>
    <p class="muted">Pokaż kod obsłudze przy płatności.</p>
    <div class="row" style="justify-content:center">
        <a class="btn small ghost" href="/v/{{ $v->public_token }}/pdf" target="_blank">PDF</a>
        @if ($wallet['apple'] && auth('customer')->check())<a class="btn small" href="/wallet/apple/voucher/{{ $v->public_token }}">Dodaj do Apple Wallet</a>@endif
        @if ($wallet['google'] && auth('customer')->check())<a class="btn small" href="/wallet/google/voucher/{{ $v->public_token }}">Dodaj do Google Wallet</a>@endif
    </div>
</div>
<div style="overflow:auto">{!! $html !!}</div>
@if ($canClaim && $v->status->isRedeemable())
<form method="post" action="/vouchery/przypisz" class="card">@csrf<input type="hidden" name="code" value="{{ $v->code }}"><button class="btn block">Przypisz voucher do mojego konta</button></form>
@elseif (! auth('customer')->check() && ! $v->owner_user_id)
<p class="muted"><a href="/logowanie">Zaloguj się</a>, aby przypisać voucher do swojego konta.</p>
@endif
@if ($v->scope_text || $v->exclusions_text)<div class="card"><strong>Zakres:</strong> {{ $v->scope_text }} @if ($v->exclusions_text)<br><strong>Wykluczenia:</strong> {{ $v->exclusions_text }}@endif</div>@endif
@endsection
