@extends('layouts.panel')
@section('title', 'Edytor wzoru')
@php
    $labels = ['logo' => 'Logo', 'title' => 'Tytuł', 'amount' => 'Kwota / pakiet', 'qr' => 'Kod QR', 'code' => 'Kod alfanumeryczny', 'expiry' => 'Data ważności',
        'dedication' => 'Dedykacja', 'recipient' => 'Odbiorca', 'locations' => 'Lokale realizacji', 'footer' => 'Regulamin / stopka'];
    $fontOptions = array_combine($fonts, $fonts);
@endphp
@section('content')
<div class="spread"><h1>{{ $design->exists ? 'Wzór: '.$design->name : 'Nowy wzór' }}</h1>
    @if ($design->exists)<form method="post" action="/wzory/{{ $design->id }}/usun" onsubmit="return confirm('Usunąć wzór?')">@csrf<button class="btn small ghost">Usuń</button></form>@endif
</div>
<form method="post" action="/wzory/{{ $design->exists ? $design->id : 'nowy' }}" enctype="multipart/form-data" id="designForm" data-preview="/wzory/podglad">
@csrf
<input type="hidden" name="id" value="{{ $design->id }}">
<div class="editor">
    <div>
        <div class="card">
            <x-field name="name" label="Nazwa" :value="$design->name" required />
            <x-field name="category" label="Kategoria" type="select" :value="$design->category" required :options="['classic' => 'Klasyczny', 'birthday' => 'Urodzinowy', 'christmas' => 'Świąteczny', 'valentine' => 'Walentynkowy', 'b2b' => 'Firmowy B2B', 'contest' => 'Konkursowy']" />
            <div class="grid grid-2">
                <x-field name="season_from" label="Sezon od (MM-DD)" :value="$design->season_from" placeholder="11-15" />
                <x-field name="season_to" label="Sezon do (MM-DD)" :value="$design->season_to" placeholder="12-24" />
            </div>
            <x-field name="template_ids" label="Tylko dla rodzajów voucherów" type="select" :multiple="true" :options="$templates" :value="$design->template_ids ?? []" hint="Puste = wszystkie" />
            <x-field name="active" label="Aktywny" type="checkbox" :value="$design->active" />
            <x-field name="is_default" label="Wzór domyślny (preselekcja w skanerze)" type="checkbox" :value="$design->is_default" />
        </div>
        <div class="card">
            <h3>Wygląd</h3>
            <div class="grid grid-2">
                <x-field name="width_mm" label="Szerokość (mm)" type="number" :value="$cfg['width_mm']" />
                <x-field name="height_mm" label="Wysokość (mm)" type="number" :value="$cfg['height_mm']" />
                <x-field name="background_color" label="Tło" type="color" :value="$cfg['background_color']" />
                <x-field name="accent_color" label="Akcent" type="color" :value="$cfg['accent_color']" />
                <x-field name="text_color" label="Tekst" type="color" :value="$cfg['text_color']" />
            </div>
            <x-field name="font_heading" label="Czcionka nagłówków" type="select" :options="$fontOptions" :value="$cfg['fonts']['heading']" required />
            <x-field name="font_body" label="Czcionka treści" type="select" :options="$fontOptions" :value="$cfg['fonts']['body']" required />
            <x-field name="font_dedication" label="Czcionka dedykacji" type="select" :options="$fontOptions" :value="$cfg['fonts']['dedication']" required />
            <x-field name="title" label="Tytuł" :value="$cfg['title']" />
            <x-field name="footer" label="Krótki regulamin / stopka" type="textarea" :value="$cfg['footer']" />
            <x-field name="background" label="Grafika tła / ramka (PNG/JPG)" type="file" attrs='accept="image/*"' />
            @if ($design->background_path)<x-field name="remove_background" label="Usuń grafikę tła" type="checkbox" />@endif
            <x-field name="logo" label="Logo (sieci lub lokalu)" type="file" attrs='accept="image/*"' />
        </div>
        <div class="card">
            <h3>Elementy i układ (mm, pt)</h3>
            @foreach ($labels as $key => $label)
                @php $e = $cfg['elements'][$key]; @endphp
                <fieldset>
                    <legend><label class="check" style="display:inline-flex"><input type="hidden" name="el[{{ $key }}][visible]" value="0"><input type="checkbox" name="el[{{ $key }}][visible]" value="1" @checked($e['visible'] ?? true)> {{ $label }}</label></legend>
                    <div class="grid grid-3">
                        <div><label>X</label><input type="number" step="0.5" name="el[{{ $key }}][x]" value="{{ $e['x'] }}"></div>
                        <div><label>Y</label><input type="number" step="0.5" name="el[{{ $key }}][y]" value="{{ $e['y'] }}"></div>
                        <div><label>{{ in_array($key, ['qr', 'logo']) ? 'Rozmiar (mm)' : 'Rozmiar (pt)' }}</label><input type="number" step="0.5" name="el[{{ $key }}][size]" value="{{ $e['size'] }}"></div>
                    </div>
                    @unless (in_array($key, ['qr', 'logo']))
                    <div class="grid grid-3">
                        <div><label>Grubość</label><select name="el[{{ $key }}][weight]"><option value="normal" @selected(($e['weight'] ?? '') === 'normal')>normalna</option><option value="bold" @selected(($e['weight'] ?? '') === 'bold')>pogrubiona</option></select></div>
                        <div><label>Wyrównanie</label><select name="el[{{ $key }}][align]">@foreach (['left' => 'lewo', 'center' => 'środek', 'right' => 'prawo'] as $k => $l)<option value="{{ $k }}" @selected(($e['align'] ?? 'left') === $k)>{{ $l }}</option>@endforeach</select></div>
                        <div><label>Kolor</label><input type="color" name="el[{{ $key }}][color]" value="{{ $e['color'] ?? ($key === 'amount' ? $cfg['accent_color'] : $cfg['text_color']) }}"></div>
                    </div>
                    @endunless
                </fieldset>
            @endforeach
        </div>
        <button class="btn block">Zapisz wzór</button>
    </div>
    <div style="position:sticky;top:16px;">
        <div class="card">
            <div class="spread"><h3>Podgląd na żywo</h3>@if ($design->exists)<a class="btn small ghost" target="_blank" href="/wzory/{{ $design->id }}/pdf">Podgląd PDF</a>@endif</div>
            <div class="grid grid-3">
                <input name="sample_amount" value="200,00 zł" aria-label="Przykładowa kwota">
                <input name="sample_recipient" value="Dla: Anny" aria-label="Przykładowy odbiorca">
                <input name="sample_dedication" value="Wszystkiego najlepszego!" aria-label="Przykładowa dedykacja">
            </div>
            <div class="preview-wrap" style="margin-top:12px;"><div id="preview">{!! $preview !!}</div></div>
            <p class="muted">Test polskich znaków: zażółć gęślą jaźń — ZAŻÓŁĆ GĘŚLĄ JAŹŃ</p>
        </div>
    </div>
</div>
</form>
@endsection
@push('scripts')<script src="/js/designer.js?v=1"></script>@endpush
