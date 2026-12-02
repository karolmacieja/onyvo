@extends('layouts.panel')
@section('title', 'Karty fizyczne')
@section('content')
<h1>Fizyczne karty lojalnościowe</h1>
<p class="muted">Wygeneruj numery do druku (QR / kod kreskowy). Karta zostaje przypisana do klienta przy pierwszym zeskanowaniu w skanerze razem z jego numerem telefonu lub w aplikacji.</p>
<div class="row"><form method="post" action="/karty" class="row">@csrf<input type="number" name="quantity" value="100" style="max-width:120px"><button class="btn">Generuj numery</button></form><a class="btn ghost" href="/karty/csv">CSV nieprzypisanych</a></div>
<div class="card table-wrap" style="margin-top:12px;"><table class="t"><thead><tr><th>Numer</th><th>Klient</th><th>Status</th><th></th></tr></thead><tbody>
@foreach ($cards as $c)<tr><td class="mono">{{ $c->number }}</td><td>{{ $c->membership?->user?->displayName() }}</td><td><x-status :status="$c->status" /></td><td><form method="post" action="/karty/{{ $c->id }}/blokada">@csrf<button class="btn small ghost">{{ $c->status === 'BLOCKED' ? 'Odblokuj' : 'Zablokuj' }}</button></form></td></tr>@endforeach
</tbody></table>{{ $cards->links('panel.pagination') }}</div>
@endsection
