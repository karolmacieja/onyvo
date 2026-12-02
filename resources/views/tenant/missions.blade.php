@extends('layouts.tenant')
@section('title', 'Misje')
@section('content')
<h1>Misje</h1>
@forelse ($missions as $x)
@php $mi = $x['mission']; $pct = min(100, (int) round($x['progress'] / max(1, $mi->target) * 100)); @endphp
<div class="card"><div class="spread"><strong>{{ $mi->name }}</strong>@if ($x['completed'])<span class="badge ok">ukończona</span>@endif</div>
<div class="muted">{{ $mi->description }}</div>
<div class="progress" style="margin:8px 0"><div style="width:{{ $pct }}%"></div></div>
<small>{{ $mi->kind === 'SPEND' ? \App\Support\Money::format($x['progress']).' / '.\App\Support\Money::format($mi->target) : $x['progress'].' / '.$mi->target }} · nagroda: @if ($mi->reward_points)+{{ $mi->reward_points }} pkt @endif {{ $mi->reward?->name }}</small></div>
@empty <p class="muted">Brak aktywnych misji.</p> @endforelse
@endsection
