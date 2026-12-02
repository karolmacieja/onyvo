@extends('layouts.tenant')
@section('title', 'Rezerwacja')
@section('content')
<div class="loyalty-card" style="margin-bottom:14px">
    <div class="spread"><small>Twoja rezerwacja</small><x-status :status="$b->status" /></div>
    <div class="amount-big" style="margin:8px 0 2px">{{ $b->starts_at->translatedFormat('j F, H:i') }}</div>
    <div>{{ $b->location->name }} · {{ $b->resource->name }}</div>
    <small>{{ $b->party_size }} os. · {{ $b->guest_name }}</small>
</div>
<div class="list-card"><span class="ico"><x-icon name="map-pin" size="22" /></span><span class="body"><strong>{{ $b->location->name }}</strong><small>{{ $b->location->address }} {{ $b->location->city }}</small></span></div>
@if ($b->note)<div class="list-card"><span class="ico"><x-icon name="message-square" size="22" /></span><span class="body"><strong>Uwagi</strong><small>{{ $b->note }}</small></span></div>@endif
@if (in_array($b->status, ['PENDING', 'CONFIRMED']) && $b->starts_at->gt(now()->addHours($cancelHours)))
<form method="post" action="/rezerwacja/{{ $b->manage_token }}/odwolaj" class="card" onsubmit="return confirm('Odwołać rezerwację?')">@csrf
    <button class="btn danger block"><x-icon name="circle-x" size="18" />Odwołaj rezerwację</button>
    <p class="muted" style="margin-bottom:0;text-align:center">Odwołanie online jest możliwe do {{ $cancelHours }} h przed wizytą.</p>
</form>
@endif
@endsection
