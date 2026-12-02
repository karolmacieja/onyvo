@extends('layouts.scanner')
@section('title', 'Parowanie urządzenia')
@section('content')
<h1>Sparuj urządzenie</h1>
<p class="muted">Kod parowania wygeneruje manager w panelu: <strong>Urządzenia → Utwórz kod parowania</strong>. Po sparowaniu urządzenie jest przypisane do lokalu i może zostać zdalnie odpięte.</p>
<form method="post" action="/parowanie" class="card">@csrf
    <x-field name="code" label="Kod parowania" :value="$code" required attrs='autocapitalize="characters" autocomplete="off" style="font-size:1.6rem;letter-spacing:.2em;text-align:center"' />
    <button class="btn big block">Sparuj</button>
</form>
@endsection
