@extends('layouts.panel')
@section('title', 'Vouchery')
@php use App\Support\Money; @endphp
@section('content')
<div class="spread"><h1>Vouchery</h1>
    @if (\App\Services\Tenancy\Features::enabled($company, 'vouchers.promo'))<a class="btn accent" href="/promo">Wydanie konkursowe (0 zł)</a>@endif
</div>
<form class="card row" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Kod, e-mail, telefon" style="max-width:260px">
    <select name="status" style="max-width:200px"><option value="">Status</option>@foreach (\App\Enums\VoucherStatus::cases() as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach</select>
    <select name="tax_mode" style="max-width:140px"><option value="">Typ</option>@foreach (['MPV', 'SPV', 'PROMO'] as $t)<option @selected(request('tax_mode') === $t)>{{ $t }}</option>@endforeach</select>
    <select name="channel" style="max-width:170px"><option value="">Kanał</option>@foreach (['ONLINE' => 'Sklep WWW', 'STATIONARY' => 'Lokal cyfrowy', 'PAPER' => 'Papierowy', 'LEGACY' => 'Migracja', 'PROMO' => 'Promo'] as $k => $l)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $l }}</option>@endforeach</select>
    <button class="btn">Filtruj</button>
</form>
<div class="card table-wrap">
<table class="t">
    <thead><tr><th>Kod</th><th>Rodzaj</th><th>Typ</th><th>Kanał</th><th>Status</th><th class="num">Wartość</th><th class="num">Saldo</th><th>Wystawiony w</th><th>Ważny do</th></tr></thead>
    <tbody>
    @forelse ($vouchers as $v)
        <tr>
            <td><a href="/vouchery/{{ $v->id }}" class="mono">{{ $v->code }}</a></td>
            <td>{{ $v->template?->name ?? '—' }}</td><td>{{ $v->tax_mode->value }}</td><td>{{ \App\Support\Labels::channel($v->channel) }}</td>
            <td><x-status :status="$v->status" /></td>
            <td class="num">{{ Money::format((int) $v->initial_value) }}</td><td class="num">{{ Money::format((int) $v->balance) }}</td>
            <td>{{ $v->issuingLocation?->name }}</td><td>{{ $v->expires_at?->format('d.m.Y') }}</td>
        </tr>
    @empty <tr><td colspan="9" class="muted">Brak voucherów.</td></tr> @endforelse
    </tbody>
</table>
{{ $vouchers->links('panel.pagination') }}
</div>
@endsection
