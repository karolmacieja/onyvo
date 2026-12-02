@extends('layouts.tenant')
@section('title', 'Kontakt z managerem')
@section('content')
<div class="page-head"><h1>Napisz do nas</h1><p>{{ $location->name }} — wiadomość trafi bezpośrednio do managera lokalu.</p></div>
<form method="post" action="/kontakt/{{ $location->id }}" class="card">@csrf
    <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
    <x-field name="message" label="Wiadomość" type="textarea" required />
    <x-field name="contact" label="Kontakt zwrotny (opcjonalnie)" />
    <button class="btn block"><x-icon name="send" size="18" />Wyślij</button>
</form>
@if ($location->googleReviewUrl())<p class="muted" style="text-align:center">Możesz też <a href="/opinia/lokal/{{ $location->id }}?c=pwa">wystawić opinię w Google</a>.</p>@endif
@endsection
