@php use App\Reports\ReportExporter as X; @endphp
<!doctype html><html lang="pl"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; color: #14232B; margin: {{ $forPdf ? '0' : '12mm' }}; }
    h1 { font-size: 14pt; margin: 0 0 2mm; } h3 { font-size: 10.5pt; margin: 5mm 0 2mm; }
    .meta { color: #5E6C73; margin-bottom: 4mm; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
    th, td { border: 0.5pt solid #B8C6BF; padding: 1.2mm 1.6mm; text-align: left; vertical-align: top; }
    th { background: #E9F3EE; font-size: 8pt; } .num { text-align: right; white-space: nowrap; }
    tr.total td { font-weight: bold; border-top: 1pt solid #14232B; }
    .sum { display: inline-block; border: 0.5pt solid #B8C6BF; padding: 2mm 3mm; margin: 0 2mm 2mm 0; }
    .sum b { display: block; font-size: 11pt; } .muted { color: #5E6C73; }
    @page { margin: 10mm; }
</style></head>
<body @unless ($forPdf) onload="window.print()" @endunless>
<h1>{{ $title }}</h1>
<div class="meta">{{ $meta['company'] }} · {{ $meta['from']->format('d.m.Y H:i') }} – {{ $meta['to']->format('d.m.Y H:i') }}@if (! empty($meta['location'])) · {{ $meta['location'] }}@endif · wygenerował: {{ $meta['generated_by'] }} · {{ now()->format('d.m.Y H:i') }}</div>
@foreach ($result->summary as $label => [$v, $t])<span class="sum">{{ $label }}<b>{{ $v === null ? '—' : X::cell($v, $t) }}</b></span>@endforeach
@foreach ($result->sections as $s)
    @if ($s['title'])<h3>{{ $s['title'] }}</h3>@endif
    <table><thead><tr>@foreach ($s['columns'] as [$label, $type])<th class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead><tbody>
    @forelse ($s['rows'] as $row)<tr>@foreach ($s['columns'] as $k => [$label, $type])<td class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ X::cell($row[$k] ?? null, $type) }}</td>@endforeach</tr>
    @empty <tr><td colspan="{{ count($s['columns']) }}" class="muted">Brak danych.</td></tr> @endforelse
    @if ($s['totals'] && count($s['rows']))<tr class="total">@foreach ($s['columns'] as $k => [$label, $type])<td class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ X::cell($s['totals'][$k] ?? null, $type) }}</td>@endforeach</tr>@endif
    </tbody></table>
@endforeach
@foreach ($result->notes as $n)<p class="muted">{{ $n }}</p>@endforeach
</body></html>
