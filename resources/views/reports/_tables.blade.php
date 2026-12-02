@php use App\Reports\ReportExporter as X; @endphp
@if ($result->summary)
<div class="grid grid-4" style="margin-bottom:14px">
    @foreach ($result->summary as $label => [$v, $t])<div class="stat"><div class="label">{{ $label }}</div><div class="value">{{ $v === null ? '—' : X::cell($v, $t) }}</div></div>@endforeach
</div>
@endif
@foreach ($result->sections as $s)
<div class="card table-wrap">
    @if ($s['title'])<h3>{{ $s['title'] }}</h3>@endif
    <table class="t">
        <thead><tr>@foreach ($s['columns'] as [$label, $type])<th class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($s['rows'] as $row)
            <tr>@foreach ($s['columns'] as $k => [$label, $type])<td class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ X::cell($row[$k] ?? null, $type) }}</td>@endforeach</tr>
        @empty <tr><td colspan="{{ count($s['columns']) }}" class="muted">Brak danych w wybranym okresie.</td></tr> @endforelse
        @if ($s['totals'] && count($s['rows']))
            <tr class="total">@foreach ($s['columns'] as $k => [$label, $type])<td class="{{ in_array($type, ['money', 'int', 'percent']) ? 'num' : '' }}">{{ X::cell($s['totals'][$k] ?? null, $type) }}</td>@endforeach</tr>
        @endif
        </tbody>
    </table>
</div>
@endforeach
@foreach ($result->notes as $n)<p class="muted">{{ $n }}</p>@endforeach
