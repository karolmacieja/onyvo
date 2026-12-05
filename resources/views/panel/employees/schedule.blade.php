@extends('layouts.panel')
@section('title', 'Grafik pracy')
@php $names = ['pon', 'wt', 'śr', 'czw', 'pt', 'sob', 'nd']; @endphp
@section('content')
<div class="spread"><h1>Grafik pracy</h1>
<div class="row"><a class="btn small ghost" href="?tydzien={{ $start->copy()->subWeek()->toDateString() }}">← poprzedni</a><strong>{{ $start->format('d.m') }} – {{ $start->copy()->addDays(6)->format('d.m.Y') }}</strong><a class="btn small ghost" href="?tydzien={{ $start->copy()->addWeek()->toDateString() }}">następny →</a></div></div>
<p class="muted">Zaznacz dni pracy. W te dni karta pracownicza daje posiłek pracowniczy i rabat „w pracy”. Kelnerzy są „w pracy” także automatycznie po zalogowaniu PIN-em do skanera, a manager może potwierdzić obecność w skanerze (oznaczone kropką — nie zmienia ich ten formularz).</p>
<form method="post" action="/pracownicy/grafik" class="card table-wrap">@csrf
<input type="hidden" name="week" value="{{ $start->toDateString() }}">
<table class="t"><thead><tr><th>Pracownik</th>@foreach ($days as $i => $d)<th style="text-align:center">{{ $names[$i] }}<br><small>{{ $d->format('d.m') }}</small></th>@endforeach</tr></thead><tbody>
@forelse ($employees as $e)
<tr><td>{{ $e->name }}</td>
@foreach ($days as $d)
    @php $src = $cells[$e->id][$d->toDateString()] ?? []; @endphp
    <td style="text-align:center"><input type="checkbox" name="days[{{ $e->id }}][]" value="{{ $d->toDateString() }}" @checked(in_array('SCHEDULE', $src, true)) aria-label="{{ $e->name }} {{ $d->format('d.m') }}">@if (array_diff($src, ['SCHEDULE']))<span title="obecność potwierdzona w skanerze" style="color:var(--ok)"> ●</span>@endif</td>
@endforeach</tr>
@empty <tr><td colspan="8" class="muted">Brak pracowników z grupą świadczeń. Przypisz grupy w <a href="/pracownicy">Kartach pracowniczych</a>.</td></tr> @endforelse
</tbody></table>
@if ($employees->isNotEmpty())<button class="btn">Zapisz grafik tygodnia</button>@endif
</form>
@endsection
