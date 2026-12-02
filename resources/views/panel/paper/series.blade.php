@extends('layouts.panel')
@section('title', 'Blankiety papierowe')
@php use App\Support\Money; @endphp
@section('content')
<h1>Blankiety papierowe</h1>
<p class="muted">Kody generowane do druku są w stanie <strong>GENERATED</strong> (nieaktywne). Aktywacja następuje w skanerze przy fizycznej sprzedaży (kwota dla blankietów in blanco, ważność, lokal). Kradzież czystych druków nie powoduje strat.</p>
<form method="post" action="/serie" class="card grid grid-4" style="align-items:end;">@csrf
    <x-field name="name" label="Nazwa serii" required placeholder="Druk grudzień 2026" />
    <x-field name="template_id" label="Rodzaj vouchera" type="select" :options="$templates->pluck('name', 'id')->all()" required />
    <x-field name="face_value" label="Nominał (zł, puste = in blanco)" />
    <x-field name="quantity" label="Liczba kodów" type="number" value="100" required />
    <button class="btn">Generuj serię</button>
</form>
<div class="card table-wrap"><table class="t">
    <thead><tr><th>Seria</th><th>Rodzaj</th><th class="num">Nominał</th><th class="num">Kodów</th><th class="num">Sprzedanych</th><th>Utworzono</th><th></th></tr></thead>
    <tbody>@forelse ($series as $s)
        <tr><td>{{ $s->name }}</td><td>{{ $s->template?->name }}</td><td class="num">{{ $s->face_value ? Money::format((int) $s->face_value) : 'in blanco' }}</td>
            <td class="num">{{ $s->quantity }}</td><td class="num">{{ $s->active_count }}</td><td>{{ $s->created_at->format('d.m.Y') }}</td>
            <td class="num"><a class="btn small ghost" href="/serie/{{ $s->id }}/csv">CSV dla drukarni</a> <a class="btn small ghost" target="_blank" href="/serie/{{ $s->id }}/druk">Arkusz PDF</a></td></tr>
    @empty <tr><td colspan="7" class="muted">Brak serii.</td></tr> @endforelse</tbody>
</table></div>
@endsection
