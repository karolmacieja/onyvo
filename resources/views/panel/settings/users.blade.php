@extends('layouts.panel')
@section('title', 'Użytkownicy panelu')
@section('content')
<h1>Użytkownicy panelu</h1>
<p class="muted">Właściciel / administrator widzi całą sieć. Manager lokalu widzi wyłącznie przypisane lokale (raporty, personel, urządzenia, rezerwacje).</p>
<div class="card table-wrap"><table class="t"><thead><tr><th>Użytkownik</th><th>Rola</th><th>Lokale (manager)</th><th></th></tr></thead><tbody>
@foreach ($users as $u)<tr><td>{{ $u->name }}<br><small>{{ $u->email }}</small> @if ($u->blocked_at)<span class="badge danger">zablokowany</span>@endif</td><td>{{ $u->roleLabel() }}</td>
<td colspan="2"><form method="post" action="/uzytkownicy/{{ $u->id }}" class="row">@csrf
<select name="locations[]" multiple size="3" style="max-width:260px">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($u->locations->contains($l))>{{ $l->name }}</option>@endforeach</select>
<label class="check"><input type="hidden" name="blocked" value="0"><input type="checkbox" name="blocked" value="1" @checked($u->blocked_at)> zablokuj</label><button class="btn small">Zapisz</button></form></td></tr>@endforeach
</tbody></table></div>
<form method="post" action="/uzytkownicy" class="card" style="max-width:640px">@csrf<h3>Dodaj użytkownika</h3>
    <x-field name="name" label="Imię i nazwisko" required /><x-field name="email" label="E-mail" type="email" required />
    <x-field name="role" label="Rola" type="select" :options="['ADMIN' => 'Administrator sieci', 'MANAGER' => 'Manager lokalu']" required />
    <x-field name="locations" label="Lokale (dla managera)" type="select" :multiple="true" :options="$locations->pluck('name', 'id')->all()" />
    <x-field name="password" label="Hasło startowe (min. 10 znaków)" type="password" required />
    <button class="btn">Dodaj</button>
</form>
@endsection
