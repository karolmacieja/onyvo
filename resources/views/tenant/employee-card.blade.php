@extends('layouts.tenant')
@section('title', 'Karta pracownicza')
@php use App\Support\Money; @endphp
@section('content')
<div class="loyalty-card" style="text-align:center">
    <div class="spread"><span class="badge">KARTA PRACOWNICZA</span>@if ($duty)<span class="badge ok">w pracy dziś</span>@endif</div>
    <div style="font-weight:800;font-size:1.3rem;margin-top:10px">{{ $e->name }}</div>
    <div>{{ $e->group?->name }}</div>
    <div class="qr-box">{!! $qr !!}</div>
    <div class="mono" style="font-size:1.15rem;letter-spacing:.06em">{{ $e->card_code }}</div>
    <small>Pokaż kod obsłudze przed zamknięciem rachunku</small>
</div>
@if ($e->group)
<div class="card">
    <h3>Twoje świadczenia</h3>
    <p>{{ $e->group->summary() }}</p>
    <p class="muted">Rabaty w tym miesiącu: {{ Money::format($discountUsed) }}@if ($e->group->monthly_discount_limit) z {{ Money::format((int) $e->group->monthly_discount_limit) }}@endif</p>
    <p class="muted">Masz aplikację OVYLY? Dodaj kartę: Konto → Karta pracownicza → Dodaj kartę i wklej link tej strony.</p>
    <p class="muted">Karta jest imienna — nie udostępniaj jej innym osobom. Zgubiony telefon lub wydruk zgłoś managerowi, wyda nową kartę.</p>
</div>
@endif
@endsection
