@extends('layouts.panel')
@section('title', 'Voucher '.$voucher->code)
@php use App\Support\Money; $admin = auth('panel')->user()->isCompanyAdmin() || auth('panel')->user()->isSuperAdmin(); @endphp
@section('content')
<div class="spread">
    <div><h1 style="margin-bottom:4px">{{ $voucher->template?->name ?? 'Voucher' }}</h1><span class="mono muted">{{ $voucher->code }}</span> <x-status :status="$voucher->status" /></div>
    <div class="row">
        @if ($voucher->status->value !== 'GENERATED')<a class="btn ghost" href="/vouchery/{{ $voucher->id }}/pdf" target="_blank">PDF vouchera</a>@endif
    </div>
</div>
<div class="grid grid-3">
    <div class="stat"><div class="label">Saldo</div><div class="value">{{ Money::format((int) $voucher->balance) }}</div></div>
    <div class="stat"><div class="label">Wartość początkowa</div><div class="value">{{ Money::format((int) $voucher->initial_value) }}</div></div>
    <div class="stat"><div class="label">Zapłacono</div><div class="value">{{ Money::format((int) $voucher->paid_amount) }}</div></div>
</div>
<div class="grid grid-2" style="margin-top:16px;">
<div class="card">
    <h3>Szczegóły</h3>
    <table class="t"><tbody>
        <tr><th>Rodzaj</th><td>{{ $voucher->template?->name ?? '—' }} · {{ $voucher->type->label() }}</td></tr>
        <tr><th>Podatek</th><td>{{ $voucher->tax_mode->label() }}@if ($voucher->vat_rate) ({{ $voucher->vat_rate }}% VAT)@endif</td></tr>
        <tr><th>Kanał</th><td>{{ \App\Support\Labels::channel($voucher->channel) }}@if ($voucher->is_legacy) · LEGACY ({{ $voucher->legacy_tax_type }})@endif @if ($voucher->campaign_name) · {{ $voucher->campaign_name }}@endif</td></tr>
        <tr><th>Realizacja</th><td>{{ $voucher->usage_mode === 'SINGLE' ? 'jednorazowa (bez reszty)' : 'wielokrotna' }}</td></tr>
        <tr><th>Zasięg</th><td>{{ $voucher->location_scope === 'ALL_LOCATIONS' ? 'wszystkie lokale' : $voucher->locations->pluck('name')->implode(', ') }}</td></tr>
        @if ($voucher->scope_text)<tr><th>Zakres</th><td>{{ $voucher->scope_text }}</td></tr>@endif
        @if ($voucher->exclusions_text)<tr><th>Wykluczenia</th><td>{{ $voucher->exclusions_text }}</td></tr>@endif
        <tr><th>Ważny do</th><td>{{ $voucher->expires_at?->format('d.m.Y') ?? '—' }}</td></tr>
        <tr><th>Właściciel</th><td>{{ $voucher->owner?->displayName() ?? ($voucher->pending_owner_phone || $voucher->pending_owner_email ? 'oczekuje na: '.($voucher->pending_owner_phone ?? $voucher->pending_owner_email) : 'na okaziciela') }}</td></tr>
        <tr><th>Odbiorca</th><td>{{ $voucher->recipient_name }} {{ $voucher->recipient_email }} {{ $voucher->recipient_phone }}</td></tr>
        @if ($voucher->dedication)<tr><th>Dedykacja</th><td>„{{ $voucher->dedication }}”</td></tr>@endif
        @if ($voucher->visible_from)<tr><th>Wysyłka</th><td>{{ $voucher->visible_from->format('d.m.Y H:i') }}</td></tr>@endif
        @if ($voucher->purchaser_nip)<tr><th>NIP nabywcy</th><td>{{ $voucher->purchaser_nip }}</td></tr>@endif
    </tbody></table>
