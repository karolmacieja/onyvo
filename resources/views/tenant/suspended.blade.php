@extends('layouts.base', ['titleSuffix' => $company->displayName()])
@section('body')<div class="container" style="padding:80px 16px;text-align:center"><h1>{{ $company->displayName() }}</h1><p class="muted">Serwis jest chwilowo niedostępny. Zapraszamy później.</p></div>@endsection
