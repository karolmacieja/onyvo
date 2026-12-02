@php $tf = fn ($x) => \App\Services\Tenancy\Features::enabled(app('tenant'), $x); @endphp
@if ($tf('vouchers.online'))
<nav class="seg" aria-label="Vouchery">
    <a href="/sklep" class="{{ request()->is('sklep*') ? 'active' : '' }}">Kup voucher</a>
    <a href="/vouchery" class="{{ request()->is('vouchery*') ? 'active' : '' }}">Moje vouchery</a>
</nav>
@endif
