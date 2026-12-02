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
use App\Services\Wallet\GoogleWalletService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        $panel = 'http://panel.'.config('ovyly.root_domain');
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
        config(['ovyly.apple_wallet.pass_type_id' => 'pass.pl.ovyly.loyalty']);
        $dir = app(CustomerDirectory::class);
        $m = $dir->ensureMembership($dir->findOrCreate('600444555', null), $this->company);
        $pass = WalletPass::create(['company_id' => $this->company->id, 'user_id' => $m->user_id, 'platform' => 'apple', 'kind' => 'loyalty', 'subject_id' => $m->id,
            'serial' => 'SER-1', 'auth_token' => 'secret-token', 'last_updated_at' => now()->subDay()]);
        $api = 'http://api.'.config('ovyly.root_domain').'/v1/wallet/apple/v1';

        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty/SER-1', ['pushToken' => 'apns-1'])->assertStatus(401);
        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty/SER-1', ['pushToken' => 'apns-1'], ['Authorization' => 'ApplePass secret-token'])->assertStatus(201);
        $this->postJson($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty/SER-1', ['pushToken' => 'apns-1'], ['Authorization' => 'ApplePass secret-token'])->assertStatus(200);
        $since = now()->getTimestamp();
        $this->get($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty?passesUpdatedSince='.$since)->assertStatus(204);

        $this->travel(5)->seconds();
        app(LoyaltyService::class)->earn($this->waiterCtx(), '600444555', 5000, null, 'w1');
        $this->assertTrue($pass->fresh()->last_updated_at->getTimestamp() > $since, 'balance change marks the pass as updated');
        $this->get($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty?passesUpdatedSince='.$since)->assertOk()->assertJsonPath('serialNumbers.0', 'SER-1');

        $this->deleteJson($api.'/devices/DEV1/registrations/pass.pl.ovyly.loyalty/SER-1', [], ['Authorization' => 'ApplePass secret-token'])->assertOk();
        $this->assertSame(0, WalletRegistration::count());
    }

    public function test_google_wallet_cards_carry_the_company_branding_and_classes_follow_branding_changes(): void
    {
        $pkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($pkey, $pem);
        $keyPath = tempnam(sys_get_temp_dir(), 'gw');
        file_put_contents($keyPath, json_encode(['client_email' => 'wallet@demo.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['ovyly.google_wallet.issuer_id' => '3388000000012345678', 'ovyly.google_wallet.key_path' => $keyPath]);
        $this->company->update(['branding' => ['primary_color' => '#7A1F2B', 'icon_path' => 'brand/1/icon.png', 'app_name' => 'Bistro Club']]);
        $dir = app(CustomerDirectory::class);
        $m = $dir->ensureMembership($dir->findOrCreate('600777888', null), $this->company->fresh());

        $link = app(GoogleWalletService::class)->membershipLink($m->fresh());
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $link);
        [$h, $body, $sig] = explode('.', substr($link, strlen('https://pay.google.com/gp/v/save/')));
        $this->assertSame(1, openssl_verify($h.'.'.$body, base64_decode(strtr($sig, '-_', '+/')), openssl_pkey_get_details($pkey)['key'], OPENSSL_ALGO_SHA256));
        $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $class = $claims['payload']['loyaltyClasses'][0];
        $this->assertSame('Bistro Club', $class['issuerName']);
        $this->assertSame('#7A1F2B', $class['hexBackgroundColor']);
        $this->assertStringEndsWith('/storage/brand/1/icon.png', $class['programLogo']['sourceUri']['uri']);
        $this->assertStringContainsString($this->company->slug.'.', $class['linksModuleData']['uris'][0]['uri']);
        $this->assertSame($class['id'], $claims['payload']['loyaltyObjects'][0]['classId']);

        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'walletobjects.googleapis.com/*' => Http::response([], 200)]);
        $this->company->update(['branding' => ['primary_color' => '#0B6E4F', 'app_name' => 'Bistro Club']]);
        app(GoogleWalletService::class)->syncClasses($this->company->fresh());
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'loyaltyClass/3388000000012345678.') && $r['hexBackgroundColor'] === '#0B6E4F'
            && str_ends_with($r['programLogo']['sourceUri']['uri'], '/icons/ovyly-512.png'));
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'giftCardClass/'));
        @unlink($keyPath);
    }
}
