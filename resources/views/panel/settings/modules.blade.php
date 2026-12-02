@extends('layouts.panel')
@section('title', 'Moduły')
@section('content')
<h1>Moduły i funkcje (Feature Flags)</h1>
<p class="muted">Poziom 1 — pakiet wykupiony u operatora (twarda granica). Poziom 2 — tutaj możesz w każdej chwili wyłączyć i ponownie włączyć dowolny moduł lub podmoduł. Wyłączenie ukrywa funkcję w panelu, skanerze, sklepie i aplikacji, <strong>bez usuwania danych historycznych</strong> i bez wpływu na księgę i raporty archiwalne.</p>
<div class="grid grid-2">
@foreach ($matrix as $key => $m)
<div class="card" @unless ($m['entitled']) style="opacity:.55" @endunless>
    <div class="spread"><strong>{{ $m['label'] }}</strong>
    @if ($m['entitled'])
        <form method="post" action="/moduly">@csrf<input type="hidden" name="feature" value="{{ $key }}"><input type="hidden" name="enabled" value="{{ $m['enabled'] ? 0 : 1 }}"><button class="btn small {{ $m['enabled'] ? 'ghost' : 'accent' }}">{{ $m['enabled'] ? 'Wyłącz' : 'Włącz' }}</button></form>
    @else <span class="badge">poza pakietem</span> @endif</div>
    @if ($m['entitled'] && $m['enabled'])
        @foreach ($m['submodules'] as $sk => $s)
            <div class="spread" style="margin-top:6px"><span>{{ $s['label'] }}</span>
            <form method="post" action="/moduly">@csrf<input type="hidden" name="feature" value="{{ $sk }}"><input type="hidden" name="enabled" value="{{ $s['enabled'] ? 0 : 1 }}"><button class="btn small {{ $s['enabled'] ? 'ghost' : 'accent' }}">{{ $s['enabled'] ? 'Wyłącz' : 'Włącz' }}</button></form></div>
        @endforeach
    @endif
</div>
@endforeach
</div>
@endsection
