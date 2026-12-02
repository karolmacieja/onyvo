<?php

namespace App\Services\Bookings;

use App\Mail\BrandedMail;
use App\Models\Booking;
use App\Services\Notifications\Messenger;
use App\Services\Notifications\PushService;
use App\Support\Hosts;

/**
 * Transactional booking messages (no marketing consent needed): received / confirmed / cancelled / reminder.
 * SMS when a phone is known, otherwise e-mail; plus push to the customer's apps of this company.
 */
final class BookingNotifier
{
    public function __construct(private readonly Messenger $messenger, private readonly PushService $push) {}

    public function manageUrl(Booking $b): string
    {
        return Hosts::url(Hosts::tenant($b->company->slug), 'rezerwacja/'.$b->manage_token);
    }

    public function send(Booking $b, string $event): bool
    {
        $b->loadMissing('company', 'location', 'resource');
        $c = $b->company;
        $when = $b->starts_at->format('d.m.Y').' o '.$b->starts_at->format('H:i');
        $where = $b->location->name.($b->location->address ? ', '.$b->location->address : '');
        [$title, $line] = match ($event) {
            'created' => ['Rezerwacja przyjęta', "Przyjęliśmy rezerwację na {$when} ({$b->party_size} os.), {$where}. Potwierdzimy ją wkrótce."],
            'confirmed' => ['Rezerwacja potwierdzona', "Czekamy na Ciebie {$when} ({$b->party_size} os.), {$where}."],
            'cancelled' => ['Rezerwacja odwołana', "Rezerwacja na {$when} w {$b->location->name} została odwołana."],
            'reminder' => ['Przypomnienie o rezerwacji', "Przypominamy: {$when}, {$where} ({$b->party_size} os.)."],
            default => ['Rezerwacja', $when],
        };
        $url = $this->manageUrl($b);
        $ok = false;
        if ($b->guest_phone) {
            $ok = $this->messenger->sms($c, $b->guest_phone, $c->displayName().': '.$line.($event !== 'cancelled' ? ' Zmiana/odwołanie: '.$url : ''), 'booking_'.$event);
        } elseif ($b->guest_email) {
            $ok = $this->messenger->email($c, $b->guest_email, new BrandedMail($c, $title.' — '.$c->displayName(), $title, [$line],
                $event !== 'cancelled' ? $url : null, 'Zarządzaj rezerwacją'), 'booking_'.$event);
        }
        if ($b->user_id) {
            $ok = $this->push->send($b->user_id, $c, $title, $line, $url, 'booking_'.$event) > 0 || $ok;
        }

        return $ok;
    }

    /** Scheduler: reminders `bookings.reminder_hours` (default 24) before the visit. */
    public function sendReminders(): int
    {
        $n = 0;
        Booking::query()->whereIn('status', ['PENDING', 'CONFIRMED'])->whereNull('reminder_sent_at')
            ->whereBetween('starts_at', [now(), now()->addHours(48)])->with('company')->chunkById(100, function ($items) use (&$n) {
                foreach ($items as $b) {
                    $hours = (int) $b->company->setting('bookings.reminder_hours', 24);
                    if ($hours <= 0 || $b->starts_at->gt(now()->addHours($hours))) {
                        continue;
                    }
                    $this->send($b, 'reminder');
                    $b->forceFill(['reminder_sent_at' => now()])->save();
                    $n++;
                }
            });

        return $n;
    }
}
