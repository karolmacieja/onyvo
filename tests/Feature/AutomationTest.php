<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Reward;
use App\Models\UserReward;
use App\Models\Voucher;
use App\Services\Customers\CustomerDirectory;
use App\Services\Marketing\AutomationService;
use App\Services\Tenancy\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        Mail::fake();
    }

    private function member(string $email, bool $consent, array $extra = [])
    {
        $dir = app(CustomerDirectory::class);
        $m = $dir->ensureMembership($dir->findOrCreate(null, $email, 'Ola'), $this->company);
        $dir->setConsents($m, ['email' => $consent], 'test');
        $m->update($extra);

        return $m->fresh();
    }

    public function test_birthday_gift_once_per_year_and_message_only_with_consent(): void
    {
        $reward = Reward::create(['company_id' => $this->company->id, 'name' => 'Tort']);
        $a = Automation::create(['company_id' => $this->company->id, 'kind' => 'BIRTHDAY', 'active' => true, 'channel' => 'email', 'subject' => 'Sto lat {imie}', 'body' => 'Prezent: {prezent}', 'reward_id' => $reward->id, 'cooldown_days' => 300]);
        $yes = $this->member('a@example.com', true, ['birthday' => now()->subYears(30)->toDateString()]);
        $no = $this->member('b@example.com', false, ['birthday' => now()->subYears(25)->toDateString()]);
        $this->member('c@example.com', true, ['birthday' => now()->addDays(3)->subYears(20)->toDateString()]);

        $this->assertSame(2, app(AutomationService::class)->runDue());
        $this->assertSame(0, app(AutomationService::class)->runDue(), 'once per year');
        $this->assertSame(2, UserReward::where('reward_id', $reward->id)->count(), 'gift for both birthday customers');
        $this->assertTrue(AutomationRun::where('company_membership_id', $yes->id)->value('delivered'));
        $this->assertFalse(AutomationRun::where('company_membership_id', $no->id)->value('delivered'), 'no consent = no message');
        $this->assertDatabaseHas('message_logs', ['recipient' => 'a@example.com', 'kind' => 'automation_birthday']);
        $this->assertDatabaseMissing('message_logs', ['recipient' => 'b@example.com']);
    }

    public function test_reactivation_with_promo_voucher_respects_consent_and_cooldown(): void
    {
        $a = Automation::create(['company_id' => $this->company->id, 'kind' => 'REACTIVATION', 'active' => true, 'channel' => 'email', 'subject' => 'Tęsknimy', 'body' => '{prezent}',
            'inactive_days' => 60, 'cooldown_days' => 90, 'bonus_points' => 50, 'voucher_template_id' => $this->promo->id]);
        $sleepy = $this->member('s@example.com', true, ['last_visit_at' => now()->subDays(70)]);
        $this->member('n@example.com', false, ['last_visit_at' => now()->subDays(70)]);
        $this->member('r@example.com', true, ['last_visit_at' => now()->subDays(5)]);

        $this->assertSame(1, app(AutomationService::class)->runDue(), 'only reachable inactive customers get an incentive');
        $this->assertSame(50, (int) $sleepy->fresh()->points_balance);
        $this->assertSame(1, Voucher::where('owner_user_id', $sleepy->user_id)->where('tax_mode', 'PROMO')->count());
        $this->travel(30)->days();
        $this->assertSame(0, app(AutomationService::class)->runDue(), 'cooldown');
        $this->travel(70)->days();
        $this->assertSame(2, app(AutomationService::class)->runDue(), 'sleepy again after cooldown + the regular guest is now inactive too');
    }

    public function test_feature_flag_and_panel_screen(): void
    {
        Automation::create(['company_id' => $this->company->id, 'kind' => 'WELCOME', 'active' => true, 'channel' => 'email', 'body' => 'Hej {imie}']);
        $this->member('w@example.com', true);
        Features::setEnabled($this->company, 'marketing', false);
        $this->assertSame(0, app(AutomationService::class)->runDue());
        Features::setEnabled($this->company, 'marketing', true);
        $this->assertSame(1, app(AutomationService::class)->runDue());

        $panel = 'http://panel.'.config('oryvo.root_domain');
        $this->actingAs($this->owner, 'panel')->get($panel.'/automatyzacje')->assertOk()->assertSee('Urodziny klienta');
        $this->actingAs($this->owner, 'panel')->post($panel.'/automatyzacje/BIRTHDAY', ['active' => 1, 'channel' => 'sms', 'body' => 'Sto lat', 'cooldown_days' => 300, 'bonus_points' => 100])->assertRedirect();
        $this->assertDatabaseHas('automations', ['company_id' => $this->company->id, 'kind' => 'BIRTHDAY', 'channel' => 'sms', 'bonus_points' => 100]);
    }
}
