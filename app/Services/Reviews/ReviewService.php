<?php

namespace App\Services\Reviews;

use App\Mail\BrandedMail;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\FeedbackMessage;
use App\Models\Location;
use App\Models\RatingSnapshot;
use App\Models\ReviewClick;
use App\Models\ReviewInvitation;
use App\Services\Notifications\Messenger;
use App\Services\Notifications\PushService;
use App\Services\OperationContext;
use App\Services\Tenancy\Features;
use App\Support\Hosts;
use Illuminate\Support\Str;

/**
 * Google reviews module: per-location review link, invitations after a visit (push/e-mail/SMS with a delay),
 * QR on printed confirmations, click tracking per location/channel/shift, optional "write to the manager" link.
 * Google policy: no review gating and NO incentives — reviews never earn points or rewards.
 */
final class ReviewService
{
    public function __construct(private readonly Messenger $messenger, private readonly PushService $push) {}

    public function scheduleAfterVisit(OperationContext $ctx, int $userId, string $trigger): ?ReviewInvitation
    {
        $company = $ctx->company;
        $location = $ctx->location;
        if (! $location || ! $location->googleReviewUrl() || ! Features::enabled($company, 'reviews.invitations')) {
            return null;
        }
        // At most one invitation per guest and location every 30 days.
        $recent = ReviewInvitation::where('company_id', $company->id)->where('location_id', $location->id)
            ->where('user_id', $userId)->where('created_at', '>', now()->subDays(30))->exists();
        if ($recent) {
            return null;
        }
        $m = CompanyMembership::where('company_id', $company->id)->where('user_id', $userId)->first();
        $channel = $this->channelFor($company, $m);
        if (! $channel) {
            return null;
        }
        $delay = (int) $company->setting('reviews.delay_minutes', 120);

        return ReviewInvitation::create([
            'company_id' => $company->id,
            'location_id' => $location->id,
            'user_id' => $userId,
            'token' => Str::random(32),
            'channel' => $channel,
            'trigger' => $trigger,
            'staff_member_id' => $ctx->staff?->id,
            'shift_id' => $ctx->shift?->id,
            'scheduled_at' => now()->addMinutes($delay),
        ]);
    }

    /** Invitation token for printing a QR on a confirmation (counted as channel "print"). */
    public function printInvitation(OperationContext $ctx): ?ReviewInvitation
    {
        if (! $ctx->location?->googleReviewUrl() || ! Features::enabled($ctx->company, 'reviews')) {
            return null;
        }

        return ReviewInvitation::create([
            'company_id' => $ctx->company->id, 'location_id' => $ctx->location->id, 'token' => Str::random(32),
            'channel' => 'print', 'trigger' => 'PRINT', 'staff_member_id' => $ctx->staff?->id, 'shift_id' => $ctx->shift?->id,
            'status' => 'SENT', 'scheduled_at' => now(), 'sent_at' => now(),
        ]);
    }

    public function sendDue(): int
    {
        $n = 0;
        ReviewInvitation::where('status', 'SCHEDULED')->where('scheduled_at', '<=', now())
            ->with('location', 'company', 'user')->chunkById(100, function ($items) use (&$n) {
                foreach ($items as $inv) {
                    $inv->status = $this->deliver($inv) ? 'SENT' : 'FAILED';
                    $inv->sent_at = now();
                    $inv->save();
                    $n++;
                }
            });

        return $n;
    }

    public function link(ReviewInvitation $inv): string
    {
        return Hosts::url(Hosts::tenant($inv->company->slug), 'opinia/'.$inv->token);
    }

    /** Redirect target for an invitation click; records the click. */
    public function click(ReviewInvitation $inv, string $target = 'google'): string
    {
        ReviewClick::create([
            'company_id' => $inv->company_id, 'location_id' => $inv->location_id, 'review_invitation_id' => $inv->id,
            'channel' => $inv->channel, 'target' => $target, 'staff_member_id' => $inv->staff_member_id, 'shift_id' => $inv->shift_id,
        ]);

        return (string) $inv->location->googleReviewUrl();
    }

    /** Direct link from the PWA "Oceń nas w Google" button. */
    public function directClick(Company $company, Location $location, string $channel = 'pwa'): ?string
    {
        if (! $location->googleReviewUrl()) {
            return null;
        }
        ReviewClick::create(['company_id' => $company->id, 'location_id' => $location->id, 'channel' => $channel, 'target' => 'google']);

        return $location->googleReviewUrl();
    }

    public function feedback(Company $company, Location $location, ?int $userId, ?string $contact, string $message): FeedbackMessage
    {
        $fb = FeedbackMessage::create([
            'company_id' => $company->id, 'location_id' => $location->id, 'user_id' => $userId,
            'contact' => $contact, 'message' => mb_substr($message, 0, 5000),
        ]);
        ReviewClick::create(['company_id' => $company->id, 'location_id' => $location->id, 'channel' => 'pwa', 'target' => 'manager']);
        $to = $location->manager_email ?: $company->contact_email;
        if ($to) {
            $this->messenger->email($company, $to, new BrandedMail($company, 'Wiadomość od gościa — '.$location->name, 'Nowa wiadomość od gościa',
                [$message, $contact ? 'Kontakt: '.$contact : 'Gość nie zostawił kontaktu.']), 'feedback');
        }

        return $fb;
    }

    /** Optional sync of rating & count from Google (daily). */
    public function syncRatings(PlacesProvider $places): int
    {
        $n = 0;
        foreach (Location::whereNotNull('google_place_id')->where('active', true)->with('company')->get() as $loc) {
            if (! Features::enabled($loc->company, 'reviews.sync')) {
                continue;
            }
            $r = $places->rating($loc->google_place_id);
            if ($r) {
                RatingSnapshot::updateOrCreate(['location_id' => $loc->id, 'taken_on' => now()->toDateString()],
                    ['rating' => $r['rating'], 'reviews_count' => $r['count']]);
                $n++;
            }
        }

        return $n;
    }

    private function channelFor(Company $company, ?CompanyMembership $m): ?string
    {
        if (! $m) {
            return null;
        }
        if ($m->consent_marketing_push && $this->push->hasSubscription($m->user_id, $company)) {
            return 'push';
        }
        if ($m->consent_marketing_email && $m->user?->email) {
            return 'email';
        }
        if ($m->consent_marketing_sms && $m->user?->phone) {
            return 'sms';
        }

        return null;
    }

    private function deliver(ReviewInvitation $inv): bool
    {
        $company = $inv->company;
        $link = $this->link($inv);
        $text = 'Dziękujemy za wizytę w '.$inv->location->name.'! Twoja opinia w Google bardzo nam pomoże.';

        return match ($inv->channel) {
            'push' => $this->push->send($inv->user_id, $company, $company->displayName(), $text, $link, 'review_invitation') > 0,
            'email' => $inv->user?->email ? $this->messenger->email($company, $inv->user->email, new BrandedMail($company,
                'Jak było w '.$inv->location->name.'?', 'Dziękujemy za wizytę!', [$text,
                    'Masz uwagi do wizyty? Napisz bezpośrednio do managera: '.Hosts::url(Hosts::tenant($company->slug), 'kontakt/'.$inv->location_id)],
                $link, 'Oceń nas w Google'), 'review_invitation') : false,
            'sms' => $inv->user?->phone ? $this->messenger->sms($company, $inv->user->phone, $text.' '.$link, 'review_invitation') : false,
            default => false,
        };
    }
}
