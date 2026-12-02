@extends('layouts.scanner')
@section('title', 'PIN')
@section('content')
<h1 style="text-align:center">Wpisz PIN</h1>
<form method="post" action="/pin" id="pinForm">@csrf
    <input type="hidden" name="pin" id="pinValue">
    <div class="pin-dots" id="pinDots"></div>
    <div class="pinpad">
        @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $d)<button type="button" data-d="{{ $d }}">{{ $d }}</button>@endforeach
        <button type="button" data-d="clear">⌫</button><button type="button" data-d="0">0</button><button type="submit" style="background:var(--mint);font-weight:700">OK</button>
    </div>
</form>
@endsection
