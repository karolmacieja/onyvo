@if (session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
@if (session('error'))<div class="flash error">{{ session('error') }}</div>@endif
@if (session('info'))<div class="flash info">{{ session('info') }}</div>@endif
@if ($errors->any())
    <div class="flash error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
