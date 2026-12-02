<?php

namespace App\Services\Bookings;

use App\Exceptions\DomainException;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Models\Company;
use App\Models\User;
use App\Services\Customers\CustomerDirectory;
use App\Services\Customers\EventHistory;
use App\Services\Tenancy\Features;
use App\Support\Codes;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** ORYVO Bookings (Stage 5): tables / rooms / stations / services with fixed slots per resource. */
final class BookingService
{
    /** @return string[] free slot start times (H:i) for a resource on a date */
    public function freeSlots(BookingResource $resource, CarbonInterface $date): array
    {
        [$open, $close] = $resource->opening_hours[(string) $date->isoWeekday()] ?? [null, null];
        if (! $open) {
            return [];
        }
        $start = Carbon::parse($date->toDateString().' '.$open);
        $end = Carbon::parse($date->toDateString().' '.$close);
        $taken = Booking::where('booking_resource_id', $resource->id)->whereIn('status', ['PENDING', 'CONFIRMED'])
            ->whereDate('starts_at', $date->toDateString())->get(['starts_at', 'ends_at']);
        $slots = [];
        for ($t = $start->copy(); $t->copy()->addMinutes($resource->slot_minutes) <= $end; $t->addMinutes($resource->slot_minutes)) {
            $tEnd = $t->copy()->addMinutes($resource->slot_minutes);
            $busy = $taken->contains(fn ($b) => $b->starts_at < $tEnd && $b->ends_at > $t);
            if (! $busy && $t->isFuture()) {
                $slots[] = $t->format('H:i');
            }
        }

        return $slots;
    }

    public function book(Company $company, BookingResource $resource, CarbonInterface $startsAt, array $guest, ?User $user, string $source = 'pwa'): Booking
    {
        if (! Features::enabled($company, 'bookings') || $resource->company_id !== $company->id || ! $resource->active) {
            throw DomainException::make('booking.unavailable', 'Rezerwacje są niedostępne.');
        }
        $party = (int) ($guest['party_size'] ?? 2);
        if ($party < 1 || $party > $resource->capacity) {
            throw DomainException::make('booking.capacity', 'Maksymalna liczba osób: '.$resource->capacity.'.');
        }
        if (! in_array($startsAt->format('H:i'), $this->freeSlots($resource, $startsAt), true)) {
            throw DomainException::make('booking.slot_taken', 'Ten termin jest już zajęty lub niedostępny.');
        }
        $phone = Codes::normalizePhone($guest['phone'] ?? null);
        $email = Codes::normalizeEmail($guest['email'] ?? null);
        if (! $user && ($phone || $email)) {
            $user = app(CustomerDirectory::class)->findOrCreate($phone, $email, $guest['name'] ?? null);
        }

        return DB::transaction(function () use ($company, $resource, $startsAt, $guest, $user, $source, $party, $phone, $email) {
            BookingResource::whereKey($resource->id)->lockForUpdate()->first();
            if (! in_array($startsAt->format('H:i'), $this->freeSlots($resource, $startsAt), true)) {
                throw DomainException::make('booking.slot_taken', 'Ten termin właśnie został zajęty.');
            }
            $b = Booking::create([
                'company_id' => $company->id, 'location_id' => $resource->location_id, 'booking_resource_id' => $resource->id,
                'user_id' => $user?->id, 'guest_name' => $guest['name'] ?? ($user?->displayName() ?? 'Gość'),
                'guest_phone' => $phone, 'guest_email' => $email, 'party_size' => $party,
                'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes($resource->slot_minutes),
                'note' => $guest['note'] ?? null, 'source' => $source,
            ]);
            if ($user) {
                app(CustomerDirectory::class)->ensureMembership($user, $company, $resource->location, 'booking');
            }
            EventHistory::record($company, $user?->id, 'BOOKING_CREATED', $resource->location, $b);

            return $b;
        });
    }

    public function setStatus(Booking $booking, string $status): Booking
    {
        if (! in_array($status, ['PENDING', 'CONFIRMED', 'COMPLETED', 'NO_SHOW', 'CANCELLED'], true)) {
            throw DomainException::make('booking.status', 'Nieznany status.');
        }
        $booking->status = $status;
        $booking->save();
        EventHistory::record($booking->company, $booking->user_id, 'BOOKING_'.$status, $booking->location, $booking);

        return $booking;
    }
}
