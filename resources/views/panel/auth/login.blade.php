@extends('layouts.guest')
@section('title', 'Logowanie do panelu')
@section('content')
<h1>Panel OVYLY Business</h1>
<form method="post" action="/logowanie">
    @csrf
    <x-field name="email" label="E-mail" type="email" required />
    <x-field name="password" label="Hasło" type="password" required />
    <x-field name="remember" label="Zapamiętaj mnie" type="checkbox" />
    <button class="btn block">Zaloguj</button>
</form>
<p class="muted" style="margin-top:12px;"><a href="/nie-pamietam-hasla">Nie pamiętasz hasła?</a></p>
@endsection
