@extends('layouts.tenant')
@section('title', 'Zamówienie')
@php use App\Support\Money; @endphp
@section('content')
@if ($order->status === 'PAID')
    <div class="card center-card"><div class="big-ico"><x-icon name="party-popper" size="30" /></div><h1>Dziękujemy!</h1><p>Vouchery zostały wysłane e-mailem @if ($order->vouchers->contains(fn ($v) => $v->visible_from && $v->visible_from->isFuture())) (lub zostaną wysłane w wybranym terminie)@endif.</p></div>
    @foreach ($order->vouchers as $v)@unless ($v->visible_from && $v->visible_from->isFuture())<a class="v-card" href="/v/{{ $v->public_token }}"><div class="top"><span class="name">{{ $v->template?->name ?? 'Voucher' }}</span><span class="badge">Opłacony</span></div><div class="bal">{{ Money::format((int) $v->initial_value) }}</div><small class="mono">{{ $v->code }}</small></a>@endunless @endforeach
@elseif ($order->status === 'PENDING')
    <div class="card center-card"><div class="big-ico"><x-icon name="clock" size="30" /></div><h1>Czekamy na potwierdzenie płatności…</h1><p class="muted">Strona odświeży się automatycznie.</p></div>
    <script>setTimeout(() => location.reload(), 4000)</script>
@else
    <div class="card center-card"><div class="big-ico bad"><x-icon name="circle-x" size="30" /></div><h1>Płatność nieudana</h1><p class="muted">Nic nie zostało pobrane. Możesz spróbować jeszcze raz.</p><a class="btn accent" href="/sklep">Spróbuj ponownie</a></div>
@endif
@endsection
