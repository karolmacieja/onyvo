@extends('layouts.scanner')
@section('title', 'PIN')
@section('content')
<div style="text-align:center;margin:10px 0 6px"><div class="avatar" style="width:56px;height:56px;margin:0 auto 10px"><x-icon name="user-round" size="26" /></div><h1 style="margin:0">Wpisz swój PIN</h1><p class="muted" style="margin:4px 0 0">{{ $device->location->name }}</p></div>
<form method="post" action="/pin" id="pinForm">@csrf
    <input type="hidden" name="pin" id="pinValue">
    <div class="pin-dots" id="pinDots"></div>
    <div class="pinpad">
        @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $d)<button type="button" data-d="{{ $d }}">{{ $d }}</button>@endforeach
        <button type="button" data-d="clear">⌫</button><button type="button" data-d="0">0</button><button type="submit" style="background:var(--mint);font-weight:700">OK</button>
    </div>
</form>
@endsection
