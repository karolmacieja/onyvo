@extends('layouts.panel')
@section('title', 'Rozliczenia')
@php use App\Support\Money; @endphp
@section('content')
<div class="spread"><h1>Rozliczenia abonamentów — {{ $period }}</h1>
<form method="post" action="/operator/rozliczenia" class="row">@csrf<input type="month" name="period" value="{{ $period }}"><button class="btn">Nalicz opłaty</button></form></div>
<div class="card table-wrap"><table class="t"><thead><tr><th>Sieć</th><th class="num">Baza</th><th class="num">Użytkownicy</th><th class="num">Za użytkowników</th><th class="num">Dodatki</th><th class="num">Rabat</th><th class="num">Razem</th><th>Status</th><th></th></tr></thead><tbody>
@forelse ($periods as $p)<tr><td>{{ $p->company->name }}</td><td class="num">{{ Money::format((int) $p->base_fee) }}</td><td class="num">{{ $p->active_users }}</td><td class="num">{{ Money::format((int) $p->users_fee) }}</td><td class="num">{{ Money::format((int) $p->addons_fee) }}</td><td class="num">{{ Money::format(-(int) $p->discount) }}</td><td class="num"><strong>{{ Money::format((int) $p->total) }}</strong></td><td><x-status :status="$p->status" /></td>
<td>@if ($p->status !== 'PAID')<form method="post" action="/operator/rozliczenia/{{ $p->id }}/oplacone">@csrf<button class="btn small ghost">Opłacone</button></form>@endif</td></tr>
@empty <tr><td colspan="9" class="muted">Brak naliczeń dla tego okresu.</td></tr> @endforelse</tbody></table></div>
@endsection
