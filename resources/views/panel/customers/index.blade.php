@extends('layouts.panel')
@section('title', 'Klienci')
@php $f = fn ($x) => \App\Services\Tenancy\Features::enabled($company, $x); @endphp
@section('content')
<h1>Klienci</h1>
<p class="muted">Widzisz wyłącznie klientów, którzy dołączyli do programu {{ $company->name }} (wizyta, zakup lub rejestracja). Dane i zgody z innych sieci OVYLY nie są tu dostępne.</p>
<form class="card row" method="get">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Imię, e-mail, telefon" style="max-width:260px">
    <input name="tag" value="{{ request('tag') }}" placeholder="Tag (np. VIP)" style="max-width:140px">
    @if ($f('crm'))<select name="segment" style="max-width:220px"><option value="">Segment RFM</option>@foreach (\App\Services\Crm\Segments::LABELS as $k => $l)<option value="{{ $k }}" @selected(request('segment') === $k)>{{ $l }}</option>@endforeach</select>@endif
    <button class="btn">Szukaj</button>
</form>
<form method="post" action="/klienci/przyznaj" id="awardForm">@csrf
<div class="card table-wrap"><table class="t">
<thead><tr>@if ($f('rewards.manual'))<th><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)"></th>@endif<th>Klient</th><th>Kontakt</th><th class="num">Punkty</th><th class="num">Pieczątki</th><th class="num">Wizyty</th><th>Ostatnia wizyta</th>@if ($f('crm'))<th>Segment</th>@endif<th>Tagi</th></tr></thead>
<tbody>@forelse ($members as $m)
<tr>@if ($f('rewards.manual'))<td><input class="pick" type="checkbox" name="members[]" value="{{ $m->id }}"></td>@endif
<td><a href="/klienci/{{ $m->id }}">{{ $m->user->name ?: 'Klient #'.$m->id }}</a> @if ($m->status !== 'ACTIVE')<x-status :status="$m->status" />@endif</td>
<td>{{ $m->user->phone }} {{ $m->user->email }}</td><td class="num">{{ $m->points_balance }}</td><td class="num">{{ $m->stamps_balance }}</td><td class="num">{{ $m->visits_count }}</td>
<td>{{ $m->last_visit_at?->format('d.m.Y') }}</td>@if ($f('crm'))<td>{{ \App\Services\Crm\Segments::LABELS[$rfm[$m->id]['segment'] ?? 'other'] }}</td>@endif<td>{{ implode(', ', $m->tags ?? []) }}</td></tr>
@empty <tr><td colspan="9" class="muted">Brak klientów.</td></tr> @endforelse</tbody></table>
{{ $members->links('panel.pagination') }}</div>
@if ($f('rewards.manual'))
<div class="card">
    <h3>Ręczne przyznanie zaznaczonym klientom</h3>
    <div class="grid grid-4">
        <x-field name="kind" label="Co" type="select" :options="['points' => 'Punkty', 'reward' => 'Nagroda', 'voucher' => 'Voucher promocyjny']" required />
        <x-field name="points" label="Punkty" type="number" />
        <x-field name="reward_id" label="Nagroda" type="select" :options="$rewards->pluck('name', 'id')->all()" />
        <x-field name="template_id" label="Voucher (PROMO)" type="select" :options="$promoTemplates->pluck('name', 'id')->all()" />
    </div>
    <x-field name="reason" label="Powód (obowiązkowy, trafia do audytu)" required placeholder="np. rekompensata, prezent urodzinowy, VIP, wygrana w konkursie" />
    <button class="btn">Przyznaj</button>
</div>
@endif
</form>
@endsection
