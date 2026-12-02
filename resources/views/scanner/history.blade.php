@extends('layouts.scanner')
@section('title', 'Historia')
@php use App\Support\Money; @endphp
@section('content')
<h1>Historia zmiany</h1>
<div class="card"><h3>Vouchery</h3>
@forelse ($voucherTx as $t)
    <div style="border-bottom:1px solid var(--border);padding:8px 0">
        <div class="spread"><span><strong>{{ \App\Support\Labels::voucherTx($t->type->value) }}</strong> <span class="mono">…{{ substr($t->voucher->code_normalized, -4) }}</span> · {{ $t->created_at->format('H:i') }}</span><strong>{{ Money::format((int) $t->amount) }}</strong></div>
        <small class="muted">{{ $t->staffMember?->name }} · POS {{ $t->currentReceiptNumber() }} @if ($t->payment_method)· {{ \App\Support\Labels::payment($t->payment_method) }}@endif</small>
        @if ($t->type->value === 'REDEEM' && ! in_array($t->id, $voidedIds))
            <details><summary>Storno / korekta</summary>
            <form method="post" action="/storno/{{ $t->id }}" class="row">@csrf<input name="reason" placeholder="Powód" required><input name="manager_pin" type="password" inputmode="numeric" placeholder="PIN managera (po 15 min)"><button class="btn small danger">Storno</button></form>
            <a class="btn small ghost" href="/potwierdzenie/{{ $t->id }}">Potwierdzenie</a></details>
        @elseif (in_array($t->id, $voidedIds))<span class="badge danger">anulowano</span>@endif
    </div>
@empty <p class="muted">Brak operacji.</p> @endforelse
</div>
<div class="card"><h3>Lojalność</h3>
@forelse ($loyaltyTx as $t)<div class="spread"><span>{{ \App\Support\Labels::loyaltyTx($t->type) }} · {{ $t->membership->user->name ?: 'klient' }} · {{ $t->created_at->format('H:i') }}</span><span>{{ $t->points }} pkt / {{ $t->stamps }} piecz.</span></div>
@empty <p class="muted">Brak operacji.</p> @endforelse
</div>
@endsection
