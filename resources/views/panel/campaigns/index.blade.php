@extends('layouts.panel')
@section('title', 'Kampanie')
@section('content')
<h1>Kampanie marketingowe</h1>
<p class="muted">Wiadomości trafiają wyłącznie do klientów z aktywną zgodą dla {{ $company->name }} w danym kanale. Pozostali są automatycznie pomijani.</p>
<div class="card table-wrap"><table class="t"><thead><tr><th>Kampania</th><th>Kanał</th><th>Status</th><th>Termin</th><th class="num">Odbiorcy</th><th class="num">Pominięci</th><th></th></tr></thead><tbody>
@forelse ($campaigns as $c)<tr><td>{{ $c->name }}</td><td>{{ $c->channel }}</td><td><x-status :status="$c->status" /></td><td>{{ ($c->sent_at ?? $c->scheduled_at)?->format('d.m.Y H:i') }}</td><td class="num">{{ $c->recipients_count }}</td><td class="num">{{ $c->skipped_count }}</td>
<td>@if (in_array($c->status, ['DRAFT', 'SCHEDULED']))<form method="post" action="/kampanie/{{ $c->id }}/wyslij" onsubmit="return confirm('Wysłać teraz?')">@csrf<button class="btn small">Wyślij</button></form>@endif</td></tr>
@empty <tr><td colspan="7" class="muted">Brak kampanii.</td></tr> @endforelse</tbody></table></div>
<form method="post" action="/kampanie" class="card" style="max-width:760px">@csrf<h3>Nowa kampania</h3>
    <x-field name="name" label="Nazwa" required />
    <x-field name="channel" label="Kanał" type="select" :options="['email' => 'E-mail', 'sms' => 'SMS', 'push' => 'Web Push']" required />
    <x-field name="subject" label="Temat / tytuł" />
    <x-field name="body" label="Treść" type="textarea" required />
    <div class="grid grid-3">
        <x-field name="rfm" label="Segment RFM" type="select" :options="$segments" />
        <x-field name="tag" label="Tag klienta" />
        <x-field name="inactive_days" label="Nieaktywni od (dni)" type="number" hint="Reaktywacja powracających gości" />
    </div>
    <x-field name="scheduled_at" label="Zaplanuj na" type="datetime-local" />
    <div class="row"><button class="btn ghost" name="action" value="draft">Zapisz szkic</button><button class="btn ghost" name="action" value="schedule">Zaplanuj</button><button class="btn" name="action" value="send">Wyślij teraz</button></div>
</form>
@endsection
