@extends('layouts.tenant')
@section('title', 'Lokale')
@section('content')
<h1>Lokale</h1>
@foreach ($locations as $l)
<div class="card"><strong>{{ $l->name }}</strong><div class="muted">{{ $l->address }} {{ $l->city }}</div>
<div class="row" style="margin-top:8px">
@if ($reviews && $l->googleReviewUrl())<a class="btn small accent" href="/opinia/lokal/{{ $l->id }}?c=pwa">★ Oceń nas w Google</a>@endif
@if ($reviews && app('tenant')->setting('reviews.show_manager_link', true))<a class="btn small ghost" href="/kontakt/{{ $l->id }}">Masz uwagi? Napisz do managera</a>@endif
</div></div>
@endforeach
@endsection
