@extends('layouts.tenant')
@section('title', 'Zamówienie')
@php use App\Support\Money; @endphp
@section('content')
@if ($order->status === 'PAID')
    <div class="card" style="text-align:center"><div class="badge ok">OPŁACONE</div><h1>Dziękujemy!</h1><p>Vouchery zostały wysłane e-mailem @if ($order->vouchers->contains(fn ($v) => $v->visible_from && $v->visible_from->isFuture())) (lub zostaną wysłane w wybranym terminie)@endif.</p></div>
    @foreach ($order->vouchers as $v)@unless ($v->visible_from && $v->visible_from->isFuture())<a class="card" style="display:block" href="/v/{{ $v->public_token }}">{{ $v->template?->name }} · {{ Money::format((int) $v->initial_value) }} · <span class="mono">{{ $v->code }}</span></a>@endunless @endforeach
@elseif ($order->status === 'PENDING')
    <div class="card"><h1>Czekamy na potwierdzenie płatności…</h1><p class="muted">Strona odświeży się automatycznie.</p></div>
    <script>setTimeout(() => location.reload(), 4000)</script>
@else
    <div class="card"><h1>Płatność nieudana</h1><a class="btn" href="/sklep">Spróbuj ponownie</a></div>
@endif
@endsection
