@extends('layouts.panel')
@section('title', 'Opinie Google')
@section('content')
<h1>Moduł opinii w Google</h1>
<div class="flash info">Zgodnie z zasadami Google opinie nie są nagradzane punktami ani nagrodami, a link do Google jest zawsze dostępny (bez filtrowania / „review gating”). Misje mogą dotyczyć wyłącznie wizyt lub wewnętrznych ankiet.</div>
<form method="post" action="/opinie" class="card row">@csrf
    <label style="margin:0">Opóźnienie zaproszenia po wizycie (min)</label><input type="number" name="delay_minutes" value="{{ $delay }}" style="max-width:120px">
    <label class="check"><input type="hidden" name="show_manager_link" value="0"><input type="checkbox" name="show_manager_link" value="1" @checked($company->setting('reviews.show_manager_link', true))> link „Napisz do managera”</label>
    <button class="btn small">Zapisz</button>
</form>
<div class="card table-wrap"><table class="t">
<thead><tr><th>Lokal</th><th>Link do opinii</th><th class="num">Zaproszenia (30 dni)</th><th class="num">Kliknięcia Google</th><th class="num">Kontakt z managerem</th><th>Ocena</th><th>QR do wydruku</th></tr></thead>
<tbody>@foreach ($locations as $l)
<tr><td>{{ $l->name }}</td><td>@if ($l->googleReviewUrl())<a href="{{ $l->googleReviewUrl() }}" target="_blank">otwórz</a>@else<a href="/zasoby/lokale/{{ $l->id }}">ustaw Place ID</a>@endif</td>
<td class="num">{{ $sent[$l->id] ?? 0 }}</td><td class="num">{{ $clicks[$l->id]->google ?? 0 }}</td><td class="num">{{ $clicks[$l->id]->manager ?? 0 }}</td>
<td>@if (isset($ratings[$l->id]))★ {{ number_format((float) $ratings[$l->id]->rating, 1, ',', '') }} ({{ $ratings[$l->id]->reviews_count }})@else — @endif</td>
<td>@if ($l->googleReviewUrl())<div style="width:90px">{!! $qr($l) !!}</div>@endif</td></tr>
@endforeach</tbody></table></div>
<div class="card"><h3>Wiadomości do managera</h3>
@forelse ($feedback as $f)<div class="spread" style="border-bottom:1px solid var(--border);padding:8px 0"><div><strong>{{ $f->location->name }}</strong> · <small>{{ $f->created_at->format('d.m.Y H:i') }}</small> @if ($f->contact)· {{ $f->contact }}@endif<div>{{ $f->message }}</div></div>
@unless ($f->read_at)<form method="post" action="/opinie/wiadomosci/{{ $f->id }}">@csrf<button class="btn small ghost">Przeczytane</button></form>@endunless</div>
@empty <p class="muted">Brak wiadomości.</p> @endforelse</div>
<p><a href="/raporty/reviews">Raport opinii (PDF / XLSX / CSV)</a></p>
@endsection
