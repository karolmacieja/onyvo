@props(['status'])
@php
    $s = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $cls = match ($s) { 'ACTIVE', 'PAID', 'SENT', 'CONFIRMED', 'COMPLETED', 'AVAILABLE', 'COMMITTED' => 'ok', 'PARTIALLY_USED', 'PENDING', 'SCHEDULED', 'TRIAL', 'DRY_RUN', 'GENERATED' => 'warn', 'CANCELLED', 'FAILED', 'EXPIRED', 'SUSPENDED', 'BLOCKED', 'NO_SHOW', 'ERROR', 'ROLLED_BACK' => 'danger', default => 'info' };
    $label = $status instanceof \App\Enums\VoucherStatus ? $status->label() : \App\Support\Labels::status($s);
@endphp
<span class="badge {{ $cls }}">{{ $label }}</span>
