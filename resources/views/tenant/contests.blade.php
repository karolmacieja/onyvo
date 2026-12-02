@extends('layouts.tenant')
@section('title', 'Konkursy')
@section('content')
<div class="page-head"><h1>Nagrody</h1><p>Bierz udział w konkursach i wygrywaj.</p></div>
@include('tenant._tabs-rewards')
@forelse ($contests as $c)
<div class="card"><div class="spread"><span style="display:flex;gap:12px;align-items:center"><span class="list-ico"><x-icon name="trophy" size="20" /></span><strong>{{ $c->name }}</strong></span><x-status :status="$c->status" /></div>
<p class="muted" style="white-space:pre-line">{{ $c->rules }}</p><small class="muted"><x-icon name="clock" size="14" /> do {{ $c->ends_at->format('d.m.Y H:i') }}</small>
@php $e = $entries[$c->id] ?? null; @endphp
@if ($e)<p>Twój udział: {{ $e->tickets }} los(y) @if ($e->is_winner)<span class="badge ok"><x-icon name="party-popper" size="12" />Wygrana!</span>@endif</p>
@elseif ($c->status === 'ACTIVE' && $c->entry_rule === 'OPT_IN' && $c->isOpen(now()))<form method="post" action="/konkursy/{{ $c->id }}/dolacz">@csrf<button class="btn accent">Biorę udział</button></form>
@elseif ($c->entry_rule !== 'OPT_IN')<p class="muted">Udział automatyczny — {{ $c->entry_rule === 'VISITS' ? 'każda wizyta to dodatkowy los' : 'liczy się suma rachunków' }}.</p>@endif
</div>
@empty <div class="card empty"><div class="ico"><x-icon name="trophy" size="24" /></div>Teraz nie ma konkursów. Zajrzyj wkrótce!</div> @endforelse
@endsection
