<?php

namespace App\Services\Marketing;

use App\Mail\BrandedMail;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\CompanyMembership;
use App\Models\UserReward;
use App\Services\Customers\EventHistory;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Notifications\Messenger;
use App\Services\Notifications\PushService;
use App\Services\OperationContext;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherIssuer;
use App\Support\Hosts;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * OVYLY Marketing automations (daily): WELCOME (new members), BIRTHDAY (gift on the birthday), REACTIVATION
 * (no visit for N days). Each customer is handled at most once per period / cooldown (`automation_runs`, unique).
 * Messages go only through channels the customer consented to for THIS company; an incentive (points, reward,
 * promo voucher) is only granted together with a message the customer actually receives, except birthday gifts,
 * which are part of the loyalty programme and also show up in the app.
 */
final class AutomationService
{
    public function __construct(private readonly Messenger $messenger, private readonly PushService $push) {}

    public function runDue(): int
    {
        $n = 0;
        foreach (Automation::where('active', true)->with('company')->get() as $a) {
            if (! $a->company->isOperational() || ! Features::enabled($a->company, 'marketing')) {
                continue;
            }
            $n += $this->run($a);
        }

        return $n;
    }

    public function run(Automation $a): int
    {
        $n = 0;
        foreach ($this->candidates($a) as $m) {
            $n += $this->handle($a, $m) ? 1 : 0;
        }

        return $n;
    }

    /** @return Collection<int, CompanyMembership> */
    public function candidates(Automation $a): Collection
    {
        $q = CompanyMembership::forCompany($a->company_id)->where('status', 'ACTIVE')->with('user');
        $recent = AutomationRun::where('automation_id', $a->id)->where('created_at', '>', now()->subDays(max(1, $a->cooldown_days)))->pluck('company_membership_id');

        return match ($a->kind) {
            'WELCOME' => $q->where('created_at', '>=', now()->subDays(2))->whereNotIn('id', $recent)->get(),
            'BIRTHDAY' => $q->whereNotNull('birthday')->whereMonth('birthday', now()->month)->whereDay('birthday', now()->day)->get(),
            'REACTIVATION' => $q->whereNotNull('last_visit_at')->where('last_visit_at', '<', now()->subDays(max(1, (int) $a->inactive_days)))->whereNotIn('id', $recent)->get(),
            default => collect(),
        };
    }

    public function periodKey(Automation $a): string
    {
        return match ($a->kind) {
            'WELCOME' => 'welcome',
            'BIRTHDAY' => now()->format('Y'),
            default => now()->format('Y-m-d'),
        };
    }

    private function handle(Automation $a, CompanyMembership $m): bool
    {
        $channel = $this->reachable($a, $m);
        if (! $channel && $a->kind !== 'BIRTHDAY') {
            return false;
        }
        try {
            $run = AutomationRun::create(['automation_id' => $a->id, 'company_membership_id' => $m->id, 'period_key' => $this->periodKey($a)]);
        } catch (QueryException) {
            return false; // already handled in this period (unique index)
        }
        $granted = DB::transaction(fn () => $this->grant($a, $m));
        $gift = $granted['label'] ?? 'niespodzianka';
        $delivered = $channel ? $this->deliver($a, $m, $channel, $gift) : false;
        $run->update(['delivered' => $delivered, 'granted' => $granted ?: null]);
        EventHistory::record($a->company, $m->user_id, 'AUTOMATION_'.$a->kind, null, $a, data: ['channel' => $channel, 'granted' => $granted]);

        return true;
    }

    private function reachable(Automation $a, CompanyMembership $m): ?string
    {
        $ok = match ($a->channel) {
            'email' => $m->consent_marketing_email && $m->user?->email,
            'sms' => $m->consent_marketing_sms && $m->user?->phone,
            'push' => $m->consent_marketing_push && $this->push->hasSubscription($m->user_id, $a->company),
            default => false,
        };

        return $ok ? $a->channel : null;
    }

    private function grant(Automation $a, CompanyMembership $m): array
    {
        $ctx = OperationContext::system($a->company);
        $labels = [];
        $out = [];
        if ($a->bonus_points > 0) {
            app(LoyaltyService::class)->record($ctx, $m, 'MANUAL', (int) $a->bonus_points, 0, 'auto:'.$a->id.':'.$m->id.':'.$this->periodKey($a), ['reason' => Automation::KINDS[$a->kind]]);
            $labels[] = $a->bonus_points.' pkt';
            $out['points'] = (int) $a->bonus_points;
        }
        if ($a->reward_id && $a->reward) {
            $ur = UserReward::create(['status' => 'AVAILABLE', 'company_id' => $a->company_id, 'company_membership_id' => $m->id, 'reward_id' => $a->reward_id,
                'source' => 'MANUAL', 'reason' => Automation::KINDS[$a->kind], 'expires_at' => now()->addDays($a->reward->valid_days ?: 30)]);
            $labels[] = $a->reward->name;
            $out['user_reward_id'] = $ur->id;
        }
        if ($a->voucher_template_id && Features::enabled($a->company, 'vouchers.promo')) {
            $v = app(VoucherIssuer::class)->issuePromo(OperationContext::automation($a->company, $a->company->onlineLocation()), [
                'template_id' => $a->voucher_template_id, 'campaign_name' => 'Automatyzacja: '.Automation::KINDS[$a->kind],
                'user_id' => $m->user_id, 'idempotency_key' => 'auto:'.$a->id.':'.$m->id.':'.$this->periodKey($a),
            ]);
            $labels[] = 'voucher '.($a->template?->name ?? '');
            $out['voucher_id'] = $v->id;
        }
        if ($labels) {
            $out['label'] = implode(' + ', $labels);
        }

        return $out;
    }

    private function deliver(Automation $a, CompanyMembership $m, string $channel, string $gift): bool
    {
        $c = $a->company;
        $vars = ['{imie}' => $m->user->name ?: 'Drogi Gościu', '{firma}' => $c->displayName(), '{prezent}' => $gift];
        $subject = strtr((string) $a->subject, $vars);
        $body = strtr($a->body, $vars);
        $url = Hosts::url(Hosts::tenant($c->slug), '/karta');

        return match ($channel) {
            'email' => $this->messenger->email($c, $m->user->email, new BrandedMail($c, $subject, $subject, preg_split('/\R{2,}/', $body), $url, 'Otwórz kartę'), 'automation_'.strtolower($a->kind)),
            'sms' => $this->messenger->sms($c, $m->user->phone, mb_substr(str_replace("\n", ' ', $body), 0, 300), 'automation_'.strtolower($a->kind)),
            'push' => $this->push->send($m->user_id, $c, $subject, mb_substr($body, 0, 200), $url, 'automation_'.strtolower($a->kind)) > 0,
            default => false,
        };
    }
}
