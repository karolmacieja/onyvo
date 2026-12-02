@extends('layouts.scanner')
@section('title', 'Menu')
@section('content')
<a class="tile primary" href="/skanuj" style="display:flex;min-height:130px;margin-bottom:12px;font-size:1.3rem">📷 Skanuj kod<small>voucher · karta klienta · nagroda</small></a>
<div class="tiles">
    @if ($f('vouchers.stationary'))<a class="tile" href="/sprzedaz">Sprzedaj voucher cyfrowy<small>gotówka / terminal</small></a>@endif
    @if ($f('vouchers.paper'))<a class="tile" href="/blankiet">Aktywuj blankiet papierowy<small>GENERATED → ACTIVE</small></a>@endif
    @if ($f('vouchers.promo'))<a class="tile" href="/promo">Wydanie konkursowe<small>0 zł · PIN managera</small></a>@endif
    @if ($f('vouchers.legacy') && $staffRole->isManager())<a class="tile" href="/migracja">Migracja w locie<small>stary voucher · manager</small></a>@endif
    <a class="tile" href="/historia">Historia i storno<small>bieżąca zmiana</small></a>
    <a class="tile" href="/zmiana">Podsumowanie zmiany<small>@if ($shift)od {{ $shift->opened_at->format('H:i') }}@else brak otwartej zmiany @endif</small></a>
</div>
@endsection
