<?php

namespace App\Services\Loyalty;

use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Location;
use App\Models\LoyaltyTransaction;
use App\Models\Reward;
use App\Models\User;
use App\Models\UserReward;
use App\Services\Audit;
use App\Services\Customers\CustomerDirectory;
use App\Services\Customers\EventHistory;
use App\Services\OperationContext;
use App\Services\Reviews\ReviewService;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\ReceiptValidator;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Wallet\WalletUpdater;
use Illuminate\Support\Facades\DB;

/**
 * Points / stamps program. Rules per company (settings.loyalty):
 *   mode: POINTS | STAMPS | BOTH, points_per_pln (points for each full 1 zł), stamp_threshold (grosze per stamp,
 *   e.g. 5000 = 1 stamp per 50 zł; 0 = one stamp per visit), welcome_points.
 * Balances live on the membership (per company) and every change is an append-only loyalty transaction.
 */
final class LoyaltyService
{
    public function __construct(private readonly CustomerDirectory $customers) {}

    public function rules(Company $company): array
    {
        return array_merge([
            'mode' => 'POINTS',
            'points_per_pln' => 1,
            'stamp_threshold' => 0,
            'welcome_points' => 0,
        ], (array) $company->setting('loyalty', []));
    }

    /** Points/stamps for a bill amount (grosze). */
    public function calculate(Company $company, int $billAmount): array
    {
        $r = $this->rules($company);
        $points = in_array($r['mode'], ['POINTS', 'BOTH'], true) ? intdiv(max(0, $billAmount), 100) * (int) $r['points_per_pln'] : 0;
        $stamps = 0;
        if (in_array($r['mode'], ['STAMPS', 'BOTH'], true)) {
            $stamps = (int) $r['stamp_threshold'] > 0 ? intdiv(max(0, $billAmount), (int) $r['stamp_threshold']) : 1;
        }

        return ['points' => $points, 'stamps' => $stamps];
    }

    /** Waiter scans the customer's card/QR and enters the bill amount. */
    public function earn(OperationContext $ctx, string $identifier, int $billAmount, ?string $receipt, string $idempotencyKey, ?string $bindPhone = null): LoyaltyTransaction
    {
        $this->requireRewards($ctx->company);
        $location = $ctx->location ?? throw DomainException::make('location.required', 'Brak lokalu.');
        if ($billAmount <= 0) {
            throw DomainException::make('loyalty.amount', 'Podaj kwotę rachunku.');
        }
        if ($receipt !== null && $receipt !== '') {
            $receipt = ReceiptValidator::assertValid($location, $receipt);
        }
        $user = $bindPhone ? $this->customers->bindCard($ctx->company, $identifier, $bindPhone, $location) : $this->identify($ctx->company, $identifier, true);
        $membership = $this->customers->ensureMembership($user, $ctx->company, $location, 'loyalty_scan');
        $calc = $this->calculate($ctx->company, $billAmount);

        $tx = $this->record($ctx, $membership, 'EARN', $calc['points'], $calc['stamps'], $idempotencyKey, [
            'bill_amount' => $billAmount,
            'pos_receipt_number' => $receipt ?: null,
        ], countVisit: true);
        if (! $tx->getAttribute('replayed')) {
            EventHistory::record($ctx->company, $user->id, 'LOYALTY_EARNED', $location, $tx, $billAmount, $calc);
            app(MissionEngine::class)->onVisit($membership->fresh(), $location, $billAmount);
            app(ContestService::class)->onVisit($membership, $billAmount);
            app(ReviewService::class)->scheduleAfterVisit($ctx, $user->id, 'LOYALTY_SCAN');
        }

        return $tx;
    }

    /**
     * Spending with a dynamic 60 s token:
     *  target R{id}: exchange points/stamps for a catalog reward and hand it over now;
     *  target U{id}: hand over a reward the customer already holds (manual grant, mission, contest).
     */
    public function redeemWithToken(OperationContext $ctx, string $token, string $idempotencyKey): UserReward
    {
        $this->requireRewards($ctx->company);
        $location = $ctx->location ?? throw DomainException::make('location.required', 'Brak lokalu.');
        $data = DynamicToken::consume($token, $ctx->company->id);
        $membership = CompanyMembership::where('user_id', $data['user_id'])->where('company_id', $ctx->company->id)->firstOrFail();

        return DB::transaction(function () use ($ctx, $location, $data, $membership, $idempotencyKey) {
            $target = $data['target'];
            if (str_starts_with($target, 'U')) {
                $ur = UserReward::where('company_membership_id', $membership->id)->whereKey((int) substr($target, 1))->lockForUpdate()->with('reward.locations')->firstOrFail();
            } elseif (str_starts_with($target, 'R')) {
                $reward = Reward::forCompany($ctx->company)->whereKey((int) substr($target, 1))->where('active', true)->with('locations')->firstOrFail();
                if (! $reward->isAvailableAt($location)) {
                    throw DomainException::make('reward.unavailable_here', 'Tej nagrody nie można odebrać w tym lokalu ('.$reward->locationLabel().').');
                }
                $ur = $this->exchange($ctx, $membership, $reward, $idempotencyKey);
            } else {
                throw DomainException::make('token.no_reward', 'Ten kod służy tylko do identyfikacji klienta.');
            }
            if (! $ur->isUsableAt($location)) {
                throw DomainException::make('reward.unavailable_here', $ur->status !== 'AVAILABLE'
                    ? 'Nagroda została już wydana lub wygasła.'
                    : 'Tej nagrody nie można odebrać w tym lokalu ('.$ur->reward->locationLabel().').');
            }
            $ur->forceFill([
                'status' => 'USED', 'used_at' => now(), 'used_location_id' => $location->id,
                'used_staff_member_id' => $ctx->staff?->id, 'used_device_id' => $ctx->device?->id,
            ])->save();
            EventHistory::record($ctx->company, $membership->user_id, 'REWARD_REDEEMED', $location, $ur);
            Audit::log($ctx, 'reward.redeemed', $ur);

            return $ur;
        });
    }

