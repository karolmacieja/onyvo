@php use App\Support\Money; $le = $doc->legalEntity; @endphp
<!doctype html>
<html lang="pl"><head><meta charset="utf-8">
<style>
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #14232B; }
    h1 { font-size: 16pt; margin: 0 0 4mm; }
    table { width: 100%; border-collapse: collapse; margin-top: 6mm; }
    th, td { border: 0.5pt solid #77858C; padding: 2mm; text-align: left; }
    th { background: #E9F3EE; }
    .r { text-align: right; }
    .muted { color: #77858C; font-size: 8.5pt; }
    .grid td { border: none; padding: 0 0 2mm; vertical-align: top; width: 50%; }
</style></head>
<body>
<h1>{{ $doc->typeLabel() }} nr {{ $doc->number }}</h1>
<p>Data wystawienia: {{ $doc->created_at->format('d.m.Y') }}</p>
<table class="grid"><tr>
    <td><strong>Wystawca</strong><br>{{ $le->name }}<br>NIP: {{ $le->nip }}<br>{{ $le->address }}</td>
    <td><strong>Nabywca</strong><br>{{ $doc->buyer_name ?: 'Klient detaliczny' }}@if ($doc->buyer_nip)<br>NIP: {{ $doc->buyer_nip }}@endif @if ($doc->buyer_email)<br>{{ $doc->buyer_email }}@endif</td>
</tr></table>
<table>
    <tr><th>Opis</th><th class="r">Kwota</th>@if ($doc->vat_rate)<th class="r">VAT {{ $doc->vat_rate }}%</th>@endif</tr>
    <tr><td>{{ $doc->meta['line'] ?? 'Bon podarunkowy' }}</td><td class="r">{{ Money::format((int) $doc->gross_amount) }}</td>@if ($doc->vat_rate)<td class="r">{{ Money::format((int) $doc->vat_amount) }}</td>@endif</tr>
</table>
@if ($doc->type === 'NOTE' || $doc->type === 'CONFIRMATION')
    <p class="muted">Sprzedaż bonu różnego przeznaczenia (MPV) nie podlega opodatkowaniu VAT w momencie emisji (art. 8b ust. 1 ustawy o VAT). Opodatkowanie następuje przy realizacji bonu. Dokument nie jest fakturą VAT ani paragonem fiskalnym.</p>
@elseif ($doc->type === 'INTERCOMPANY_NOTE')
    <p class="muted">Nota obciążeniowa z tytułu rozliczenia voucherów zrealizowanych w lokalach nabywcy (clearing spółkowy, okres {{ $doc->meta['period'] ?? '' }}).</p>
@elseif ($doc->type === 'CORRECTION')
    <p class="muted">Korekta / zwrot vouchera (odstąpienie od umowy).</p>
@endif
@if ($doc->external_id)<p class="muted">Dokument w systemie fakturowym: {{ $doc->external_provider }} #{{ $doc->external_id }} · KSeF: {{ $doc->ksef_status }}</p>@endif
<p class="muted">Wygenerowano w OVYLY · {{ now()->format('d.m.Y H:i') }}</p>
</body></html>
