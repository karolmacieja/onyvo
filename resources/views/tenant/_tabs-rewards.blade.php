@php $tf = fn ($x) => \App\Services\Tenancy\Features::enabled(app('tenant'), $x); @endphp
@if ($tf('rewards.missions') || $tf('rewards.contests'))
<nav class="seg" aria-label="Nagrody">
    <a href="/nagrody" class="{{ request()->is('nagrody*') ? 'active' : '' }}">Nagrody</a>
    @if ($tf('rewards.missions'))<a href="/misje" class="{{ request()->is('misje') ? 'active' : '' }}">Misje</a>@endif
    @if ($tf('rewards.contests'))<a href="/konkursy" class="{{ request()->is('konkursy') ? 'active' : '' }}">Konkursy</a>@endif
</nav>
@endif
