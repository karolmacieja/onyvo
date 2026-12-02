@extends('layouts.tenant')
@section('title', 'Konto')
@php $c = app('tenant'); $f = fn ($x) => \App\Services\Tenancy\Features::enabled($c, $x); @endphp
@section('content')
@if ($me)
    <div class="list-card" style="margin-bottom:16px"><span class="avatar" style="width:52px;height:52px;font-size:1.2rem">{{ mb_strtoupper(mb_substr($me->name ?: 'G', 0, 1)) }}</span>
        <span class="body"><strong style="font-size:1.1rem">{{ $me->name ?: 'Gość' }}</strong><small>{{ $me->phone ?: $me->email }}</small></span></div>
    @if ($f('rewards') && $m)
    <div class="stat-row">
        <a class="stat" href="/karta" style="text-decoration:none"><span class="label">Punkty</span><span class="value">{{ $m->points_balance }}</span></a>
        <a class="stat" href="/karta" style="text-decoration:none"><span class="label">Wizyty</span><span class="value">{{ $m->visits_count }}</span></a>
    </div>
    @endif
@else
    <div class="loyalty-card" style="margin-bottom:16px">
        <div style="font-size:1.3rem;font-weight:800;line-height:1.25">Dołącz do {{ $c->displayName() }}</div>
        <p style="margin:8px 0 16px;color:#C9DAD4">Zbieraj punkty, odbieraj nagrody i trzymaj vouchery w jednym miejscu. Wystarczy numer telefonu.</p>
        <a class="btn accent" href="/logowanie"><x-icon name="sparkles" size="18" />Zaloguj się lub dołącz</a>
    </div>
@endif

<div class="menu-list">
    @if ($me && $f('vouchers'))<a href="/vouchery"><span class="ico"><x-icon name="wallet" size="20" /></span><span class="lbl">Moje vouchery<small>salda, kody i przekazywanie</small></span><x-icon name="chevron-right" size="18" class="go" /></a>@endif
    @if ($f('bookings'))<a href="/rezerwacje"><span class="ico"><x-icon name="calendar-days" size="20" /></span><span class="lbl">Rezerwacje<small>zarezerwuj stolik lub wizytę</small></span><x-icon name="chevron-right" size="18" class="go" /></a>@endif
    <a href="/lokale"><span class="ico"><x-icon name="map-pin" size="20" /></span><span class="lbl">Nasze lokale<small>adresy, opinie i kontakt</small></span><x-icon name="chevron-right" size="18" class="go" /></a>
    @if ($me)<a href="/zgody"><span class="ico"><x-icon name="bell" size="20" /></span><span class="lbl">Dane i powiadomienia<small>imię, zgody marketingowe</small></span><x-icon name="chevron-right" size="18" class="go" /></a>@endif
    <a href="/regulamin"><span class="ico"><x-icon name="file-text" size="20" /></span><span class="lbl">Regulamin</span><x-icon name="chevron-right" size="18" class="go" /></a>
</div>

@if ($me)
<div class="menu-list">
    <form method="post" action="/wyloguj">@csrf<button><span class="ico"><x-icon name="log-out" size="20" /></span><span class="lbl">Wyloguj się</span></button></form>
</div>
@endif
@endsection
