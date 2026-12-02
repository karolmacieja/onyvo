@extends('layouts.tenant')
@section('title', 'Nagrody')
@section('content')
<div class="page-head"><h1>Nagrody</h1><p>Zbieraj punkty przy każdej wizycie i wymieniaj je na coś dobrego.</p></div>
@include('tenant._tabs-rewards')
<div class="loyalty-card" style="padding:18px;margin-bottom:16px"><small>Twoje saldo</small><div class="amount-big">{{ $m->points_balance }} pkt</div><small>{{ $m->stamps_balance }} pieczątek</small></div>
<p hidden>Masz <strong>{{ $m->points_balance }} pkt</strong> i <strong>{{ $m->stamps_balance }} pieczątek</strong>.</p>
@if ($mine->isNotEmpty())
<h2>Twoje nagrody do odbioru</h2>
@foreach ($mine as $ur)
<div class="list-card"><span class="ico"><x-icon name="gift" size="22" /></span><div class="body"><strong>{{ $ur->reward->name }}</strong><div class="muted">{{ $ur->onlyLocation ? 'Tylko w: '.$ur->onlyLocation->name : $ur->reward->locationLabel() }}@if ($ur->expires_at) · do {{ $ur->expires_at->format('d.m.Y') }}@endif</div></div>
<a class="btn accent" href="/nagrody/kod/U{{ $ur->id }}">Odbierz</a></div>
@endforeach
@endif
<h2>Katalog</h2>
@forelse ($catalog as $r)
@php $ok = (! $r->cost_points || $m->points_balance >= $r->cost_points) && (! $r->cost_stamps || $m->stamps_balance >= $r->cost_stamps) && ($r->cost_points || $r->cost_stamps); @endphp
<div class="list-card"><span class="ico"><x-icon name="award" size="22" /></span><div class="body"><strong>{{ $r->name }}</strong><div class="muted">{{ $r->description }}</div><div><span class="badge">{{ $r->locationLabel() }}</span>
@if ($r->cost_points)<span class="badge info">{{ $r->cost_points }} pkt</span>@endif @if ($r->cost_stamps)<span class="badge info">{{ $r->cost_stamps }} piecz.</span>@endif</div></div>
@if ($ok)<a class="btn small accent" href="/nagrody/kod/R{{ $r->id }}">Wymień</a>@else<span class="badge"><x-icon name="lock" size="12" />za mało</span>@endif</div>
@empty <div class="card empty"><div class="ico"><x-icon name="award" size="24" /></div>Wkrótce pojawią się tu nagrody do odebrania.</div> @endforelse
@endsection
