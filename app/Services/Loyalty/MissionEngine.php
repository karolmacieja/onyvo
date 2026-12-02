<?php

namespace App\Services\Loyalty;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Location;
use App\Models\Mission;
use App\Models\MissionProgress;
use App\Models\UserReward;
use App\Services\Customers\EventHistory;
use App\Services\OperationContext;
use App\Services\Tenancy\Features;
use Illuminate\Support\Facades\DB;

/**
 * Missions (gamification): progress is fed by visits, spend and voucher redemptions. Completion grants bonus points
 * and/or a reward automatically. Reviews are never a mission goal (Google policy).
 */
final class MissionEngine
{
    public function onVisit(CompanyMembership $m, Location $location, int $billAmount): void
    {
        $this->advance($m, function (Mission $mission, MissionProgress $p) use ($location, $billAmount) {
            return match ($mission->kind) {
                'VISITS' => $p->progress + 1,
                'SPEND' => $p->progress + $billAmount,
                'DISTINCT_LOCATIONS' => $this->distinct($p, $location),
                default => null,
            };
        });
    }

    public function onVoucherRedeemed(Company $company, int $userId, Location $location): void
    {
        $m = CompanyMembership::where('company_id', $company->id)->where('user_id', $userId)->first();
        if (! $m) {
            return;
        }
        $this->advance($m, fn (Mission $mission, MissionProgress $p) => $mission->kind === 'VOUCHER_REDEMPTIONS' ? $p->progress + 1 : null);
    }

    public function onSurveyCompleted(CompanyMembership $m): void
    {
        $this->advance($m, fn (Mission $mission, MissionProgress $p) => $mission->kind === 'SURVEY' ? $p->progress + 1 : null);
    }

    /** @return array<int, array{mission: Mission, progress: int, completed: bool}> */
    public function overview(CompanyMembership $m): array
    {
        $now = now();
        $out = [];
        foreach (Mission::forCompany($m->company_id)->where('active', true)->get() as $mission) {
            if (! $mission->isRunning($now)) {
                continue;
            }
            $p = MissionProgress::where(['mission_id' => $mission->id, 'company_membership_id' => $m->id, 'period_key' => $mission->periodKey($now)])->first();
            $out[] = ['mission' => $mission, 'progress' => (int) ($p?->progress ?? 0), 'completed' => (bool) $p?->completed_at];
        }

        return $out;
    }

    private function advance(CompanyMembership $m, callable $next): void
    {
        $company = $m->company;
        if (! Features::enabled($company, 'rewards.missions')) {
            return;
        }
        $now = now();
        foreach (Mission::forCompany($company)->where('active', true)->get() as $mission) {
            if (! $mission->isRunning($now)) {
                continue;
            }
            DB::transaction(function () use ($mission, $m, $now, $next, $company) {
                $key = $mission->periodKey($now);
                MissionProgress::firstOrCreate(['mission_id' => $mission->id, 'company_membership_id' => $m->id, 'period_key' => $key]);
                $p = MissionProgress::where(['mission_id' => $mission->id, 'company_membership_id' => $m->id, 'period_key' => $key])->lockForUpdate()->first();
                if ($p->completed_at && ! $mission->repeatable) {
                    return;
                }
                $value = $next($mission, $p);
                if ($value === null) {
                    return;
                }
                $p->progress = $value;
                if ($p->progress >= $mission->target) {
                    $p->completed_at = $now;
                    $this->complete($company, $m, $mission);
                    if ($mission->repeatable) {
                        $p->progress = 0;
                        $p->completed_at = null;
                        $p->seen_locations = [];
                    }
                }
                $p->save();
            });
        }
    }

    private function complete(Company $company, CompanyMembership $m, Mission $mission): void
    {
        $ctx = OperationContext::system($company);
        $key = 'mission:'.$mission->id.':'.$m->id.':'.now()->format('YmdHisu');
        if ($mission->reward_points > 0) {
            app(LoyaltyService::class)->record($ctx, $m, 'MISSION_BONUS', (int) $mission->reward_points, 0, $key, ['reason' => 'Misja: '.$mission->name]);
        }
        if ($mission->reward_id) {
            UserReward::create(['status' => 'AVAILABLE',
                'company_id' => $company->id, 'company_membership_id' => $m->id, 'reward_id' => $mission->reward_id,
                'source' => 'MISSION', 'reason' => 'Misja: '.$mission->name,
                'expires_at' => now()->addDays($mission->reward?->valid_days ?: 30),
            ]);
        }
        EventHistory::record($company, $m->user_id, 'MISSION_COMPLETED', null, $mission);
    }

    private function distinct(MissionProgress $p, Location $location): int
    {
        $seen = $p->seen_locations ?? [];
        if (! in_array($location->id, $seen, true)) {
            $seen[] = $location->id;
        }
        $p->seen_locations = $seen;

        return count($seen);
    }
}
