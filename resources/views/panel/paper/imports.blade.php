@extends('layouts.panel')
@section('title', 'Migracja voucherów')
@section('content')
<h1>Migracja voucherów ze starego systemu</h1>
<div class="grid grid-2">
<div class="card">
    <h3>Tryb A — vouchery już sprzedane (w obiegu)</h3>
    <p class="muted">Zdarzenie <code>MIGRATE_IMPORT</code> (is_legacy): saldo zasila voucher, ale <strong>nie</strong> wchodzi do dzisiejszej sprzedaży ani raportu kasowego. Późniejsza realizacja normalnie trafia do clearingu.</p>
    <a href="/import/wzor/IN_CIRCULATION">Pobierz wzór CSV</a>
</div>
<div class="card">
    <h3>Tryb B — wydrukowane, niesprzedane blankiety</h3>
    <p class="muted">Kody trafiają do puli w stanie <code>GENERATED</code>; aktywacja przy sprzedaży w lokalu (zdarzenie ISSUE w raporcie kasowym).</p>
    <a href="/import/wzor/BLANK_POOL">Pobierz wzór CSV</a>
</div>
</div>
<form method="post" action="/import" enctype="multipart/form-data" class="card row">@csrf
    <select name="mode" style="max-width:320px"><option value="IN_CIRCULATION">Tryb A — w obiegu</option><option value="BLANK_POOL">Tryb B — pula blankietów</option></select>
    <input type="file" name="file" accept=".csv,.xlsx" required>
    <button class="btn">Weryfikuj (dry-run)</button>
</form>
<p class="muted">Kody są normalizowane (spacje, myślniki, wielkość liter), unikalne w obrębie sieci. Zatwierdzoną paczkę można cofnąć, dopóki żaden voucher z niej nie został użyty. W lokalu manager może też zmigrować pojedynczy stary bon „w locie” w skanerze.</p>
<div class="card table-wrap"><table class="t">
    <thead><tr><th>#</th><th>Plik</th><th>Tryb</th><th>Status</th><th class="num">Wiersze</th><th class="num">Poprawne</th><th>Data</th></tr></thead>
    <tbody>@forelse ($batches as $b)
        <tr><td><a href="/import/{{ $b->id }}">{{ $b->id }}</a></td><td>{{ $b->filename }}</td><td>{{ $b->mode }}</td><td><x-status :status="$b->status" /></td><td class="num">{{ $b->rows_total }}</td><td class="num">{{ $b->rows_valid }}</td><td>{{ $b->created_at->format('d.m.Y H:i') }}</td></tr>
    @empty <tr><td colspan="7" class="muted">Brak importów.</td></tr> @endforelse</tbody>
</table></div>
@endsection
