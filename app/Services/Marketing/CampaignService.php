<?php

namespace App\Services\Marketing;

use App\Exceptions\DomainException;
use App\Mail\BrandedMail;
use App\Models\Campaign;
use App\Models\CompanyMembership;
use App\Services\Crm\Segments;
use App\Services\Notifications\Messenger;
use App\Services\Notifications\PushService;
use App\Support\Hosts;

/**
 * ORYVO Marketing (Stage 5): multi-channel campaigns that only reach customers with the consent for THAT company
 * and THAT channel (consents are never shared across companies).
 */
final class CampaignService
{
    public function __construct(private readonly Messenger $messenger, private readonly PushService $push, private readonly Segments $segments) {}

    public function audience(Campaign $c)
    {
        $column = ['email' => 'consent_marketing_email', 'sms' => 'consent_marketing_sms', 'push' => 'consent_marketing_push'][$c->channel];
        $q = CompanyMembership::forCompany($c->company_id)->where('status', 'ACTIVE')->with('user');
        $seg = $c->segment ?? [];
        if (! empty($seg['tag'])) {
            $q->whereJsonContains('tags', $seg['tag']);
        }
        if (! empty($seg['inactive_days'])) {
            $q->where(fn ($w) => $w->whereNull('last_visit_at')->orWhere('last_visit_at', '<', now()->subDays((int) $seg['inactive_days'])));
        }
        $all = $q->get();
        if (! empty($seg['rfm'])) {
            $ids = $this->segments->rfm($c->company)->where('segment', $seg['rfm'])->pluck('membership_id')->all();
            $all = $all->whereIn('id', $ids);
        }

        return [$all->filter(fn ($m) => $m->{$column}), $all->reject(fn ($m) => $m->{$column})];
    }

    public function send(Campaign $c): Campaign
    {
        if (! in_array($c->status, ['DRAFT', 'SCHEDULED'], true)) {
            throw DomainException::make('campaign.sent', 'Kampania została już wysłana.');
        }
        $c->update(['status' => 'SENDING']);
        [$targets, $skipped] = $this->audience($c);
        $company = $c->company;
        $sent = 0;
        foreach ($targets as $m) {
            $u = $m->user;
            $ok = match ($c->channel) {
                'email' => $u->email ? $this->messenger->email($company, $u->email, new BrandedMail($company, $c->subject ?: $c->name, $c->subject ?: $c->name,
                    preg_split('/\R{2,}/', $c->body), Hosts::url(Hosts::tenant($company->slug), '/'), 'Otwórz aplikację'), 'campaign') : false,
                'sms' => $u->phone ? $this->messenger->sms($company, $u->phone, mb_substr($c->body, 0, 300).' Rezygnacja: '.Hosts::url(Hosts::tenant($company->slug), 'zgody'), 'campaign') : false,
                'push' => $this->push->send($u->id, $company, $c->subject ?: $company->displayName(), mb_substr($c->body, 0, 200), Hosts::url(Hosts::tenant($company->slug), '/'), 'campaign') > 0,
                default => false,
            };
            $sent += $ok ? 1 : 0;
        }
        $c->update(['status' => 'SENT', 'sent_at' => now(), 'recipients_count' => $sent, 'skipped_count' => $skipped->count()]);

        return $c;
    }

    public function sendDue(): int
    {
        $n = 0;
        foreach (Campaign::where('status', 'SCHEDULED')->where('scheduled_at', '<=', now())->get() as $c) {
            $this->send($c);
            $n++;
        }

        return $n;
    }
}
