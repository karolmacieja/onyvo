<?php

namespace Tests\Feature;

use App\Mail\BrandedMail;
use App\Models\PanelUser;
use App\Models\ReportSubscription;
use App\Models\WalletPass;
use App\Models\WalletRegistration;
use App\Reports\ReportMailer;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Vouchers\VoucherIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ReportMailAndWalletTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
    }

    public function test_monthly_report_mail_with_attachment_and_permission_recheck(): void
    {
        Mail::fake();
        app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), ['template_id' => $this->mpv->id, 'payment_method' => 'CASH', 'recipient_email' => 'x@example.com', 'idempotency_key' => 'r1']);
        $panel = 'http://panel.'.config('oryvo.root_domain');
        $this->actingAs($this->owner, 'panel')->post($panel.'/raporty/sales/wysylka', ['frequency' => 'MONTHLY', 'format' => 'xlsx', 'email' => 'biuro@ksiegowa.pl'])->assertRedirect();
        $sub = ReportSubscription::sole();
        $this->actingAs($this->owner, 'panel')->get($panel.'/raporty')->assertSee('biuro@ksiegowa.pl');

        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->setTime(6, 30));
        $this->assertSame(1, app(ReportMailer::class)->sendDue());
        $this->assertSame(0, app(ReportMailer::class)->sendDue(), 'once a day');
        $this->assertCount(2, Mail::sent(BrandedMail::class, fn ($m) => str_starts_with($m->subjectLine, 'Sprzedaż'))); // owner + accountant
        Mail::assertSent(BrandedMail::class, fn ($m) => str_ends_with($m->pdfs[0]['name'], '.xlsx') && strlen($m->pdfs[0]['data']) > 100);

        // A manager may not receive admin reports even if a subscription exists.
        $mgr = PanelUser::create(['name' => 'M', 'email' => 'm@x.pl', 'password' => 'Haslo12345!', 'role' => 'MANAGER', 'company_id' => $this->company->id]);
        $sub->update(['panel_user_id' => $mgr->id, 'last_sent_at' => null]);
        $this->assertSame(0, app(ReportMailer::class)->sendDue());
    }

    public function test_weekly_and_daily_periods(): void
    {
        $s = new ReportSubscription(['frequency' => 'WEEKLY']);
        $monday = Carbon::parse('2026-12-07 06:00');
        [$from, $to] = app(ReportMailer::class)->period($s, $monday);
        $this->assertSame('2026-11-30', $from->toDateString());
        $this->assertSame('2026-12-06', $to->toDateString());
        $this->assertNull(app(ReportMailer::class)->period($s, $monday->copy()->addDay()));
        $this->assertSame('2026-12-06', app(ReportMailer::class)->period(new ReportSubscription(['frequency' => 'DAILY']), $monday)[0]->toDateString());
    }

    public function test_apple_wallet_web_service_and_balance_updates(): void
    {
        config(['oryvo.apple_wallet.pass_type_id' => 'pass.pl.oryvo.loyalty']);
        $dir = app(CustomerDirectory::class);
        $m = $dir->ensureMembership($dir->findOrCreate('600444555', null), $this->company);
        $pass = WalletPass::create(['company_id' => $this->company->id, 'user_id' => $m->user_id, 'platform' => 'apple', 'kind' => 'loyalty', 'subject_id' => $m->id,
            'serial' => 'SER-1', 'auth_token' => 'secret-token', 'last_updated_at' => now()->subDay()]);
        $api = 'http://api.'.config('oryvo.root_domain').'/v1/wallet/apple/v1';

        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty/SER-1', ['pushToken' => 'apns-1'])->assertStatus(401);
        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty/SER-1', ['pushToken' => 'apns-1'], ['Authorization' => 'ApplePass secret-token'])->assertStatus(201);
        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty/SER-1', ['pushToken' => 'apns-1'], ['Authorization' => 'ApplePass secret-token'])->assertStatus(200);
        $since = now()->getTimestamp();
        $this->get($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty?passesUpdatedSince='.$since)->assertStatus(204);

        $this->travel(5)->seconds();
        app(LoyaltyService::class)->earn($this->waiterCtx(), '600444555', 5000, null, 'w1');
        $this->assertTrue($pass->fresh()->last_updated_at->getTimestamp() > $since, 'balance change marks the pass as updated');
        $this->get($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty?passesUpdatedSince='.$since)->assertOk()->assertJsonPath('serialNumbers.0', 'SER-1');

        $this->deleteJson($api.'/devices/DEV1/registrations/pass.pl.oryvo.loyalty/SER-1', [], ['Authorization' => 'ApplePass secret-token'])->assertOk();
        $this->assertSame(0, WalletRegistration::count());
    }
}
