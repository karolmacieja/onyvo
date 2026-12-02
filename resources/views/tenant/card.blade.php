@extends('layouts.tenant')
@section('title', 'Moja karta')
@php $size = (int) ($rules['stamps_card_size'] ?? 10); @endphp
@section('content')
<div class="loyalty-card" style="text-align:center">
    <div style="font-weight:700">{{ $rules['program_name'] ?? 'Karta lojalnościowa' }}</div>
    <div class="qr-box">{!! $qr !!}</div>
    <small>Pokaż ten kod przy kasie, aby zebrać punkty</small>
    <div class="amount-big" style="margin-top:8px">{{ $m->points_balance }} pkt</div>
    @if (in_array($rules['mode'], ['STAMPS', 'BOTH']))
        <div class="stamps" style="justify-content:center;margin-top:8px">@for ($i = 1; $i <= $size; $i++)<span class="{{ $i <= ($m->stamps_balance % ($size + 1)) ? 'on' : '' }}"></span>@endfor</div>
        <small>{{ $m->stamps_balance }} pieczątek</small>
    @endif
</div>
<div class="row" style="margin-top:12px;justify-content:center">
    @if ($wallet['apple'])<a class="btn" href="/wallet/apple/karta"><x-icon name="wallet" size="18" />Apple Wallet</a>@endif
    @if ($wallet['google'])<a class="btn" href="/wallet/google/karta"><x-icon name="wallet" size="18" />Google Wallet</a>@endif
    <button class="btn ghost" id="pushBtn" hidden><x-icon name="bell" size="18" />Włącz powiadomienia</button>
</div>
@php $tf = fn ($x) => \App\Services\Tenancy\Features::enabled(app('tenant'), $x); @endphp
<div style="margin-top:14px">
    <a class="list-card" href="/nagrody"><span class="ico"><x-icon name="award" size="22" /></span><span class="body"><strong>Nagrody</strong><small>Wymień punkty na coś dobrego</small></span><x-icon name="chevron-right" /></a>
    @if ($tf('rewards.missions'))<a class="list-card" href="/misje"><span class="ico"><x-icon name="target" size="22" /></span><span class="body"><strong>Misje</strong><small>Wykonuj wyzwania i zgarniaj bonusy</small></span><x-icon name="chevron-right" /></a>@endif
    @if ($tf('rewards.contests'))<a class="list-card" href="/konkursy"><span class="ico"><x-icon name="trophy" size="22" /></span><span class="body"><strong>Konkursy</strong><small>Weź udział i wygrywaj</small></span><x-icon name="chevron-right" /></a>@endif
</div>
@endsection
