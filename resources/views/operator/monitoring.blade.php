@extends('layouts.panel')
@section('title', 'Monitoring')
@section('content')
<h1>Monitoring techniczny</h1>
<p><a href="/operator/raporty/platform-monitoring">Raport zbiorczy (PDF/XLSX/CSV)</a></p>
<div class="grid grid-2">
<div class="card table-wrap"><h3>Wiadomości (e-mail / SMS / push)</h3><table class="t"><tbody>
@foreach ($messages as $m)<tr><td>{{ $m->created_at->format('d.m H:i') }}</td><td>{{ strtoupper($m->channel) === 'SMS' ? 'SMS' : ucfirst($m->channel) }}</td><td>{{ $m->kind }}</td><td>{{ \Illuminate\Support\Str::mask($m->recipient, '*', 3, 6) }}</td><td><x-status :status="$m->status" /></td><td class="muted">{{ \Illuminate\Support\Str::limit($m->error, 60) }}</td></tr>@endforeach
</tbody></table></div>
<div class="card table-wrap"><h3>Integracje (bramki, iD POS, Google, KSeF)</h3><table class="t"><tbody>
@foreach ($integrations as $i)<tr><td>{{ $i->created_at->format('d.m H:i') }}</td><td>{{ $i->integration }}</td><td>{{ $i->event }}</td><td>{!! $i->success ? '<span class="badge ok">OK</span>' : '<span class="badge danger">błąd</span>' !!}</td><td class="muted">{{ \Illuminate\Support\Str::limit($i->message, 60) }}</td></tr>@endforeach
</tbody></table></div>
</div>
@endsection
