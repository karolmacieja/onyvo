@extends('layouts.tenant')
@section('title', 'Konkursy')
@section('content')
<h1>Konkursy</h1>
@forelse ($contests as $c)
<div class="card"><div class="spread"><strong>{{ $c->name }}</strong><x-status :status="$c->status" /></div>
<p class="muted" style="white-space:pre-line">{{ $c->rules }}</p><small>do {{ $c->ends_at->format('d.m.Y H:i') }}</small>
@php $e = $entries[$c->id] ?? null; @endphp
@if ($e)<p>Twój udział: {{ $e->tickets }} los(y) @if ($e->is_winner)<span class="badge ok">🏆 Wygrana!</span>@endif</p>
@elseif ($c->status === 'ACTIVE' && $c->entry_rule === 'OPT_IN' && $c->isOpen(now()))<form method="post" action="/konkursy/{{ $c->id }}/dolacz">@csrf<button class="btn">Biorę udział</button></form>
@elseif ($c->entry_rule !== 'OPT_IN')<p class="muted">Udział automatyczny — {{ $c->entry_rule === 'VISITS' ? 'każda wizyta to dodatkowy los' : 'liczy się suma rachunków' }}.</p>@endif
</div>
@empty <p class="muted">Brak konkursów.</p> @endforelse
@endsection
