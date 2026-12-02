@extends('layouts.tenant')
@section('title', 'Kontakt z managerem')
@section('content')
<h1>Napisz do managera — {{ $location->name }}</h1>
<form method="post" action="/kontakt/{{ $location->id }}" class="card">@csrf
    <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
    <x-field name="message" label="Wiadomość" type="textarea" required />
    <x-field name="contact" label="Kontakt zwrotny (opcjonalnie)" />
    <button class="btn">Wyślij</button>
</form>
@if ($location->googleReviewUrl())<p class="muted">Możesz też zawsze <a href="/opinia/lokal/{{ $location->id }}?c=pwa">wystawić opinię w Google</a>.</p>@endif
@endsection
