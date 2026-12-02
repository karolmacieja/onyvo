@php use App\Support\Money; @endphp
<!doctype html><html lang="pl"><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:9pt;margin:8mm;} .cell{display:inline-block;width:60mm;height:34mm;border:0.5pt dashed #77858C;margin:1mm;padding:2mm;vertical-align:top;box-sizing:border-box;}
.cell img{width:22mm;height:22mm;float:right;} .brand{font-weight:bold;color:#14232B;} .code{font-family:'DejaVu Sans Mono',monospace;font-weight:bold;font-size:10pt;margin-top:2mm;}
</style></head><body>
<p><strong>{{ $company->name }}</strong> — seria „{{ $series->name }}” ({{ $series->template?->name }}). Kody NIEAKTYWNE do momentu sprzedaży.</p>
@foreach ($vouchers as $v)
<div class="cell"><img src="{{ $v['qr'] }}" alt=""><div class="brand">{{ $company->displayName() }}</div><div>{{ $v['value'] ? Money::format((int) $v['value']) : 'Kwota: ............' }}</div><div class="code">{{ $v['code'] }}</div></div>
@endforeach
</body></html>
