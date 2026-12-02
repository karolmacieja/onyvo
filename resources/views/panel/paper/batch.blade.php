@extends('layouts.panel')
@section('title', 'Import #'.$batch->id)
@php use App\Support\Money; @endphp
@section('content')
<div class="spread"><h1>Import #{{ $batch->id }} <x-status :status="$batch->status" /></h1>
<div class="row">
    @if ($batch->status === 'DRY_RUN' && empty($batch->errors))
        <form method="post" action="/import/{{ $batch->id }}/zatwierdz">@csrf<button class="btn accent">Zatwierdź import ({{ $batch->rows_valid }})</button></form>
    @endif
    @if ($batch->status === 'COMMITTED')
        <form method="post" action="/import/{{ $batch->id }}/cofnij" onsubmit="return confirm('Cofnąć cały import?')">@csrf<button class="btn danger">Cofnij paczkę</button></form>
    @endif
</div></div>
<p>{{ $batch->filename }} · {{ $batch->mode === 'IN_CIRCULATION' ? 'Tryb A (w obiegu)' : 'Tryb B (pula blankietów)' }} · wierszy: {{ $batch->rows_total }}, poprawnych: {{ $batch->rows_valid }}</p>
@if (! empty($batch->errors))
<div class="card"><h3>Błędy ({{ count($batch->errors) }}) — popraw plik i wgraj ponownie</h3>
<table class="t"><thead><tr><th>Wiersz</th><th>Kod</th><th>Błąd</th></tr></thead><tbody>
@foreach ($batch->errors as $e)<tr><td>{{ $e['line'] }}</td><td class="mono">{{ $e['code'] }}</td><td>{{ $e['error'] }}</td></tr>@endforeach
</tbody></table></div>
@endif
<div class="card table-wrap"><h3>Podgląd</h3>
<table class="t"><thead><tr><th>Kod</th><th>Typ</th><th class="num">Wartość</th><th class="num">Saldo</th><th>Ważny do</th><th>Zasięg</th><th>Notatka</th></tr></thead><tbody>
@foreach (array_slice($batch->payload ?? [], 0, 300) as $r)
<tr><td class="mono">{{ $r['code'] }}</td><td>{{ $r['tax_mode'] }}{{ $r['vat_rate'] ? ' '.$r['vat_rate'].'%' : '' }}</td><td class="num">{{ Money::format($r['initial_value']) }}</td><td class="num">{{ Money::format($r['remaining_value']) }}</td><td>{{ $r['expires_at'] }}</td><td>{{ $r['scope_codes'] ? implode(', ', $r['scope_codes']) : 'cała sieć' }}</td><td>{{ $r['note'] }}</td></tr>
@endforeach
</tbody></table></div>
@endsection
