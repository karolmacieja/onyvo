@extends('layouts.tenant')
@section('title', 'Kod nagrody')
@section('content')
<div class="loyalty-card" style="text-align:center" id="dynamicQr" data-target="{{ $target }}">
    <h1>{{ $label }}</h1>
    <small>{{ $scope }}</small>
    <div class="qr-box" id="dynQr"></div>
    <div class="progress"><div id="dynBar" style="width:100%"></div></div>
    <p style="color:#C9DAD4;font-size:.88rem;margin-bottom:0">Kod odświeża się automatycznie i jest ważny 60 sekund — zrzut ekranu nie zadziała. Pokaż go obsłudze.</p>
</div>
@endsection
