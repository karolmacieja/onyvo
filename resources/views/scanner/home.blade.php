@extends('layouts.scanner')
@section('title', 'Menu')
@section('content')
<div class="hello"><small>{{ $device->location->name }}</small><strong>Cześć, {{ explode(' ', $staffRole->staffMember->name)[0] }}</strong></div>
<a class="tile primary" href="/skanuj" style="display:flex;min-height:150px;margin-bottom:12px;font-size:1.25rem"><span class="ico"><x-icon name="scan-line" size="24" /></span>Skanuj kod<small>voucher, karta gościa{{ $f('staff') ? ', karta pracownicza' : '' }} albo nagroda</small></a>
<div class="tiles">
    @if ($f('vouchers.stationary'))<a class="tile" href="/sprzedaz"><span class="ico"><x-icon name="gift" size="22" /></span>Sprzedaj voucher<small>gotówka lub karta</small></a>@endif
    @if ($f('vouchers.paper'))<a class="tile" href="/blankiet"><span class="ico"><x-icon name="ticket" size="22" /></span>Voucher papierowy<small>aktywuj przy sprzedaży</small></a>@endif
    @if ($f('vouchers.promo'))<a class="tile" href="/promo"><span class="ico"><x-icon name="sparkles" size="22" /></span>Nagroda konkursowa<small>za 0 zł, z PIN-em managera</small></a>@endif
    @if ($f('vouchers.legacy') && $staffRole->isManager())<a class="tile" href="/migracja"><span class="ico"><x-icon name="upload" size="22" /></span>Stary voucher<small>przenieś do systemu</small></a>@endif
    <a class="tile" href="/historia"><span class="ico"><x-icon name="history" size="22" /></span>Historia<small>storno i korekty</small></a>
    <a class="tile" href="/zmiana"><span class="ico"><x-icon name="receipt-text" size="22" /></span>Zmiana<small>@if ($shift)od {{ $shift->opened_at->format('H:i') }}@else jeszcze nie otwarta @endif</small></a>
</div>
@endsection
