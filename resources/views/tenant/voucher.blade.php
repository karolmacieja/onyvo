@extends('layouts.tenant')
@section('title', 'Voucher')
@php use App\Support\Money; @endphp
@section('content')
<div class="loyalty-card" style="text-align:center">
    <div class="spread"><x-status :status="$v->status" /><small>ważny do {{ $v->expires_at?->format('d.m.Y') ?? '—' }}</small></div>
    <div style="font-weight:700;margin-top:10px">{{ $v->template?->name ?? 'Voucher' }}</div>
    <div class="amount-big">{{ $v->type->value === 'ITEM_PACKAGE' ? ($v->template?->name ?? 'Pakiet') : Money::format((int) $v->balance) }}</div>
    @if ($v->type->value !== 'ITEM_PACKAGE' && $v->balance != $v->initial_value)<small>z {{ Money::format((int) $v->initial_value) }}</small>@endif
    <div class="qr-box">{!! $qr !!}</div>
    <div class="mono" style="font-size:1.15rem;letter-spacing:.06em">{{ $v->code }}</div>
    <small>Pokaż kod obsłudze przy płatności</small>
</div>
<div class="row" style="justify-content:center;margin:14px 0">
    <a class="btn small ghost" href="/v/{{ $v->public_token }}/pdf" target="_blank"><x-icon name="download" size="16" />PDF</a>
    @if ($wallet['apple'] && auth('customer')->check())<a class="btn small" href="/wallet/apple/voucher/{{ $v->public_token }}"><x-icon name="wallet" size="16" />Apple Wallet</a>@endif
    @if ($wallet['google'] && auth('customer')->check())<a class="btn small" href="/wallet/google/voucher/{{ $v->public_token }}"><x-icon name="wallet" size="16" />Google Wallet</a>@endif
</div>
<h2>Tak wygląda Twój voucher</h2>
<div class="card" style="overflow:auto;padding:12px">{!! $html !!}</div>
@if ($canClaim && $v->status->isRedeemable())
<form method="post" action="/vouchery/przypisz" class="card">@csrf<input type="hidden" name="code" value="{{ $v->code }}"><button class="btn block">Przypisz voucher do mojego konta</button></form>
@elseif (! auth('customer')->check() && ! $v->owner_user_id)
<p class="muted"><a href="/logowanie">Zaloguj się</a>, aby przypisać voucher do swojego konta.</p>
@endif
@if ($v->scope_text || $v->exclusions_text)<div class="card"><strong>Zakres:</strong> {{ $v->scope_text }} @if ($v->exclusions_text)<br><strong>Wykluczenia:</strong> {{ $v->exclusions_text }}@endif</div>@endif
@endsection
