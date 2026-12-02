<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\OtpCode;
use App\Models\PanelUser;
use App\Models\Voucher;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use App\Services\Vouchers\VoucherIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private function api(string $path): string
    {
        return 'http://api.'.config('ovyly.root_domain').'/v1'.$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
    }

    private function login(string $phone): string
    {
        $this->postJson($this->api('/auth/otp'), ['identifier' => $phone])->assertOk()->assertJson(['channel' => 'sms']);
        OtpCode::where('identifier', '+48'.$phone)->latest('id')->first()->update(['code_hash' => Hash::make('123456')]);

        return $this->postJson($this->api('/auth/verify'), ['identifier' => $phone, 'code' => '123456'])->assertOk()->json('token');
    }

    public function test_config_requires_tenant_header(): void
    {
        $this->getJson($this->api('/config'))->assertStatus(400)->assertJson(['error' => 'tenant.missing']);
        $this->getJson($this->api('/config'), ['X-Tenant-ID' => $this->company->uuid])->assertOk()->assertJsonPath('slug', 'bistro')
            ->assertJsonPath('features.vouchers.enabled', true);
        // Same-origin API on the tenant host (PWA)
        $this->getJson('http://bistro.'.config('ovyly.root_domain').'/api/v1/config')->assertOk()->assertJsonPath('tenant_id', $this->company->uuid);
    }

    public function test_otp_login_wrong_code_then_wallet_across_companies(): void
    {
        $this->postJson($this->api('/auth/otp'), ['identifier' => '600555666'])->assertOk();
        $this->postJson($this->api('/auth/verify'), ['identifier' => '600555666', 'code' => '000000'])->assertStatus(422)->assertJson(['error' => 'otp.invalid']);
        $token = $this->login('600555666');
        $h = ['Authorization' => 'Bearer '.$token];
        $this->getJson($this->api('/me'), $h)->assertOk()->assertJsonPath('phone', '+48600555666');
        $this->getJson($this->api('/me/card'), $h + ['X-Tenant-ID' => $this->company->uuid])->assertOk()->assertJsonPath('points', 0);
        $first = $this->company;
        $this->makeTenant('kawiarnia');
        $this->getJson($this->api('/me/card'), $h + ['X-Tenant-ID' => $this->company->uuid])->assertOk();
        $wallet = $this->getJson($this->api('/me/wallet'), $h)->assertOk()->json();
        $this->assertCount(2, $wallet, 'consolidated wallet of the shared OVYLY App');
        $first->update(['in_ovyly_app' => false]);
        $this->assertCount(1, $this->getJson($this->api('/me/wallet'), $h)->json(), 'companies opted out of the shared app are hidden');
    }

    public function test_scanner_api_flow_with_idempotency_and_manager_escalation(): void
    {
        $pair = app(DeviceService::class)->createPairing(OperationContext::system($this->company), $this->loc1, 'API tablet');
        $deviceToken = $this->postJson($this->api('/scanner/pair'), ['code' => $pair['code']])->assertCreated()->json('device_token');
        $d = ['X-Device-Token' => $deviceToken];
        $this->postJson($this->api('/scanner/preview'), ['code' => 'X'], $d)->assertStatus(401)->assertJson(['error' => 'staff.unauthorized']);
        $this->postJson($this->api('/scanner/session'), ['pin' => '12'], $d)->assertStatus(422);
        $this->postJson($this->api('/scanner/session'), ['pin' => '9999'], $d)->assertStatus(401);
        $staff = $this->postJson($this->api('/scanner/session'), ['pin' => '2580'], $d)->assertOk()->json('staff_token');
        $h = $d + ['X-Staff-Token' => $staff];

        $sale = $this->postJson($this->api('/scanner/sell'), ['template_id' => $this->mpv->id, 'payment_method' => 'CARD', 'recipient_email' => 'a@example.com'], $h + ['Idempotency-Key' => 'sale-1'])->assertCreated();
        $code = $sale->json('code');
        $this->postJson($this->api('/scanner/preview'), ['code' => $code], $h)->assertOk()->assertJsonPath('banner.color', 'green')->assertJsonPath('redeemable', true);
        $r1 = $this->postJson($this->api('/scanner/redeem'), ['code' => $code, 'amount' => 5000, 'pos_receipt_number' => 'R/55'], $h + ['Idempotency-Key' => 'r-1'])->assertCreated();
        $this->postJson($this->api('/scanner/redeem'), ['code' => $code, 'amount' => 5000, 'pos_receipt_number' => 'R/55'], $h + ['Idempotency-Key' => 'r-1'])->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(15000, (int) Voucher::where('code', $code)->value('balance'), 'retry did not charge twice');

        $this->travel(20)->minutes();
        $txId = $r1->json('transaction_id');
        $this->postJson($this->api("/scanner/transactions/{$txId}/void"), ['reason' => 'pomyłka'], $h)->assertStatus(403);
        $this->postJson($this->api("/scanner/transactions/{$txId}/void"), ['reason' => 'pomyłka'], $h + ['X-Manager-Pin' => '2580'])->assertStatus(403);
        $this->postJson($this->api("/scanner/transactions/{$txId}/void"), ['reason' => 'pomyłka'], $h + ['X-Manager-Pin' => '7391'])->assertOk();
        $this->assertSame(20000, (int) Voucher::where('code', $code)->value('balance'));
        $this->getJson($this->api('/scanner/shift'), $h)->assertOk()->assertJsonStructure(['shift_id', 'summary', 'sections']);

        // One bill, two vouchers: both used in full, one 201 then a replay.
        $codes = [];
        foreach (['bill-a', 'bill-b'] as $k) {
            $codes[] = $this->postJson($this->api('/scanner/sell'), ['template_id' => $this->mpv->id, 'payment_method' => 'CARD', 'recipient_email' => 'a@example.com'], $h + ['Idempotency-Key' => $k])->json('code');
        }
        $bill = ['codes' => $codes, 'bill_total' => 40000, 'pos_receipt_number' => 'R/400'];
        $this->postJson($this->api('/scanner/redeem-many'), $bill, $h + ['Idempotency-Key' => 'bill-1'])->assertCreated()
            ->assertJsonCount(2, 'transactions')->assertJsonPath('fiscal_amount', 40000)->assertJsonPath('surcharge', 0);
        $this->postJson($this->api('/scanner/redeem-many'), $bill, $h + ['Idempotency-Key' => 'bill-1'])->assertOk();

        // Revoking the device in the panel cuts access immediately.
        app(DeviceService::class)->revoke($this->ownerCtx(), Device::where('name', 'API tablet')->first());
        $this->postJson($this->api('/scanner/preview'), ['code' => $code], $h)->assertStatus(401);
    }

    public function test_universal_qr_identify_creates_membership_and_returns_local_data(): void
    {
        $token = $this->login('600555777');
        $qr = $this->getJson($this->api('/me'), ['Authorization' => 'Bearer '.$token])->json('universal_qr');
        $h = ['X-Device-Token' => $this->deviceToken];
        $staff = $this->postJson($this->api('/scanner/session'), ['pin' => '2580'], $h)->json('staff_token');
        $this->postJson($this->api('/scanner/identify'), ['identifier' => $qr], $h + ['X-Staff-Token' => $staff])->assertOk()->assertJsonPath('points', 0);
        $this->assertDatabaseHas('company_memberships', ['company_id' => $this->company->id]);
    }

    public function test_pos_integration_respects_category_mapping(): void
    {
        $v = app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), ['template_id' => $this->mpv->id, 'payment_method' => 'CASH', 'recipient_email' => 'b@example.com', 'idempotency_key' => 'pos-sale']);
        $v->update(['external_pos_category_ids' => ['MAIN', 'DESSERT']]);
        $h = ['X-Device-Token' => $this->deviceToken];
        $staff = $this->postJson($this->api('/scanner/session'), ['pin' => '2580'], $h)->json('staff_token');
        $h['X-Staff-Token'] = $staff;
        $this->getJson($this->api('/scanner/pos/bills/R100'), $h)->assertOk()->assertJsonPath('total', 10000);
        // Bill 100 zł: main 60 + dessert 20 + wine 20 -> only 80 zł may be paid with the voucher.
        $this->postJson($this->api('/scanner/pos/bills/R100/voucher'), ['code' => $v->code], $h + ['Idempotency-Key' => 'pos-1'])->assertOk()->assertJsonPath('amount', -8000);
    }

    public function test_panel_tenant_isolation(): void
    {
        $v = app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), ['template_id' => $this->mpv->id, 'payment_method' => 'CASH', 'recipient_email' => 'c@example.com', 'idempotency_key' => 'iso-1']);
        $this->makeTenant('inna');
        $other = PanelUser::where('email', 'owner@inna.pl')->first();
        $panel = 'http://panel.'.config('ovyly.root_domain');
        $this->actingAs($other, 'panel')->get($panel.'/vouchery/'.$v->id)->assertNotFound();
        $this->actingAs($other, 'panel')->get($panel.'/vouchery/'.$v->id.'/pdf')->assertNotFound();
        $this->actingAs($other, 'panel')->post($panel.'/vouchery/'.$v->id.'/zwrot', ['reason' => 'x'])->assertNotFound();
        $this->actingAs($other, 'panel')->get($panel.'/zasoby/szablony/'.$this->mpv->id)->assertOk(); // own template id space
        $this->getJson('http://inna.'.config('ovyly.root_domain').'/api/v1/templates')->assertOk()->assertJsonCount(3);
    }
}
