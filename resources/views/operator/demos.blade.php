@extends('layouts.panel')
@section('title', 'Zgłoszenia demo')
@section('content')
<h1>Zgłoszenia demo</h1>
<div class="card table-wrap"><table class="t"><thead><tr><th>Data</th><th>Kontakt</th><th>Firma</th><th>Branża</th><th>Lokale</th><th>Wiadomość</th><th></th></tr></thead><tbody>
@forelse ($demos as $d)<tr><td>{{ $d->created_at->format('d.m.Y') }}</td><td>{{ $d->name }}<br>{{ $d->email }} {{ $d->phone }}</td><td>{{ $d->company }}</td><td>{{ $d->industry }}</td><td>{{ $d->locations_count }}</td><td>{{ $d->message }}</td>
<td>@if ($d->handled_at)<span class="badge ok">obsłużone</span>@else<form method="post" action="/operator/demo/{{ $d->id }}">@csrf<button class="btn small">Obsłużone</button></form>@endif</td></tr>
@empty <tr><td colspan="7" class="muted">Brak zgłoszeń.</td></tr> @endforelse</tbody></table></div>
@endsection
