@extends('layouts.guest')
@section('title', 'Nowe hasło')
@section('content')
<h1>Nowe hasło</h1>
<form method="post" action="/reset-hasla">@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-field name="email" label="E-mail" type="email" :value="$email" required />
    <x-field name="password" label="Nowe hasło (min. 10 znaków)" type="password" required />
    <x-field name="password_confirmation" label="Powtórz hasło" type="password" required />
    <button class="btn block">Zapisz</button>
</form>
@endsection
