@extends('layouts.panel')
@section('title', 'Automatyzacje')
@section('content')
<h1>Automatyzacje marketingowe</h1>
<p class="muted">Uruchamiane codziennie. Wiadomość trafia tylko do klientów ze zgodą dla {{ $company->name }} w wybranym kanale; każdy klient
dostaje automatyzację najwyżej raz w okresie karencji. Prezent urodzinowy trafia do aplikacji klienta także bez zgody marketingowej.
W treści: <code>{imie}</code>, <code>{firma}</code>, <code>{prezent}</code>.</p>
@foreach ($items as $kind => $a)
<form method="post" action="/automatyzacje/{{ $kind }}" class="card">@csrf
    <div class="spread"><h3>{{ \App\Models\Automation::KINDS[$kind] }}</h3>
        <span class="muted">30 dni: {{ $stats[$kind]->runs ?? 0 }} uruchomień, {{ $stats[$kind]->delivered ?? 0 }} dostarczonych</span></div>
    <x-field name="active" label="Aktywna" type="checkbox" :value="$a->active" />
    <div class="grid grid-3">
        <x-field name="channel" label="Kanał" type="select" :options="['email' => 'E-mail', 'sms' => 'SMS', 'push' => 'Push']" :value="$a->channel" required />
        @if ($kind === 'REACTIVATION')<x-field name="inactive_days" label="Brak wizyty od (dni)" type="number" :value="$a->inactive_days ?? 60" />@endif
        <x-field name="cooldown_days" label="Karencja (dni)" type="number" :value="$a->cooldown_days" required />
    </div>
    <x-field name="subject" label="Temat / tytuł" :value="$a->subject" />
    <x-field name="body" label="Treść" type="textarea" :value="$a->body" required />
    <div class="grid grid-3">
        <x-field name="bonus_points" label="Punkty w prezencie" type="number" :value="$a->bonus_points" />
        <x-field name="reward_id" label="Nagroda w prezencie" type="select" :options="$rewards" :value="$a->reward_id" />
        <x-field name="voucher_template_id" label="Voucher PROMO w prezencie" type="select" :options="$templates" :value="$a->voucher_template_id" />
    </div>
    <div class="row"><button class="btn">Zapisz</button>
    @if ($a->exists)<button class="btn ghost" formaction="/automatyzacje/{{ $kind }}/podglad">Ilu klientów dziś?</button>@endif</div>
</form>
@endforeach
@endsection
