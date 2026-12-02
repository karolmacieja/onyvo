@extends('layouts.marketing')
@section('title', 'Cennik')
@php use App\Support\Money; use App\Enums\Module; @endphp
@section('content')
<section class="section">
<h1>Cennik</h1>
<p>Cena = <strong>opłata podstawowa</strong> (pakiet lub wybrane moduły) + <strong>składnik za aktywnych użytkowników</strong> + opcjonalne dodatki. Moduł opinii Google w każdym pakiecie w standardzie.</p>
<div class="grid grid-3">
@foreach ($plans as $p)
<div class="plan {{ $loop->index === 2 ? 'featured' : '' }}"><h3>{{ $p->name }}</h3>
<div class="price">{{ Money::format((int) $p->base_fee) }}<small class="muted">/mies.</small></div>
<p class="muted">{{ $p->description }}</p>
<p>+ {{ $p->user_tiers ? 'progi za użytkowników' : Money::format((int) $p->per_user_fee).' za aktywnego użytkownika' }}@if ($p->included_users) (pierwsze {{ $p->included_users }} w cenie)@endif</p>
<ul>@foreach ($p->modules as $m)<li>{{ Module::tryFrom($m)?->label() }}</li>@endforeach</ul>
<a class="btn block" href="/demo">Zapytaj o pakiet</a></div>
@endforeach
</div>
@if ($modules->isNotEmpty())
<h2>Kompozytor własnego pakietu</h2>
<div class="card"><table class="t">@foreach (Module::cases() as $m)<tr><td>{{ $m->label() }}</td><td class="num">{{ in_array($m->value, Module::standard(), true) ? 'w standardzie' : (isset($modules[$m->value]) ? Money::format((int) $modules[$m->value]).'/mies.' : 'wycena') }}</td></tr>@endforeach</table></div>
@endif
@if ($addons->isNotEmpty())
<h2>Dodatki</h2>
<div class="card"><table class="t">@foreach ($addons as $a)<tr><td>{{ $a->name }}</td><td class="num">{{ Money::format((int) $a->monthly_fee) }}/mies.@if ($a->setup_fee) + {{ Money::format((int) $a->setup_fee) }} wdrożenie @endif</td></tr>@endforeach</table></div>
@endif
</section>
@endsection
