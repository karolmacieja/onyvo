@extends('layouts.tenant')
@section('title', 'Rezerwacja')
@section('content')
<h1>Twoja rezerwacja</h1>
<div class="card">
    <div class="spread"><strong>{{ $b->location->name }}</strong><x-status :status="$b->status" /></div>
    <div class="amount-big">{{ $b->starts_at->format('d.m.Y H:i') }}</div>
    <div>{{ $b->resource->name }} · {{ $b->party_size }} os. · {{ $b->guest_name }}</div>
    <div class="muted">{{ $b->location->address }} {{ $b->location->city }}</div>
    @if ($b->note)<p class="muted">Uwagi: {{ $b->note }}</p>@endif
</div>
@if (in_array($b->status, ['PENDING', 'CONFIRMED']) && $b->starts_at->gt(now()->addHours($cancelHours)))
<form method="post" action="/rezerwacja/{{ $b->manage_token }}/odwolaj" class="card" onsubmit="return confirm('Odwołać rezerwację?')">@csrf
    <button class="btn danger block">Odwołaj rezerwację</button>
    <p class="muted">Odwołanie online jest możliwe do {{ $cancelHours }} h przed wizytą.</p>
</form>
@endif
@endsection