</div>
<div class="card stack">
    <h3>Akcje</h3>
    @if ($voucher->status->isRedeemable())
        <form method="post" action="/vouchery/{{ $voucher->id }}/wyslij-ponownie" class="row">@csrf
            <input type="email" name="email" placeholder="Nowy e-mail" style="max-width:220px"><input type="tel" name="phone" placeholder="lub telefon" style="max-width:150px">
            <button class="btn small">Zmień adres i wyślij</button>
        </form>
        @if (! $voucher->owner_user_id)
        <form method="post" action="/vouchery/{{ $voucher->id }}/przypisz" class="row">@csrf
            <input name="identifier" placeholder="Telefon / e-mail / kod karty klienta" style="max-width:300px"><button class="btn small ghost">Przypisz do konta</button>
        </form>
        @endif
        @if ($admin && $voucher->tax_mode->value !== 'PROMO')
        <form method="post" action="/vouchery/{{ $voucher->id }}/zwrot" class="row" onsubmit="return confirm('Zarejestrować zwrot (REFUND)? Voucher zostanie anulowany.')">@csrf
            <input name="reason" placeholder="Powód zwrotu (np. odstąpienie 14 dni)" required style="max-width:300px"><button class="btn small danger">Zwrot</button>
        </form>
        @endif
    @elseif ($voucher->status->value === 'GENERATED' && $admin)
        <form method="post" action="/vouchery/{{ $voucher->id }}/anuluj-blankiet" class="row">@csrf
            <input name="reason" placeholder="Powód (zniszczony / skradziony druk)" required style="max-width:300px"><button class="btn small danger">Anuluj blankiet</button>
        </form>
    @else
        <p class="muted">Brak dostępnych akcji dla tego statusu.</p>
    @endif
    @if ($documents->isNotEmpty())
        <h3>Dokumenty</h3>
        @foreach ($documents as $d)<div><a href="/dokumenty/{{ $d->id }}/pdf" target="_blank">{{ $d->typeLabel() }} {{ $d->number }}</a> · {{ Money::format((int) $d->gross_amount) }}</div>@endforeach
    @endif
</div>
</div>
<div class="card table-wrap">
    <h3>Historia operacji</h3>
    <table class="t">
        <thead><tr><th>#</th><th>Czas</th><th>Operacja</th><th class="num">Kwota</th><th class="num">Saldo po</th><th>Lokal</th><th>Pracownik</th><th>Nr rachunku POS</th><th>Płatność</th><th>Uwagi</th></tr></thead>
        <tbody>
        @foreach ($voucher->transactions as $t)
            <tr>
                <td>{{ $t->id }}</td><td>{{ $t->created_at->format('d.m.Y H:i') }}</td><td>{{ \App\Support\Labels::voucherTx($t->type->value) }}@if ($t->related_transaction_id) → #{{ $t->related_transaction_id }}@endif</td>
                <td class="num">{{ Money::format((int) $t->amount) }}</td><td class="num">{{ Money::format((int) $t->balance_after) }}</td>
                <td>{{ $t->location?->name }}</td><td>{{ $t->staffMember?->name }}</td>
                <td>{{ $t->currentReceiptNumber() }}@if ($t->corrections->isNotEmpty()) <span class="badge warn">korekta</span>@endif</td>
                <td>{{ \App\Support\Labels::payment($t->payment_method) }}</td>
                <td>@if ($t->surcharge)dopłata {{ Money::format((int) $t->surcharge) }} @endif @if ($t->service_amount)· serwis {{ Money::format((int) $t->service_amount) }} @endif @if ($t->redemption_group)· rachunek z kilkoma voucherami @endif @if ($t->fiscal_amount)· fiskalizacja {{ Money::format((int) $t->fiscal_amount) }}@endif {{ $t->note }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="grid grid-2">
<div class="card"><h3>Wysyłki</h3>
    @forelse ($voucher->deliveries as $d)<div>{{ $d->channel === 'email' ? 'E-mail' : ($d->channel === 'sms' ? 'SMS' : $d->channel) }} → {{ $d->recipient }} · <x-status :status="$d->status" /> {{ $d->sent_at?->format('d.m H:i') ?? $d->scheduled_at->format('d.m H:i') }}@if ($d->is_resend) <span class="badge">ponowna</span>@endif</div>
    @empty <p class="muted">Nie wysyłano jeszcze tego vouchera.</p> @endforelse
</div>
<div class="card"><h3>Dziennik audytu</h3>
    @forelse ($audit as $a)<div><small>{{ $a->created_at->format('d.m.Y H:i') }}</small> {{ \App\Support\Labels::audit($a->action) }} @if ($a->reason)— {{ $a->reason }}@endif</div>
    @empty <p class="muted">Brak wpisów.</p> @endforelse
</div>
</div>
@endsection
