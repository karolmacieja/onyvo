@extends('layouts.panel')
@section('title', $e->name)
@php use App\Support\Money; use App\Support\Labels; use App\Models\EmployeeAttendance; @endphp
@section('content')
<p><a href="/pracownicy">← Karty pracownicze</a></p>
<h1>{{ $e->name }}</h1>
<div class="grid grid-2">
<div class="card">
    <h3>Grupa świadczeń</h3>
    <form method="post" action="/pracownicy/{{ $e->id }}/grupa" class="row">@csrf
        <select name="employee_group_id" style="max-width:240px"><option value="">— brak —</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected($g->id === $e->employee_group_id)>{{ $g->name }}</option>@endforeach</select>
        <button class="btn small">Zapisz</button></form>
    @if ($e->group)<p class="muted">{{ $e->group->summary() }} · {{ $e->group->locationLabel() }}</p>@endif
    <p>Dziś: @if ($duty)<span class="badge ok">w pracy</span> <small class="muted">({{ EmployeeAttendance::SOURCES[$duty->source] }})</small>@else<span class="badge">poza pracą</span>@endif</p>
    <p>Rabaty w tym miesiącu: <strong>{{ Money::format($discountUsed) }}</strong>@if ($e->group?->monthly_discount_limit) z {{ Money::format((int) $e->group->monthly_discount_limit) }}@endif</p>
</div>
<div class="card" style="text-align:center">
    <h3>Karta pracownicza</h3>
    @if ($qr)
        <div style="width:180px;margin:0 auto">{!! $qr !!}</div>
        <div class="mono" style="font-size:1.1rem">{{ $e->card_code }}</div>
        <p class="muted">Wydana {{ $e->card_issued_at?->format('d.m.Y') }}. Link do karty w telefonie (pracownik może dodać go do ekranu głównego):</p>
        <input value="{{ $link }}" readonly onclick="this.select()" style="width:100%">
        <details style="margin-top:10px;text-align:left"><summary><strong>Dodaj do aplikacji OVYLY</strong></summary>
            <p class="muted">Pracownik otwiera w aplikacji: Konto → Karta pracownicza → Dodaj kartę i skanuje ten kod (albo wkleja link powyżej). Kod jest poufny — pokazuj go tylko temu pracownikowi.</p>
            <div style="width:160px;margin:0 auto">{!! $linkQr !!}</div>
        </details>
        <div class="row" style="justify-content:center;margin-top:10px">
            <button class="btn small ghost" onclick="window.print()">Drukuj kartę</button>
            <form method="post" action="/pracownicy/{{ $e->id }}/karta" onsubmit="return confirm('Wydać nową kartę? Obecny kod i link przestaną działać.')">@csrf<button class="btn small ghost">Wydaj nową (zgubiona)</button></form>
            <form method="post" action="/pracownicy/{{ $e->id }}/karta/uniewaznij" onsubmit="return confirm('Unieważnić kartę?')">@csrf<button class="btn small danger">Unieważnij</button></form>
        </div>
    @elseif ($e->employee_group_id)
        <form method="post" action="/pracownicy/{{ $e->id }}/karta">@csrf<button class="btn">Wydaj kartę pracowniczą</button></form>
    @else
        <p class="muted">Przypisz grupę świadczeń, aby wydać kartę.</p>
    @endif
</div>
</div>

<h2>Dni pracy (±30 dni)</h2>
<div class="card">@forelse ($attendance->groupBy(fn ($a) => $a->work_date->toDateString()) as $date => $rows)
    <span class="badge {{ $date === today()->toDateString() ? 'ok' : '' }}" title="{{ $rows->map(fn ($r) => EmployeeAttendance::SOURCES[$r->source])->implode(', ') }}">{{ \Illuminate\Support\Carbon::parse($date)->format('d.m') }}</span>
@empty<span class="muted">Brak dni pracy — ustaw je w <a href="/pracownicy/grafik">grafiku</a>.</span>@endforelse</div>

<h2>Historia świadczeń</h2>
<div class="card table-wrap"><table class="t"><thead><tr><th>Czas</th><th>Lokal</th><th>Rodzaj</th><th class="num">Rachunek</th><th class="num">Posiłek</th><th class="num">Rabat</th><th class="num">Zapłacił</th><th>Rachunek POS</th><th>Obsłużył(a)</th><th></th></tr></thead><tbody>
@forelse ($benefits as $b)
<tr><td>{{ $b->created_at->format('d.m.Y H:i') }}</td><td>{{ $b->location?->name }}</td><td>{{ Labels::benefit($b->type) }}@if ($b->type !== 'VOID') <small class="muted">{{ $b->on_duty ? 'w pracy' : 'poza pracą' }}</small>@endif</td>
<td class="num">{{ Money::format((int) $b->bill_total) }}</td><td class="num">{{ $b->meal_amount ? Money::format((int) $b->meal_amount) : '—' }}</td>
<td class="num">{{ $b->discount_amount ? Money::format((int) $b->discount_amount) : '—' }}</td><td class="num">{{ Money::format((int) $b->payable) }}</td>
<td>{{ $b->pos_receipt_number }}</td><td>{{ $b->servedBy?->name }}</td>
<td>@if ($b->type !== 'VOID' && ! $b->voided())<details><summary>Storno</summary><form method="post" action="/pracownicy/swiadczenia/{{ $b->id }}/storno" class="row">@csrf<input name="reason" placeholder="Powód" required style="max-width:140px"><button class="btn small danger">Anuluj</button></form></details>@endif</td></tr>
@empty <tr><td colspan="10" class="muted">Brak świadczeń.</td></tr> @endforelse
</tbody></table></div>
@endsection
