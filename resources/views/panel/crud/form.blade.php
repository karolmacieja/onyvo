@extends('layouts.panel')
@section('title', $r->title())
@section('content')
<h1>{{ $model ? 'Edycja' : 'Nowy' }}: {{ $r->singular() }}</h1>
<form method="post" action="/zasoby/{{ $key }}{{ $model ? '/'.$model->id : '' }}" class="card" style="max-width:760px;">
    @csrf
    @foreach ($fields as $name => $f)
        @php $type = $f['type'] ?? 'text'; @endphp
        <x-field :name="$name" :label="$f['label']"
            :type="match ($type) { 'money', 'money_list', 'list' => 'text', 'multiselect' => 'select', 'datetime' => 'datetime-local', default => $type }"
            :multiple="$type === 'multiselect'" :options="$f['options'] ?? []" :hint="$f['hint'] ?? null"
            :required="in_array('required', $f['rules'] ?? [], true)" :value="$r->formValue($model, $name, $f)" />
    @endforeach
    <div class="row"><button class="btn">Zapisz</button><a class="btn ghost" href="/zasoby/{{ $key }}">Anuluj</a></div>
</form>
@endsection
