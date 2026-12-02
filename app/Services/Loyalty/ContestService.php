<?php

namespace App\Services\Loyalty;

use App\Exceptions\DomainException;
use App\Models\CompanyMembership;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\UserReward;
use App\Services\Audit;
use App\Services\Customers\EventHistory;
use App\Services\OperationContext;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherIssuer;
use Illuminate\Support\Facades\DB;

/**
 * Contests: entries by opt-in (PWA), visits (each visit = a ticket) or spend (ranking by amount).
 * Resolution: weighted random draw (DRAW) or top scores (RANKING); prizes = reward, promo voucher or points.
 */
final class ContestService
{
    public function join(Contest $contest, CompanyMembership $m): ContestEntry
    {
        if (! $contest->isOpen(now()) || $contest->company_id !== $m->company_id) {
            throw DomainException::make('contest.closed', 'Konkurs nie przyjmuje zgłoszeń.');
        }
        $entry = ContestEntry::firstOrCreate(['contest_id' => $contest->id, 'company_membership_id' => $m->id], ['tickets' => 1]);
        EventHistory::record($contest->company, $m->user_id, 'CONTEST_JOINED', null, $contest);

        return $entry;
    }

    public function onVisit(CompanyMembership $m, int $billAmount): void
    {
        if (! Features::enabled($m->company, 'rewards.contests')) {
            return;
        }
        $contests = Contest::forCompany($m->company_id)->where('status', 'ACTIVE')
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereIn('entry_rule', ['VISITS', 'SPEND'])->get();
        foreach ($contests as $c) {
            DB::transaction(function () use ($c, $m, $billAmount) {
                $e = ContestEntry::firstOrCreate(['contest_id' => $c->id, 'company_membership_id' => $m->id], ['tickets' => 0, 'score' => 0]);
                $e = ContestEntry::whereKey($e->id)->lockForUpdate()->first();
                if ($c->entry_rule === 'VISITS') {
                    $e->tickets++;
                    $e->score++;
                } else {
                    $e->score += $billAmount;
                    $e->tickets = max(1, $e->tickets);
                }
                $e->save();
            });
        }
    }

    /** @return ContestEntry[] winners */
    public function resolve(OperationContext $ctx, Contest $contest): array
    {
        if ($contest->company_id !== $ctx->company->id) {
            abort(404);
        }
        if ($contest->status === 'FINISHED') {
            throw DomainException::make('contest.finished', 'Konkurs został już rozstrzygnięty.');
        }

        return DB::transaction(function () use ($ctx, $contest) {
            $entries = $contest->entries()->with('membership')->get()->filter(fn ($e) => $e->tickets > 0 || $e->score > 0);
            $winners = $contest->mode === 'RANKING'
                ? $entries->sortByDesc('score')->take($contest->winners_count)->values()->all()
                : $this->draw($entries->all(), $contest->winners_count);
            foreach ($winners as $rank => $entry) {
                $entry->is_winner = true;
                $entry->rank = $rank + 1;
                $entry->prize = $this->award($ctx, $contest, $entry);
                $entry->save();
            }
            $contest->status = 'FINISHED';
            $contest->resolved_at = now();
            $contest->save();
            Audit::log($ctx, 'contest.resolved', $contest, data: ['winners' => array_map(fn ($w) => $w->company_membership_id, $winners)]);

            return $winners;
        });
    }

    private function award(OperationContext $ctx, Contest $contest, ContestEntry $entry): array
    {
        $m = $entry->membership;

        return match ($contest->prize_kind) {
            'POINTS' => tap(['points' => $contest->prize_points], fn () => app(LoyaltyService::class)->record($ctx, $m, 'CONTEST_PRIZE',
                (int) $contest->prize_points, 0, 'contest:'.$contest->id.':'.$m->id, ['reason' => 'Konkurs: '.$contest->name])),
            'REWARD' => ['user_reward_id' => UserReward::create(['status' => 'AVAILABLE',
                'company_id' => $contest->company_id, 'company_membership_id' => $m->id, 'reward_id' => $contest->prize_reward_id,
                'source' => 'CONTEST', 'reason' => 'Konkurs: '.$contest->name, 'expires_at' => now()->addDays(60),
            ])->id],
            'VOUCHER' => ['voucher_id' => app(VoucherIssuer::class)->issuePromo(new OperationContext($ctx->company, $ctx->company->onlineLocation(), panelUser: $ctx->panelUser), [
                'template_id' => $contest->prize_voucher_template_id,
                'campaign_name' => 'Konkurs: '.$contest->name,
                'user_id' => $m->user_id,
                'recipient_email' => $m->user->email,
                'idempotency_key' => 'contest:'.$contest->id.':'.$m->id,
            ])->id],
            default => [],
        };
    }

    /** Weighted draw without replacement (weight = tickets). */
    private function draw(array $entries, int $count): array
    {
        $winners = [];
        while ($entries && count($winners) < $count) {
            $total = array_sum(array_map(fn ($e) => max(1, $e->tickets), $entries));
            $pick = random_int(1, $total);
            foreach ($entries as $i => $e) {
                $pick -= max(1, $e->tickets);
                if ($pick <= 0) {
                    $winners[] = $e;
                    unset($entries[$i]);
                    break;
                }
            }
        }

        return $winners;
    }
}
