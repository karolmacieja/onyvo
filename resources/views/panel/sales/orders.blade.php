@extends('layouts.panel')
@section('title', 'Zamówienia online')
@php use App\Support\Money; @endphp
@section('content')
<h1>Zamówienia ze sklepu WWW</h1>
<div class="card table-wrap"><table class="t">
<thead><tr><th>Data</th><th>Kupujący</th><th>NIP</th><th class="num">Kwota</th><th>Vouchery</th><th>Status</th><th></th></tr></thead>
<tbody>@forelse ($orders as $o)
<tr><td>{{ $o->created_at->format('d.m.Y H:i') }}</td><td>{{ $o->buyer_name }} {{ $o->buyer_email }}</td><td>{{ $o->buyer_nip }}</td><td class="num">{{ Money::format((int) $o->amount) }}</td><td>{{ $o->vouchers_count }}</td><td><x-status :status="$o->status" /></td><td><a href="/zamowienia/{{ $o->id }}">Szczegóły</a></td></tr>
@empty <tr><td colspan="7" class="muted">Brak zamówień.</td></tr> @endforelse</tbody></table>
{{ $orders->links('panel.pagination') }}</div>
@endsection
