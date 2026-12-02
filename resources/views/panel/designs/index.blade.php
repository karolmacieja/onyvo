@extends('layouts.panel')
@section('title', 'Wzory graficzne')
@section('content')
<div class="spread"><h1>Wzory graficzne voucherów</h1><a class="btn accent" href="/wzory/nowy">+ Nowy wzór</a></div>
<p class="muted">Biblioteka wzorów sieci (klasyczny, urodzinowy, świąteczny, walentynkowy, firmowy B2B, konkursowy). Wzory mogą mieć okno sezonowości i ograniczenie do wybranych rodzajów voucherów. Wzór domyślny jest preselekcją w skanerze.</p>
<div class="grid grid-3">
@forelse ($designs as $d)
    <div class="card">
        <div class="spread"><strong>{{ $d->name }}</strong><span>@if ($d->is_default)<span class="badge ok">domyślny</span>@endif @if (! $d->active)<span class="badge danger">nieaktywny</span>@endif</span></div>
        <div class="muted">{{ $d->category }} @if ($d->season_from) · sezon {{ $d->season_from }} – {{ $d->season_to }}@endif</div>
        <div class="row" style="margin-top:10px;"><a class="btn small" href="/wzory/{{ $d->id }}">Edytuj</a><a class="btn small ghost" target="_blank" href="/wzory/{{ $d->id }}/pdf">PDF</a></div>
    </div>
@empty <div class="card muted">Brak wzorów — utwórz pierwszy.</div> @endforelse
</div>
<div class="card" style="max-width:640px;">
    <h3>Własne czcionki marki</h3>
    <p class="muted">Wbudowane: DejaVu Sans, DejaVu Serif, DejaVu Sans Mono (pełne polskie znaki). Możesz wgrać własny plik .ttf/.otf/.woff2 (PDF obsługuje najlepiej TTF).</p>
    @foreach ($fonts as $f)<span class="badge">{{ $f->family }} ({{ $f->format }})</span> @endforeach
    <form method="post" action="/wzory/czcionki" enctype="multipart/form-data" class="row" style="margin-top:10px;">@csrf
        <input name="family" placeholder="Nazwa rodziny, np. Marka Sans" required style="max-width:220px"><input type="file" name="font" required accept=".ttf,.otf,.woff2"><button class="btn small">Wgraj</button>
    </form>
</div>
@endsection