    /** Exchange balance for a reward (points/stamps deducted, user reward created). */
    public function exchange(OperationContext $ctx, CompanyMembership $membership, Reward $reward, string $idempotencyKey): UserReward
    {
        return DB::transaction(function () use ($ctx, $membership, $reward, $idempotencyKey) {
            $existing = LoyaltyTransaction::where('company_id', $ctx->company->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing?->user_reward_id) {
                return UserReward::findOrFail($existing->user_reward_id);
            }
            $m = CompanyMembership::whereKey($membership->id)->lockForUpdate()->first();
            $points = (int) ($reward->cost_points ?? 0);
            $stamps = (int) ($reward->cost_stamps ?? 0);
            if ($points === 0 && $stamps === 0) {
                throw DomainException::make('reward.not_exchangeable', 'Ta nagroda nie jest wymienna za punkty.');
            }
            if ($m->points_balance < $points || $m->stamps_balance < $stamps) {
                throw DomainException::make('loyalty.insufficient', 'Za mało punktów / pieczątek na tę nagrodę.');
            }
            if ($reward->stock !== null) {
                $r = Reward::whereKey($reward->id)->lockForUpdate()->first();
                if ($r->stock < 1) {
                    throw DomainException::make('reward.out_of_stock', 'Nagroda chwilowo niedostępna.');
                }
                $r->decrement('stock');
            }
            $ur = UserReward::create(['status' => 'AVAILABLE',
                'company_id' => $ctx->company->id,
                'company_membership_id' => $m->id,
                'reward_id' => $reward->id,
                'source' => $points ? 'POINTS' : 'STAMPS',
                'expires_at' => now()->addDays($reward->valid_days ?: 30),
            ]);
            $this->record($ctx, $m, 'SPEND', -$points, -$stamps, $idempotencyKey, ['user_reward_id' => $ur->id]);

            return $ur;
        });
    }

    /**
     * Manual award by a company admin / manager: a reward (all locations or one point), bonus points or a voucher,
     * for one user or a group. Reason is mandatory and audited.
     *
     * @param  int[]  $membershipIds
     */
    public function manualAward(OperationContext $ctx, array $membershipIds, string $kind, array $data, string $reason): int
    {
        if (! Features::enabled($ctx->company, 'rewards.manual')) {
            throw DomainException::make('feature.disabled', 'Ręczne przyznawanie nagród jest wyłączone.', 403);
        }
        if (trim($reason) === '') {
            throw DomainException::make('award.reason', 'Podaj powód przyznania.');
        }
        $members = CompanyMembership::forCompany($ctx->company)->whereIn('id', $membershipIds)->get();
        if ($members->isEmpty()) {
            throw DomainException::make('award.no_members', 'Wybierz co najmniej jednego klienta.');
        }
        $batch = uniqid('award', true);
        DB::transaction(function () use ($ctx, $members, $kind, $data, $reason, $batch) {
            foreach ($members as $m) {
                if ($kind === 'points') {
                    $points = (int) ($data['points'] ?? 0);
                    if ($points === 0) {
                        throw DomainException::make('award.points', 'Podaj liczbę punktów.');
                    }
                    $this->record($ctx, $m, 'MANUAL', $points, (int) ($data['stamps'] ?? 0), $batch.':'.$m->id, ['reason' => $reason]);
                } elseif ($kind === 'reward') {
                    $reward = Reward::forCompany($ctx->company)->findOrFail((int) $data['reward_id']);
                    $only = ! empty($data['location_id']) ? (int) $data['location_id'] : null;
                    if ($only && ! Location::forCompany($ctx->company)->whereKey($only)->exists()) {
                        abort(404);
                    }
                    $ur = UserReward::create(['status' => 'AVAILABLE',
                        'company_id' => $ctx->company->id, 'company_membership_id' => $m->id, 'reward_id' => $reward->id,
                        'source' => 'MANUAL', 'only_location_id' => $only, 'reason' => $reason,
                        'granted_by_panel_user_id' => $ctx->panelUser?->id,
                        'expires_at' => now()->addDays((int) ($data['valid_days'] ?? $reward->valid_days ?: 30)),
                    ]);
                    EventHistory::record($ctx->company, $m->user_id, 'REWARD_GRANTED', null, $ur, data: ['reason' => $reason]);
                } elseif ($kind === 'voucher') {
                    app(VoucherIssuer::class)->issuePromo($ctx, [
                        'template_id' => (int) $data['template_id'],
                        'campaign_name' => $data['campaign_name'] ?? $reason,
                        'user_id' => $m->user_id,
                        'idempotency_key' => $batch.':v:'.$m->id,
                    ]);
                } else {
                    throw DomainException::make('award.kind', 'Nieznany rodzaj przyznania.');
                }
            }
        });
        Audit::log($ctx, 'loyalty.manual_award', null, $reason, ['kind' => $kind, 'members' => $members->pluck('id')->all(), 'data' => $data]);

        return $members->count();
    }

