@extends('layouts.tenant')
@section('title', 'Misje')
@section('content')
<div class="page-head"><h1>Nagrody</h1><p>Wykonuj misje i zgarniaj dodatkowe punkty.</p></div>
@include('tenant._tabs-rewards')
@forelse ($missions as $x)
@php $mi = $x['mission']; $pct = min(100, (int) round($x['progress'] / max(1, $mi->target) * 100)); @endphp
<div class="card"><div class="spread"><span style="display:flex;gap:12px;align-items:center"><span class="list-ico"><x-icon name="target" size="20" /></span><strong>{{ $mi->name }}</strong></span>@if ($x['completed'])<span class="badge ok"><x-icon name="circle-check" size="12" />ukończona</span>@endif</div>
<div class="muted">{{ $mi->description }}</div>
<div class="progress" style="margin:8px 0"><div style="width:{{ $pct }}%"></div></div>
<small>{{ $mi->kind === 'SPEND' ? \App\Support\Money::format($x['progress']).' / '.\App\Support\Money::format($mi->target) : $x['progress'].' / '.$mi->target }} · nagroda: @if ($mi->reward_points)+{{ $mi->reward_points }} pkt @endif {{ $mi->reward?->name }}</small></div>
@empty <div class="card empty"><div class="ico"><x-icon name="target" size="24" /></div>Teraz nie ma aktywnych misji. Zajrzyj wkrótce!</div> @endforelse
@endsection
