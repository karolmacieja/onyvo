@extends('layouts.marketing')
@section('title', 'Umów demo')
@section('content')
<section class="section" style="max-width:680px">
<h1>Umów prezentację OVYLY</h1>
<form method="post" action="/demo" class="card">@csrf
    <input type="text" name="website" style="display:none" tabindex="-1" autocomplete="off">
    <x-field name="name" label="Imię i nazwisko" required /><x-field name="email" label="E-mail" type="email" required /><x-field name="phone" label="Telefon" />
    <x-field name="company" label="Firma / sieć" />
    <x-field name="industry" label="Branża" type="select" :options="['gastro' => 'Gastronomia', 'hotel' => 'Hotele', 'beauty' => 'Barber / beauty', 'fitness' => 'Fitness', 'services' => 'Inne usługi']" />
    <x-field name="locations_count" label="Liczba lokali" type="number" />
    <x-field name="message" label="Wiadomość" type="textarea" />
    <label class="check"><input type="checkbox" name="consent" value="1" required> <span>Zgadzam się na kontakt w sprawie prezentacji. Administrator: {{ config('ovyly.owner.name') }}.</span></label>
    <button class="btn accent big">Wyślij</button>
</form>
</section>
@endsection
