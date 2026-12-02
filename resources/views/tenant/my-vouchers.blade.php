@extends('layouts.tenant')
@section('title', 'Moje vouchery')
@php use App\Support\Money; @endphp
@section('content')
<h1>Moje vouchery</h1>
<form method="post" action="/vouchery/przypisz" class="card row">@csrf<input name="code" placeholder="Wpisz kod vouchera" required style="max-width:240px"><button class="btn">Przypisz do konta</button></form>
@forelse ($vouchers as $v)
<div class="card"><div class="spread"><a href="/v/{{ $v->public_token }}"><strong>{{ $v->template?->name ?? 'Voucher' }}</strong></a><x-status :status="$v->status" /></div>
<div>{{ Money::format((int) $v->balance) }} <span class="muted">/ {{ Money::format((int) $v->initial_value) }} · do {{ $v->expires_at?->format('d.m.Y') }}</span></div>
@if ($v->status->isRedeemable() && $v->isUntouched())
<details><summary>Podaruj znajomemu</summary><form method="post" action="/vouchery/{{ $v->id }}/podaruj" class="row" style="margin-top:8px">@csrf<input name="recipient" placeholder="Telefon lub e-mail znajomego" required><button class="btn small">Przekaż</button></form></details>
@endif</div>
@empty <p class="muted">Nie masz jeszcze przypisanych voucherów.</p> @endforelse
@endsection
