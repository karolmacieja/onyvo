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
<div>Voucher: …{{ substr($voucher->code_normalized, -4) }} ({{ $voucher->tax_mode->value }})</div>
<div>Rachunek POS: {{ $tx->currentReceiptNumber() }}</div>
<hr>
<div>Pobrano z vouchera:</div><div class="big">{{ Money::format(-(int) $tx->amount) }}</div>
@if ($tx->surcharge)<div>Dopłata gościa: {{ Money::format((int) $tx->surcharge) }}</div>@endif
<div>Pozostałe saldo: <span class="b">{{ Money::format((int) $tx->balance_after) }}</span></div>
@if ($voucher->expires_at && $tx->balance_after > 0)<div>Ważny do: {{ $voucher->expires_at->format('d.m.Y') }}</div>@endif
<div>Obsługa: {{ $tx->staffMember?->name }}</div>
@if ($reviewQr)<hr><div class="c">Oceń wizytę w Google:<br><img src="{{ $reviewQr }}" style="width:28mm;height:28mm"></div>@endif
<hr><div class="c">Dziękujemy! · ORYVO</div>
</body></html>
