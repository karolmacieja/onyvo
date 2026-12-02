@extends('layouts.base')
@section('body')
<div style="background:var(--navy);color:#fff">
<div class="container mk-nav">
    <a href="/" class="logo" style="color:#fff">ORYVO<b>.</b></a>
    <nav><a href="/#moduly" style="color:#CFE0D8">Moduły</a><a href="/cennik" style="color:#CFE0D8">Cennik</a><a href="{{ \App\Support\Hosts::url(\App\Support\Hosts::panel(), 'logowanie') }}" style="color:#CFE0D8">Zaloguj</a><a href="/demo" class="btn accent small">Umów demo</a></nav>
</div>
@yield('hero')
</div>
<div class="container"><x-flash />@yield('content')</div>
<footer class="site"><div class="container spread">
    <span>ORYVO — Every interaction creates value. · {{ config('oryvo.owner.name') }}, {{ config('oryvo.owner.address') }} · {{ config('oryvo.owner.email') }}</span>
    <span><a href="/regulamin">Regulamin</a> · <a href="/polityka-prywatnosci">Polityka prywatności</a></span>
</div></footer>
@endsection
