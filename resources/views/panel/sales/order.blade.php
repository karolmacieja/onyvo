@extends('layouts.panel')
@section('title', 'Zamówienie')
@php use App\Support\Money; @endphp
@section('content')
<h1>Zamówienie {{ substr($order->uuid, 0, 8) }} <x-status :status="$order->status" /></h1>
<div class="card"><table class="t"><tbody>
<tr><th>Kwota</th><td>{{ Money::format((int) $order->amount) }}</td></tr>
<tr><th>Kupujący</th><td>{{ $order->buyer_name }} · {{ $order->buyer_email }} @if ($order->buyer_nip)· NIP {{ $order->buyer_nip }} ({{ $order->buyer_company }})@endif</td></tr>
<tr><th>Bramka</th><td>{{ $order->gateway?->provider }} · ref {{ $order->gateway_ref }}</td></tr>
<tr><th>Opłacone</th><td>{{ $order->paid_at?->format('d.m.Y H:i') ?? '—' }}</td></tr>
</tbody></table></div>
<div class="card"><h3>Vouchery</h3>@forelse ($order->vouchers as $v)<div><a href="/vouchery/{{ $v->id }}" class="mono">{{ $v->code }}</a> · {{ Money::format((int) $v->initial_value) }} · <x-status :status="$v->status" /></div>@empty<p class="muted">Brak (zamówienie nieopłacone).</p>@endforelse</div>
@endsection
