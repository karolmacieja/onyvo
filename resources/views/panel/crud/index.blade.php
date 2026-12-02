@extends('layouts.panel')
@section('title', $r->title())
@section('content')
<div class="spread"><h1>{{ $r->title() }}</h1><a class="btn accent" href="/zasoby/{{ $key }}/nowy">+ Dodaj {{ $r->singular() }}</a></div>
@if ($r->description())<p class="muted">{{ $r->description() }}</p>@endif
<div class="card table-wrap">
    <table class="t">
        <thead><tr>@foreach ($r->columns() as [$label, $fn])<th>{{ $label }}</th>@endforeach<th></th></tr></thead>
        <tbody>
        @forelse ($items as $item)
            <tr>
                @foreach ($r->columns() as [$label, $fn])<td>{{ $fn($item) }}</td>@endforeach
                <td class="num">
                    <a class="btn small ghost" href="/zasoby/{{ $key }}/{{ $item->id }}">Edytuj</a>
                    <form class="inline-form" method="post" action="/zasoby/{{ $key }}/{{ $item->id }}/usun" onsubmit="return confirm('Usunąć?')">@csrf<button class="btn small ghost">Usuń</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="99" class="muted">Brak pozycji.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $items->links('panel.pagination') }}
</div>
@endsection
