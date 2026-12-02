@extends('layouts.tenant')
@section('title', 'Kod nagrody')
@section('content')
<div class="card" style="text-align:center" id="dynamicQr" data-target="{{ $target }}">
    <h1>{{ $label }}</h1>
    <div class="muted">{{ $scope }}</div>
    <div class="qr-box" style="width:260px;margin:14px auto" id="dynQr"></div>
    <div class="progress"><div id="dynBar" style="width:100%"></div></div>
    <p class="muted">Kod odświeża się automatycznie i jest ważny 60 sekund — zrzut ekranu nie zadziała. Pokaż go obsłudze.</p>
</div>
@endsection
