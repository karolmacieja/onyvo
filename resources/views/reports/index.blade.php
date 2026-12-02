@extends('layouts.panel')
@section('title', 'Raporty')
@section('content')
<h1>Raporty</h1>
<p class="muted">Każdy raport: podgląd na ekranie, wydruk (układ przyjazny drukarce) i zapis do pliku PDF / XLSX / CSV.@if (auth('panel')->user()->isManager()) Widzisz wyłącznie dane swoich lokali.@endif</p>
@forelse ($groups as $category => $reports)
    <div class="card"><h3>{{ $category }}</h3>
    @foreach ($reports as $r)<div class="spread" style="padding:6px 0;border-bottom:1px solid var(--border)"><a href="{{ $base }}/{{ $r::key() }}"><strong>{{ $r::title() }}</strong></a><span class="muted">{{ ['superadmin' => 'Operator', 'admin' => 'Admin sieci', 'manager' => 'Manager / kierownik zmiany'][$r::audience()] }}</span></div>@endforeach
    </div>
@empty <div class="card muted">Brak dostępnych raportów.</div> @endforelse
@if ($subscriptions->isNotEmpty())
<div class="card"><h3>Automatyczne wysyłki e-mail</h3>
@foreach ($subscriptions as $s)<div class="spread"><span>{{ \App\Reports\ReportRegistry::find($s->report_key)::title() }} · {{ \App\Models\ReportSubscription::FREQUENCIES[$s->frequency] }} · {{ strtoupper($s->format) }}@if ($s->email) · + {{ $s->email }}@endif @if ($s->last_sent_at)<small class="muted"> (ostatnio {{ $s->last_sent_at->format('d.m.Y') }})</small>@endif</span>
<form method="post" action="{{ $base === '/raporty' ? '/raporty' : '/operator/raporty' }}/wysylki/{{ $s->id }}/usun">@csrf<button class="btn small ghost">Wyłącz</button></form></div>@endforeach
</div>
@endif
@endsection
