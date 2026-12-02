<?php

namespace App\Services\Scanner;

use App\Exceptions\DomainException;
use App\Models\Location;
use App\Models\Shift;
use App\Services\Audit;
use App\Services\OperationContext;

/** Cash shifts of a location: every scanner operation is attached to the open shift. */
final class ShiftService
{
    public function current(Location $location): ?Shift
    {
        return Shift::where('location_id', $location->id)->whereNull('closed_at')->latest('opened_at')->first();
    }

    /** Returns the open shift, opening one automatically on the first operation of the day. */
    public function ensureOpen(Location $location, ?int $staffId): Shift
    {
        return $this->current($location) ?? Shift::create([
            'company_id' => $location->company_id,
            'location_id' => $location->id,
            'opened_by_staff_id' => $staffId,
            'opened_at' => now(),
        ]);
    }

    public function close(OperationContext $ctx, Shift $shift, ?int $declaredCash, ?string $note): Shift
    {
        if ($shift->company_id !== $ctx->company->id || $shift->closed_at) {
            throw DomainException::make('shift.closed', 'Zmiana jest już zamknięta.');
        }
        if (! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Zamknięcie zmiany wymaga PIN-u managera / kierownika zmiany.', 403);
        }
        $shift->forceFill([
            'closed_at' => now(),
            'closed_by_staff_id' => $ctx->authorizedBy?->staff_member_id ?? $ctx->staff?->id,
            'declared_cash' => $declaredCash,
            'note' => $note,
        ])->save();
        Audit::log($ctx, 'shift.closed', $shift, data: ['declared_cash' => $declaredCash]);

        return $shift;
    }
}
