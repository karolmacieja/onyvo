@extends('layouts.tenant')
@section('title', 'Regulamin')
@section('content')
<div class="page-head"><h1>Regulamin</h1><p>Zasady sprzedaży i korzystania z voucherów.</p></div>
<div class="card" style="white-space:pre-line">{{ app('tenant')->setting('shop_terms') ?: "1. Sprzedawcą voucherów jest ".app('tenant')->name.".\n2. Voucher kwotowy jest bonem różnego przeznaczenia (MPV) i może być wykorzystany w lokalach sieci zgodnie z opisanym zasięgiem do daty ważności.\n3. Voucher na okaziciela może zrealizować każda osoba okazująca kod.\n4. Niewykorzystany voucher kupiony przez internet można zwrócić w ciągu 14 dni od zakupu.\n5. Niewykorzystane saldo po terminie ważności przepada.\n6. Reklamacje: ".(app('tenant')->contact_email ?? '') }}</div>
@endsection
