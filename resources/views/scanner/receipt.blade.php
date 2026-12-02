@php use App\Support\Money; @endphp
<!doctype html><html lang="pl"><head><meta charset="utf-8"><style>
@page { margin: 4mm; } body { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5pt; color: #000; width: 72mm; }
.c { text-align: center; } .b { font-weight: bold; } hr { border: none; border-top: 0.5pt dashed #000; } .big { font-size: 13pt; font-weight: bold; }
</style></head><body>
<div class="c b">{{ $company->displayName() }}</div>
<div class="c">{{ $location->name }}<br>{{ $location->address }}</div>
<hr>
<div class="c b">POTWIERDZENIE REALIZACJI VOUCHERA</div>
<div class="c">(dokument niefiskalny)</div><hr>
<div>Data: {{ $tx->created_at->format('d.m.Y H:i') }}</div>
<div>Rachunek POS: {{ $tx->currentReceiptNumber() }}</div>
@if ($tx->bill_total)<div>Kwota rachunku: {{ Money::format((int) $tx->bill_total) }}</div>@endif
<hr>
@foreach ($group as $g)
<div>Voucher: …{{ substr($g->voucher->code_normalized, -4) }} ({{ $g->voucher->tax_mode->value }})</div>
<div>Pobrano z vouchera: <span class="b">{{ Money::format(-(int) $g->amount) }}</span></div>
<div>Pozostałe saldo: <span class="b">{{ Money::format((int) $g->balance_after) }}</span></div>
@if ($g->voucher->expires_at && $g->balance_after > 0)<div>Ważny do: {{ $g->voucher->expires_at->format('d.m.Y') }}</div>@endif
@if (! $loop->last)<br>@endif
@endforeach
<hr>
@if ($group->count() > 1)<div>Razem z voucherów:</div><div class="big">{{ Money::format(-(int) $group->sum('amount')) }}</div>@endif
@if ($tx->service_amount)<div>Serwis: {{ Money::format((int) $tx->service_amount) }}</div>@endif
@if ($tx->surcharge)<div>Dopłata gościa: {{ Money::format((int) $tx->surcharge) }}</div>@endif
<div>Obsługa: {{ $tx->staffMember?->name }}</div>
@if ($reviewQr)<hr><div class="c">Oceń wizytę w Google:<br><img src="{{ $reviewQr }}" style="width:28mm;height:28mm"></div>@endif
<hr><div class="c">Dziękujemy! · OVYLY</div>
</body></html>
