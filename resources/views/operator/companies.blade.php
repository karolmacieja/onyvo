@extends('layouts.panel')
@section('title', 'Sieci')
@php use App\Support\Money; @endphp
@section('content')
<div class="spread"><h1>Sieci (tenanci)</h1><a class="btn accent" href="/operator/sieci/nowa">+ Nowa sieć</a></div>
<form class="row card"><input type="search" name="q" value="{{ request('q') }}" placeholder="Nazwa lub subdomena" style="max-width:280px"><button class="btn">Szukaj</button></form>
<div class="card table-wrap"><table class="t"><thead><tr><th>Sieć</th><th>Subdomena</th><th>Pakiet</th><th>Status</th><th class="num">Lokale</th><th class="num">Klienci</th><th class="num">Opłata</th><th></th></tr></thead><tbody>
@foreach ($companies as $c)
<tr><td><a href="/operator/sieci/{{ $c->id }}">{{ $c->name }}</a><br><small class="muted">{{ $c->industry }}</small></td><td>{{ $c->slug }}</td><td>{{ $c->plan?->name ?? 'Własny' }}</td><td><x-status :status="$c->status" /></td>
<td class="num">{{ $c->locations_count }}</td><td class="num">{{ $c->memberships_count }}</td><td class="num">{{ Money::format($pricing->quote($c)['total']) }}</td>
<td><form method="post" action="/operator/sieci/{{ $c->id }}/wejdz">@csrf<button class="btn small">Wejdź do panelu</button></form></td></tr>
@endforeach</tbody></table></div>
@endsection
