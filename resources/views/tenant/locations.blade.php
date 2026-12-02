@extends('layouts.tenant')
@section('title', 'Lokale')
@section('content')
<div class="page-head"><h1>Nasze lokale</h1><p>Do zobaczenia przy stoliku!</p></div>
@foreach ($locations as $l)
<div class="card">
    <div style="display:flex;gap:12px;align-items:center"><span class="list-ico"><x-icon name="map-pin" size="20" /></span><span><strong>{{ $l->name }}</strong><br><small class="muted">{{ $l->address }} {{ $l->city }}</small></span></div>
    <div class="row" style="margin-top:12px">
        @if ($reviews && $l->googleReviewUrl())<a class="btn small accent" href="/opinia/lokal/{{ $l->id }}?c=pwa"><x-icon name="star" size="14" />Oceń nas w Google</a>@endif
        @if ($reviews && app('tenant')->setting('reviews.show_manager_link', true))<a class="btn small ghost" href="/kontakt/{{ $l->id }}"><x-icon name="message-square" size="14" />Napisz do managera</a>@endif
    </div>
</div>
@endforeach
@endsection