    public function grantWelcome(CompanyMembership $m, int $points): void
    {
        $this->record(OperationContext::system($m->company), $m, 'WELCOME', $points, 0, 'welcome:'.$m->id, ['reason' => 'Punkty powitalne']);
    }

    /** Reverse a mistaken EARN (waiter 15 min, then manager). */
    public function void(OperationContext $ctx, int $transactionId, string $reason): LoyaltyTransaction
    {
        $tx = LoyaltyTransaction::forCompany($ctx->company)->whereKey($transactionId)->firstOrFail();
        if ($tx->type !== 'EARN') {
            throw DomainException::make('void.invalid', 'Storno dotyczy tylko naliczenia punktów.');
        }
        if (! $ctx->isManager() && $tx->created_at->lt(now()->subMinutes((int) config('ovyly.vouchers.waiter_void_minutes', 15)))) {
            throw DomainException::make('auth.manager_required', 'Storno po 15 minutach wymaga PIN-u managera.', 403);
        }
        if (LoyaltyTransaction::where('related_transaction_id', $tx->id)->exists()) {
            throw DomainException::make('void.already', 'Już anulowano.');
        }
        $v = $this->record($ctx, $tx->membership, 'VOID', -$tx->points, -$tx->stamps, 'void:'.$tx->id, [
            'related_transaction_id' => $tx->id, 'reason' => $reason,
        ], allowNegative: true);
        Audit::log($ctx, 'loyalty.voided', $v, $reason);

        return $v;
    }

    /** Static card / universal QR / phone / e-mail (a new phone or e-mail joins the program when $create). */
    public function identify(Company $company, string $identifier, bool $create = false): User
    {
        if (DynamicToken::looksLikeToken($identifier)) {
            $data = DynamicToken::consume($identifier, $company->id);

            return User::findOrFail($data['user_id']);
        }
        $user = $this->customers->resolveIdentifier($company, $identifier, $create);
        if (! $user) {
            throw DomainException::make('customer.not_found', 'Nie rozpoznano karty / klienta.', 404);
        }

        return $user;
    }

    public function record(OperationContext $ctx, CompanyMembership $membership, string $type, int $points, int $stamps, string $idempotencyKey, array $extra = [], bool $countVisit = false, bool $allowNegative = false): LoyaltyTransaction
    {
        return DB::transaction(function () use ($ctx, $membership, $type, $points, $stamps, $idempotencyKey, $extra, $countVisit, $allowNegative) {
            $existing = LoyaltyTransaction::where('company_id', $membership->company_id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                $existing->setAttribute('replayed', true);

                return $existing;
            }
            $m = CompanyMembership::whereKey($membership->id)->lockForUpdate()->first();
            if (! $allowNegative && ($m->points_balance + $points < 0 || $m->stamps_balance + $stamps < 0)) {
                throw DomainException::make('loyalty.insufficient', 'Niewystarczające saldo punktów.');
            }
            $tx = LoyaltyTransaction::create(array_merge([
                'company_id' => $m->company_id,
                'company_membership_id' => $m->id,
                'type' => $type,
                'points' => $points,
                'stamps' => $stamps,
                'location_id' => $ctx->location?->id,
                'device_id' => $ctx->device?->id,
                'staff_member_id' => $ctx->staff?->id,
                'panel_user_id' => $ctx->panelUser?->id,
                'shift_id' => $ctx->shift?->id,
                'idempotency_key' => $idempotencyKey,
            ], $extra));
            $m->points_balance += $points;
            $m->stamps_balance += $stamps;
            if ($points > 0) {
                $m->lifetime_points += $points;
            }
            if ($countVisit) {
                $m->visits_count++;
                $m->last_visit_at = now();
            }
            $m->save();
            app(WalletUpdater::class)->touch('loyalty', $m->id);

            return $tx;
        });
    }

    private function requireRewards(Company $company): void
    {
        if (! Features::enabled($company, 'rewards')) {
            throw DomainException::make('feature.disabled', 'Program lojalnościowy jest wyłączony.', 403);
        }
    }
}
