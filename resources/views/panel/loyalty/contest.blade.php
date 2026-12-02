@extends('layouts.panel')
@section('title', $contest->name)
@section('content')
<div class="spread"><h1>{{ $contest->name }} <x-status :status="$contest->status" /></h1>
@if ($contest->status === 'ACTIVE')<form method="post" action="/konkursy/{{ $contest->id }}/rozstrzygnij" onsubmit="return confirm('Rozstrzygnąć konkurs i wydać nagrody?')">@csrf<button class="btn accent">Rozstrzygnij</button></form>@endif</div>
<p class="muted">{{ $contest->rules }}</p>
<div class="card table-wrap"><table class="t"><thead><tr><th>Miejsce</th><th>Klient</th><th class="num">Wynik</th><th class="num">Losy</th><th>Nagroda</th></tr></thead><tbody>
@forelse ($contest->entries as $e)<tr><td>{{ $e->is_winner ? '🏆 '.$e->rank : '' }}</td><td>{{ $e->membership->user->displayName() }}</td><td class="num">{{ $e->score }}</td><td class="num">{{ $e->tickets }}</td><td>{{ $e->prize ? json_encode($e->prize) : '' }}</td></tr>
@empty <tr><td colspan="5" class="muted">Brak zgłoszeń.</td></tr> @endforelse</tbody></table></div>
@endsection
