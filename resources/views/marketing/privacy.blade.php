@extends('layouts.marketing')
@section('title', 'Polityka prywatności')
@php $o = config('ovyly.owner'); @endphp
@section('content')
<section class="section" style="max-width:820px">
<h1>Polityka prywatności</h1>
<p><em>Wersja robocza — do weryfikacji prawnej przed uruchomieniem produkcyjnym.</em></p>
<h3>Administrator danych</h3><p>{{ $o['name'] }}, {{ $o['address'] }}, NIP {{ $o['nip'] }}, e-mail: {{ $o['email'] }}. Inspektor Ochrony Danych: {{ $o['iod_email'] }}.</p>
<h3>Jedna tożsamość, oddzielne programy</h3><p>Konto klienta (numer telefonu / e-mail) jest jedno dla całej platformy OVYLY, ale dane programu lojalnościowego, historia transakcji i zgody marketingowe są przechowywane osobno dla każdej firmy (company_memberships). Firma uzyskuje dostęp do danych klienta dopiero po jego pierwszej wizycie lub rejestracji w jej programie. Nie udostępniamy automatycznie danych wszystkim przedsiębiorcom w sieci OVYLY.</p>
<h3>Zgody</h3><p>Zgody marketingowe udzielane są osobno dla każdej firmy i każdego kanału (e-mail, SMS, push) i mogą być wycofane w aplikacji w zakładce „Moje konto”. Historia zgód jest rejestrowana.</p>
<h3>Cele i podstawy</h3><p>Realizacja umowy (vouchery, program lojalnościowy, rezerwacje), obowiązki prawne (księgowość, podatki), prawnie uzasadniony interes (bezpieczeństwo, przeciwdziałanie nadużyciom), zgoda (marketing).</p>
<h3>Prawa</h3><p>Dostęp, sprostowanie, usunięcie, ograniczenie, przeniesienie danych, sprzeciw, skarga do Prezesa UODO.</p>
</section>
@endsection
