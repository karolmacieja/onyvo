@extends('layouts.guest')
@section('title', 'Reset hasła')
@section('content')
<h1>Reset hasła</h1>
<form method="post" action="/nie-pamietam-hasla">@csrf
    <x-field name="email" label="E-mail" type="email" required />
    <button class="btn block">Wyślij link</button>
</form>
<p><a href="/logowanie">Wróć do logowania</a></p>
@endsection
