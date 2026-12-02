@extends('layouts.panel')
@section('title', 'Konkursy')
@section('content')
<h1>Konkursy</h1>
<div class="card table-wrap"><table class="t">
<thead><tr><th>Konkurs</th><th>Tryb</th><th>Udział</th><th>Termin</th><th class="num">Zgłoszenia</th><th>Status</th></tr></thead>
<tbody>@forelse ($contests as $c)<tr><td><a href="/konkursy/{{ $c->id }}">{{ $c->name }}</a></td><td>{{ $c->mode === 'DRAW' ? 'losowanie' : 'ranking' }}</td><td>{{ ['OPT_IN' => 'zgłoszenie w aplikacji', 'VISITS' => 'każda wizyta = los', 'SPEND' => 'kwota wydatków'][$c->entry_rule] }}</td><td>{{ $c->starts_at->format('d.m') }} – {{ $c->ends_at->format('d.m.Y') }}</td><td class="num">{{ $c->entries_count }}</td><td><x-status :status="$c->status" /></td></tr>
@empty <tr><td colspan="6" class="muted">Brak konkursów.</td></tr> @endforelse</tbody></table></div>
<form method="post" action="/konkursy" class="card" style="max-width:760px">@csrf
    <h3>Nowy konkurs</h3>
    <x-field name="name" label="Nazwa" required />
    <x-field name="rules" label="Zasady udziału" type="textarea" />
    <div class="grid grid-2">
        <x-field name="mode" label="Wyłanianie zwycięzców" type="select" :options="['DRAW' => 'Losowanie (ważone losami)', 'RANKING' => 'Ranking (najwyższy wynik)']" required />
        <x-field name="entry_rule" label="Zgłoszenia" type="select" :options="['OPT_IN' => 'Zgłoszenie w aplikacji', 'VISITS' => 'Każda wizyta = los', 'SPEND' => 'Suma wydatków']" required />
        <x-field name="starts_at" label="Start" type="datetime-local" required />
        <x-field name="ends_at" label="Koniec" type="datetime-local" required />
        <x-field name="winners_count" label="Liczba zwycięzców" type="number" value="1" required />
        <x-field name="prize_kind" label="Nagroda" type="select" :options="['REWARD' => 'Nagroda z katalogu', 'VOUCHER' => 'Voucher konkursowy', 'POINTS' => 'Punkty']" required />
        <x-field name="prize_reward_id" label="Nagroda z katalogu" type="select" :options="$rewards" />
        <x-field name="prize_voucher_template_id" label="Voucher (PROMO)" type="select" :options="$templates" />
        <x-field name="prize_points" label="Punkty" type="number" />
    </div>
    <button class="btn">Utwórz</button>
</form>
@endsection
