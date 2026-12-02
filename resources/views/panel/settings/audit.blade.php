@extends('layouts.panel')
@section('title', 'Dziennik audytu')
@section('content')
<h1>Dziennik audytu</h1>
<form class="row card"><input name="action" value="{{ request('action') }}" placeholder="Filtr akcji, np. voucher." style="max-width:260px"><button class="btn">Filtruj</button></form>
<div class="card table-wrap"><table class="t"><thead><tr><th>Czas</th><th>Akcja</th><th>Kto</th><th>Lokal</th><th>Pracownik</th><th>Obiekt</th><th>Powód</th><th>Dane</th></tr></thead><tbody>
@foreach ($logs as $l)<tr><td>{{ $l->created_at->format('d.m.Y H:i:s') }}</td><td>{{ \App\Support\Labels::audit($l->action) }}</td><td>{{ ['device' => 'Urządzenie', 'panel_user' => 'Panel', 'staff' => 'Pracownik', 'system' => 'System', 'customer' => 'Gość', 'operator' => 'Operator'][$l->actor_type] ?? $l->actor_type }}@if ($l->actor_id) #{{ $l->actor_id }}@endif</td><td>{{ $l->location?->name }}</td><td>{{ $l->staffMember?->name }}</td><td>{{ class_basename((string) $l->subject_type) }} {{ $l->subject_id }}</td><td>{{ $l->reason }}</td><td><small class="mono">{{ \Illuminate\Support\Str::limit(json_encode($l->data, JSON_UNESCAPED_UNICODE), 120) }}</small></td></tr>@endforeach
</tbody></table>{{ $logs->links('panel.pagination') }}</div>
@endsection
