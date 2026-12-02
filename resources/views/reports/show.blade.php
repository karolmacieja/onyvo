@extends('layouts.panel')
@section('title', $title)
@php $q = request()->except('format'); $url = fn ($f) => request()->url().'?'.http_build_query($q + ['format' => $f]); @endphp
@section('content')
<div class="spread"><h1>{{ $title }}</h1>
<div class="row no-print">
    <a class="btn small ghost" target="_blank" href="{{ $url('print') }}">Drukuj</a>
    <a class="btn small ghost" href="{{ $url('pdf') }}">PDF</a>
    <a class="btn small ghost" href="{{ $url('xlsx') }}">XLSX</a>
    <a class="btn small ghost" href="{{ $url('csv') }}">CSV</a>
</div></div>
<form class="card row no-print" method="get">
    <label style="margin:0">Od</label><input type="date" name="from" value="{{ $meta['from']->toDateString() }}" style="max-width:170px">
    <label style="margin:0">Do</label><input type="date" name="to" value="{{ $meta['to']->toDateString() }}" style="max-width:170px">
    @if ($class::usesLocationFilter() && $locations->isNotEmpty())
        <select name="location" style="max-width:220px"><option value="">Wszystkie dostępne lokale</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->name }}</option>@endforeach</select>
    @endif
    <button class="btn">Pokaż</button>
</form>
@include('reports._tables')
@endsection
