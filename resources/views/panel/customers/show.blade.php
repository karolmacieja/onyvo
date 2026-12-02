@extends('layouts.panel')
@section('title', 'Klient')
@php use App\Support\Money; @endphp
@section('content')
<h1>{{ $m->user->name ?: 'Klient #'.$m->id }}</h1>
<div class="grid grid-4">
    <div class="stat"><div class="label">Punkty</div><div class="value">{{ $m->points_balance }}</div></div>
    <div class="stat"><div class="label">Pieczątki</div><div class="value">{{ $m->stamps_balance }}</div></div>
    <div class="stat"><div class="label">Wizyty</div><div class="value">{{ $m->visits_count }}</div></div>
    <div class="stat"><div class="label">Członek od</div><div class="value" style="font-size:1.1rem">{{ $m->created_at->format('d.m.Y') }}</div></div>
</div>
<div class="grid grid-2" style="margin-top:16px;">
<form method="post" action="/klienci/{{ $m->id }}" class="card">@csrf
    <h3>Profil CRM</h3>
    <p>{{ $m->user->phone }} · {{ $m->user->email }}</p>
    <p class="muted">Zgody (tylko {{ $company->name }}): e-mail {{ $m->consent_marketing_email ? '✓' : '✗' }}, SMS {{ $m->consent_marketing_sms ? '✓' : '✗' }}, push {{ $m->consent_marketing_push ? '✓' : '✗' }}</p>
    <x-field name="tags" label="Tagi (przecinki)" :value="implode(', ', $m->tags ?? [])" />
    <x-field name="birthday" label="Urodziny" type="date" :value="$m->birthday?->format('Y-m-d')" />
    <x-field name="crm_note" label="Notatka" type="textarea" :value="$m->crm_note" />
    <x-field name="status" label="Status" type="select" :options="['ACTIVE' => 'Aktywny', 'BLOCKED' => 'Zablokowany']" :value="$m->status === 'LEFT' ? 'ACTIVE' : $m->status" required />
    <button class="btn">Zapisz</button>
</form>
@if (\App\Services\Tenancy\Features::enabled($company, 'rewards.manual'))
<form method="post" action="/klienci/przyznaj" class="card">@csrf
    <input type="hidden" name="members[]" value="{{ $m->id }}">
    <h3>Przyznaj ręcznie</h3>
    <x-field name="kind" label="Co" type="select" :options="['points' => 'Punkty bonusowe', 'reward' => 'Nagroda', 'voucher' => 'Voucher promocyjny']" required />
    <div class="grid grid-2">
        <x-field name="points" label="Punkty" type="number" />
        <x-field name="reward_id" label="Nagroda" type="select" :options="$rewards->pluck('name', 'id')->all()" />
        <x-field name="location_id" label="Nagroda tylko w lokalu" type="select" :options="$locations->pluck('name', 'id')->all()" hint="Puste = zgodnie z katalogiem" />
        <x-field name="template_id" label="Voucher (PROMO)" type="select" :options="$promoTemplates->pluck('name', 'id')->all()" />
    </div>
    <x-field name="reason" label="Powód" required />
    <button class="btn">Przyznaj</button>
</form>
@endif
</div>
<div class="grid grid-2">
<div class="card"><h3>Nagrody</h3>@forelse ($m->rewards as $ur)<div>{{ $ur->reward->name }} · <x-status :status="$ur->status" /> · {{ $ur->source }} @if ($ur->reason)— {{ $ur->reason }}@endif</div>@empty<p class="muted">Brak nagród.</p>@endforelse
@if ($missions)<h3>Misje</h3>@foreach ($missions as $x)<div>{{ $x['mission']->name }}: {{ $x['progress'] }}/{{ $x['mission']->target }} @if ($x['completed'])✓@endif</div>@endforeach @endif
</div>
<div class="card"><h3>Vouchery klienta</h3>@forelse ($vouchers as $v)<div><a href="/vouchery/{{ $v->id }}" class="mono">{{ $v->code }}</a> · {{ Money::format((int) $v->balance) }} · <x-status :status="$v->status" /></div>@empty<p class="muted">Brak voucherów.</p>@endforelse</div>
</div>
<div class="card table-wrap"><h3>Historia klienta</h3>
<table class="t"><tbody>@foreach ($events as $e)<tr><td>{{ $e->occurred_at->format('d.m.Y H:i') }}</td><td>{{ \App\Support\Labels::event($e->type) }}</td><td>{{ $e->location?->name }}</td><td class="num">{{ $e->amount !== null ? Money::format((int) $e->amount) : '' }}</td></tr>@endforeach</tbody></table></div>
<div class="card"><h3>Historia zgód</h3>@forelse ($consents as $c)<div><small>{{ $c->created_at }}</small> {{ ['email' => 'E-mail', 'sms' => 'SMS', 'push' => 'Powiadomienia', 'terms' => 'Regulamin'][$c->channel] ?? $c->channel }}: {{ $c->granted ? 'udzielona' : 'wycofana' }}</div>@empty<p class="muted">Brak zmian.</p>@endforelse</div>
@endsection
