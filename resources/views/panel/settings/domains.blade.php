@extends('layouts.panel')
@section('title', 'Domeny')
@section('content')
<h1>Domeny</h1>
<div class="card"><strong>Subdomena (zawsze aktywna):</strong> <a href="https://{{ $subdomain }}" target="_blank">{{ $subdomain }}</a> — sklep z voucherami i aplikacja PWA gości.</div>
<div class="card">
<h3>Własna domena (płatny dodatek)</h3>
@if (! $hasAddon)<p class="muted">Dodatek „własna domena” nie jest aktywny. Skontaktuj się z operatorem OVYLY.</p>@else
<p>Ustaw u swojego dostawcy DNS rekord <strong>CNAME</strong>: <code>klub.twojadomena.pl → {{ $cname }}</code>, a następnie kliknij „Sprawdź”. Certyfikat SSL zostanie wystawiony automatycznie (DirectAdmin + Let's Encrypt lub Cloudflare for SaaS).</p>
<table class="t"><tbody>@foreach ($domains as $d)<tr><td>{{ $d->hostname }}</td><td><x-status :status="$d->status" /></td><td class="muted">{{ $d->last_error }}</td>
<td><form method="post" action="/domeny/{{ $d->id }}/sprawdz" class="inline-form">@csrf<button class="btn small">Sprawdź</button></form> <form method="post" action="/domeny/{{ $d->id }}/usun" class="inline-form" onsubmit="return confirm('Odłączyć domenę?')">@csrf<button class="btn small ghost">Odłącz</button></form></td></tr>@endforeach</tbody></table>
<form method="post" action="/domeny" class="row" style="margin-top:10px">@csrf<input name="hostname" placeholder="klub.nazwasieci.pl" required style="max-width:300px"><button class="btn">Dodaj domenę</button></form>
@endif
</div>
@endsection
