<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\CompanyMembership;
use App\Models\Contest;
use App\Models\LocationStaff;
use App\Models\LoyaltyCard;
use App\Models\Mission;
use App\Models\Reward;
use App\Models\User;
use App\Models\UserReward;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\ContestService;
use App\Services\Loyalty\DynamicToken;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Tenancy\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
    }

    public function test_earn_creates_membership_on_first_visit_and_is_idempotent(): void
    {
        $svc = app(LoyaltyService::class);
        $key = $this->key();
        $tx = $svc->earn($this->waiterCtx(), '600700800', 12345, null, $key);
        $this->assertSame(123, (int) $tx->points);
        $this->assertSame(2, (int) $tx->stamps, '1 stamp per 50 zł');
        $svc->earn($this->waiterCtx(), '600700800', 12345, null, $key);
        $m = CompanyMembership::first();
        $this->assertSame(123, (int) $m->points_balance);
        $this->assertSame(1, (int) $m->visits_count);
        $this->assertDatabaseHas('customer_events', ['type' => 'MEMBERSHIP_JOINED', 'company_id' => $this->company->id]);
    }

    public function test_reward_requires_fresh_single_use_dynamic_token_and_respects_locations(): void
    {
        $user = app(CustomerDirectory::class)->findOrCreate('600700801', null);
        $m = app(CustomerDirectory::class)->ensureMembership($user, $this->company);
        app(LoyaltyService::class)->record($this->ownerCtx(), $m, 'MANUAL', 500, 0, 'grant');
        $reward = Reward::create(['company_id' => $this->company->id, 'name' => 'Kawa', 'cost_points' => 200, 'location_scope' => 'SELECTED_LOCATIONS']);
        $reward->locations()->sync([$this->loc2->id]);

        $token = DynamicToken::issue($user->id, $this->company->id, 'R'.$reward->id)['token'];
        try {
            app(LoyaltyService::class)->redeemWithToken($this->waiterCtx(), $token, $this->key());
            $this->fail('reward redeemed in a location outside its scope');
        } catch (DomainException $e) {
            $this->assertSame('reward.unavailable_here', $e->key);
        }
        $reward->locations()->sync([$this->loc1->id]);
        $token = DynamicToken::issue($user->id, $this->company->id, 'R'.$reward->id)['token'];
        $ur = app(LoyaltyService::class)->redeemWithToken($this->waiterCtx(), $token, $this->key());
        $this->assertSame('USED', $ur->status);
        $this->assertSame(300, (int) $m->fresh()->points_balance);

        try {
            app(LoyaltyService::class)->redeemWithToken($this->waiterCtx(), $token, $this->key());
            $this->fail('token replayed');
        } catch (DomainException $e) {
            $this->assertSame('token.used', $e->key);
        }
        $old = DynamicToken::issue($user->id, $this->company->id, 'R'.$reward->id)['token'];
        $this->travel(61)->seconds();
        try {
            app(LoyaltyService::class)->redeemWithToken($this->waiterCtx(), $old, $this->key());
            $this->fail('expired token accepted');
        } catch (DomainException $e) {
            $this->assertSame('token.expired', $e->key);
        }
    }

    public function test_physical_card_binding(): void
    {
        LoyaltyCard::create(['company_id' => $this->company->id, 'number' => 'BIS123456789']);
        try {
            app(LoyaltyService::class)->earn($this->waiterCtx(), 'BIS123456789', 5000, null, $this->key());
            $this->fail('unassigned card accepted');
        } catch (DomainException $e) {
            $this->assertSame('card.unassigned', $e->key);
        }
        app(LoyaltyService::class)->earn($this->waiterCtx(), 'BIS123456789', 5000, null, $this->key(), '600123123');
        $tx = app(LoyaltyService::class)->earn($this->waiterCtx(), 'bis123456789', 1000, null, $this->key());
        $this->assertSame(60, (int) $tx->membership->fresh()->points_balance);
    }

    public function test_tampered_or_foreign_token_is_rejected(): void
    {
        $t = DynamicToken::issue(1, $this->company->id, 'P')['token'];
        $this->expectException(DomainException::class);
        DynamicToken::consume(substr($t, 0, -1).'x', $this->company->id);
    }

    public function test_mission_completion_grants_bonus(): void
    {
        Mission::create(['company_id' => $this->company->id, 'name' => '2 wizyty', 'kind' => 'VISITS', 'target' => 2, 'period' => 'MONTH', 'reward_points' => 100]);
        Mission::create(['company_id' => $this->company->id, 'name' => '2 lokale', 'kind' => 'DISTINCT_LOCATIONS', 'target' => 2, 'period' => 'ALL_TIME', 'reward_points' => 50]);
        $svc = app(LoyaltyService::class);
        $svc->earn($this->waiterCtx(), '600700802', 1000, null, $this->key());
        $svc->earn($this->waiterCtx(), '600700802', 1000, null, $this->key());
        $m = CompanyMembership::first();
        $this->assertSame(20 + 100, (int) $m->points_balance);
        $loc2Waiter = LocationStaff::where('location_id', $this->loc2->id)->first();
        $svc->earn($this->waiterCtx($this->loc2, $loc2Waiter), '600700802', 1000, null, $this->key());
        $this->assertSame(130 + 50, (int) $m->fresh()->points_balance);
    }

    public function test_missions_switched_off_by_feature_flag(): void
    {
        Features::setEnabled($this->company, 'rewards.missions', false);
        Mission::create(['company_id' => $this->company->id, 'name' => '1 wizyta', 'kind' => 'VISITS', 'target' => 1, 'period' => 'MONTH', 'reward_points' => 100]);
        app(LoyaltyService::class)->earn($this->waiterCtx(), '600700803', 1000, null, $this->key());
        $this->assertSame(10, (int) CompanyMembership::first()->points_balance);
    }

    public function test_contest_draw_awards_points(): void
    {
        $c = Contest::create(['company_id' => $this->company->id, 'name' => 'K', 'mode' => 'RANKING', 'entry_rule' => 'SPEND', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
            'winners_count' => 1, 'prize_kind' => 'POINTS', 'prize_points' => 500]);
        $svc = app(LoyaltyService::class);
        $svc->earn($this->waiterCtx(), '600700810', 5000, null, $this->key());
        $svc->earn($this->waiterCtx(), '600700811', 9000, null, $this->key());
        $winners = app(ContestService::class)->resolve($this->ownerCtx(), $c);
        $this->assertCount(1, $winners);
        $winner = User::where('phone', '+48600700811')->first()->membershipFor($this->company);
        $this->assertSame(90 + 500, (int) $winner->points_balance);
        $this->assertSame('FINISHED', $c->fresh()->status);
    }

    public function test_manual_award_requires_reason_and_is_audited(): void
    {
        $u = app(CustomerDirectory::class)->findOrCreate('600700820', null);
        $m = app(CustomerDirectory::class)->ensureMembership($u, $this->company);
        $reward = Reward::create(['company_id' => $this->company->id, 'name' => 'Deser']);
        try {
            app(LoyaltyService::class)->manualAward($this->ownerCtx(), [$m->id], 'reward', ['reward_id' => $reward->id], ' ');
            $this->fail('no reason accepted');
        } catch (DomainException $e) {
            $this->assertSame('award.reason', $e->key);
        }
        app(LoyaltyService::class)->manualAward($this->ownerCtx(), [$m->id], 'reward', ['reward_id' => $reward->id, 'location_id' => $this->loc2->id], 'rekompensata');
        $ur = UserReward::first();
        $this->assertSame($this->loc2->id, $ur->only_location_id);
        $this->assertFalse($ur->isUsableAt($this->loc1));
        $this->assertDatabaseHas('audit_logs', ['action' => 'loyalty.manual_award', 'reason' => 'rekompensata']);
    }

    public function test_memberships_and_consents_are_isolated_per_company(): void
    {
        $first = $this->company;
        $dir = app(CustomerDirectory::class);
        $u = $dir->findOrCreate('600700830', 'jan@example.com');
        $m1 = $dir->ensureMembership($u, $first);
        $dir->setConsents($m1, ['email' => true, 'sms' => true], 'test');
        $this->makeTenant('kawa');
        $m2 = $dir->ensureMembership($u, $this->company);
        $this->assertFalse((bool) $m2->consent_marketing_email, 'consents are never shared across companies');
        $this->assertSame(1, CompanyMembership::where('company_id', $this->company->id)->count());
        $this->assertSame(1, User::count(), 'one global identity');
    }
}
