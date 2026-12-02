@extends('layouts.scanner')
@section('title', 'Zmiana')
@php $q = fn ($f) => '/zmiana?format='.$f; @endphp
@section('content')
<h1>{{ $title }}</h1>
<p class="muted">Zmiana od {{ $shift->opened_at->format('d.m.Y H:i') }} (otworzył: {{ $shift->openedBy?->name ?? 'system' }})</p>
<div class="row"><a class="btn small ghost" target="_blank" href="{{ $q('print') }}">Drukuj</a><a class="btn small ghost" href="{{ $q('pdf') }}">PDF</a><a class="btn small ghost" href="{{ $q('xlsx') }}">XLSX</a><a class="btn small ghost" href="{{ $q('csv') }}">CSV</a></div>
@include('reports._tables')
<form method="post" action="/zmiana/zamknij" class="card">@csrf<h3>Zamknij zmianę</h3>
    <x-field name="declared_cash" label="Gotówka policzona w szufladzie ze sprzedaży bonów (zł)" attrs='inputmode="decimal"' />
    <x-field name="note" label="Uwagi" />
    @unless ($staffRole->isManager())<x-field name="manager_pin" label="PIN managera / kierownika zmiany" type="password" required attrs='inputmode="numeric"' />@endunless
    <button class="btn">Zamknij zmianę</button>
</form>
@endsection
