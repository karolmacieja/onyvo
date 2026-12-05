@extends('layouts.panel')
@section('title', 'Karty pracownicze')
@php use App\Models\EmployeeAttendance; @endphp
@section('content')
<div class="spread"><h1>Karty pracownicze</h1><a class="btn ghost" href="/pracownicy/grafik"><x-icon name="calendar-days" size="18" />Grafik pracy</a></div>
<p class="muted">Pracownik pokazuje kartę (QR w telefonie albo wydruk), kelner skanuje ją w skanerze. W dniu pracy system nalicza posiłek pracowniczy i rabat „w pracy”, w pozostałe dni rabat „poza pracą” — wg grupy świadczeń. „W pracy” = dzień w grafiku, logowanie PIN-em do skanera albo potwierdzenie managera.</p>
@unless ($hasGroups)
    <div class="flash info">Najpierw utwórz grupę świadczeń (np. Sala, Kuchnia) w <a href="/zasoby/grupy-pracownicze">Grupach świadczeń</a>.</div>
@endunless
<div class="card table-wrap"><table class="t"><thead><tr><th>Pracownik</th><th>Grupa świadczeń</th><th>Karta</th><th>Dziś</th><th></th></tr></thead><tbody>
@forelse ($employees as $e)
<tr>
    <td><a href="/pracownicy/{{ $e->id }}"><strong>{{ $e->name }}</strong></a> @unless ($e->active)<span class="badge danger">zablokowany</span>@endunless<br><small class="muted">{{ $e->email }} {{ $e->phone }}</small></td>
    <td><form method="post" action="/pracownicy/{{ $e->id }}/grupa" class="row">@csrf
        <select name="employee_group_id" onchange="this.form.submit()" style="max-width:200px"><option value="">— brak (bez świadczeń) —</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected($g->id === $e->employee_group_id)>{{ $g->name }}</option>@endforeach</select>
        <noscript><button class="btn small">Zapisz</button></noscript></form></td>
    <td>@if ($e->hasCard())<span class="mono">{{ $e->card_code }}</span>@else<span class="muted">nie wydano</span>@endif</td>
    <td>@if (isset($onDuty[$e->id]))<span class="badge ok">w pracy</span> <small class="muted">{{ EmployeeAttendance::SOURCES[$onDuty[$e->id]] ?? '' }}</small>@else<span class="badge">poza pracą</span>@endif</td>
    <td>@if ($e->employee_group_id && ! $e->hasCard())<form method="post" action="/pracownicy/{{ $e->id }}/karta">@csrf<button class="btn small">Wydaj kartę</button></form>@else<a class="btn small ghost" href="/pracownicy/{{ $e->id }}">Szczegóły</a>@endif</td>
</tr>
@empty <tr><td colspan="5" class="muted">Brak pracowników.</td></tr> @endforelse
</tbody></table></div>
<form method="post" action="/pracownicy" class="card row">@csrf
    <input name="name" placeholder="Imię i nazwisko" required style="max-width:220px"><input name="phone" placeholder="Telefon" style="max-width:150px"><input name="email" type="email" placeholder="E-mail (opcjonalnie)" style="max-width:200px">
    <select name="employee_group_id" style="max-width:180px"><option value="">Grupa…</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select>
    <button class="btn">Dodaj pracownika</button></form>
<p class="muted">Kelnerzy i managerowie z zakładki <a href="/personel">Zespół</a> są tu automatycznie — wystarczy przypisać grupę i wydać kartę.</p>
@endsection
