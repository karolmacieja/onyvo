@extends('layouts.panel')
@section('title', 'Dokumenty')
@php use App\Support\Money; @endphp
@section('content')
<h1>Dokumenty sprzedaży</h1>
<p class="muted">MPV: nota księgowa (B2B) / potwierdzenie sprzedaży (B2C) — bez VAT i fiskalizacji przy sprzedaży. SPV: faktura VAT (Fakturownia → KSeF) lub paragon z POS. PROMO: bez dokumentów. Zwroty: korekty.</p>
<form class="row card" method="get"><select name="type" style="max-width:260px"><option value="">Wszystkie</option>@foreach (['NOTE' => 'Noty księgowe', 'CONFIRMATION' => 'Potwierdzenia', 'INVOICE' => 'Faktury', 'CORRECTION' => 'Korekty', 'INTERCOMPANY_NOTE' => 'Noty clearingowe'] as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select><button class="btn">Filtruj</button></form>
<div class="card table-wrap"><table class="t">
<thead><tr><th>Data</th><th>Rodzaj</th><th>Numer</th><th>Spółka</th><th>Nabywca</th><th class="num">Kwota</th><th class="num">VAT</th><th>KSeF</th><th></th></tr></thead>
<tbody>@forelse ($documents as $d)
<tr><td>{{ $d->created_at->format('d.m.Y') }}</td><td>{{ $d->typeLabel() }}</td><td>{{ $d->number }}</td><td>{{ $d->legalEntity?->name }}</td><td>{{ $d->buyer_name }} {{ $d->buyer_nip }}</td><td class="num">{{ Money::format((int) $d->gross_amount) }}</td><td class="num">{{ $d->vat_rate ? Money::format((int) $d->vat_amount) : '—' }}</td><td>{{ $d->ksef_status }}</td><td><a href="/dokumenty/{{ $d->id }}/pdf" target="_blank">PDF</a></td></tr>
@empty <tr><td colspan="9" class="muted">Brak dokumentów.</td></tr> @endforelse</tbody></table>
{{ $documents->links('panel.pagination') }}</div>
@endsection
