@extends('layouts.scanner')
@section('title', 'Skanuj')
@section('content')
<h1>Skanuj kod</h1>
<video class="qr" id="qrVideo" playsinline muted hidden></video>
<p class="muted" id="qrHint">Skieruj aparat na kod QR / kreskowy albo wpisz kod ręcznie.</p>
<form method="post" action="/podglad" id="scanForm">@csrf
    <x-field name="code" label="Kod vouchera, karty lub telefon klienta" :value="request('kod')" required attrs='autocomplete="off" autocapitalize="characters" id="codeInput" style="font-size:1.3rem"' />
    <div class="row"><button class="btn big" style="flex:1">Dalej</button><button type="button" class="btn big ghost" id="camBtn"><x-icon name="scan-line" size="20" />Aparat</button></div>
</form>
@endsection
