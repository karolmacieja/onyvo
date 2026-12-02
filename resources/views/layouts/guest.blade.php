@extends('layouts.base')
@section('body')
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--navy);padding:16px;">
    <div class="card" style="width:100%;max-width:420px;">
        <div class="logo" style="margin-bottom:12px;">OVYLY<b style="color:var(--mint)">.</b></div>
        <x-flash />
        @yield('content')
    </div>
</div>
@endsection
