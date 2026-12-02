<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Voucher;
use App\Services\Payments\PaymentService;
use App\Services\Vouchers\VoucherLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fixtures;
use Tests\TestCase;

class TpayGatewayTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        $this->gateway = PaymentGateway::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityA->id, 'provider' => 'tpay', 'sandbox' => true,
            'credentials' => ['client_id' => 'cid', 'client_secret' => 'secret', 'merchant_id' => '1010', 'security_code' => 'sekret123']]);
        Http::fake([
            'openapi.sandbox.tpay.com/oauth/auth' => Http::response(['access_token' => 'tok', 'expires_in' => 7200]),
            'openapi.sandbox.tpay.com/transactions' => Http::response(['result' => 'success', 'transactionId' => '01HTPAY', 'title' => 'TR-1', 'transactionPaymentUrl' => 'https://secure.sandbox.tpay.com/?title=TR-1']),
            'openapi.sandbox.tpay.com/transactions/01HTPAY/refunds' => Http::response(['result' => 'success']),
        ]);
    }

    private function order(): Order
    {
        return app(PaymentService::class)->createOrder($this->company, null, [['template_id' => $this->mpv->id]], ['email' => 'k@example.com', 'terms' => true]);
    }

    private function notify(Order $o, array $override = [])
    {
        $d = array_merge(['id' => '1010', 'tr_id' => 'TR-1', 'tr_date' => now()->toDateTimeString(), 'tr_crc' => $o->uuid, 'tr_amount' => '200.00', 'tr_paid' => '200.00',
            'tr_desc' => 'x', 'tr_status' => 'TRUE', 'tr_error' => 'none', 'tr_email' => 'k@example.com'], $override);
        $d['md5sum'] ??= md5($d['id'].$d['tr_id'].$d['tr_amount'].$d['tr_crc'].'sekret123');

        return $this->post('http://api.'.config('oryvo.root_domain').'/v1/webhooks/payments/'.$this->gateway->id, $d);
    }

    public function test_start_creates_transaction_and_paid_notification_issues_voucher(): void
    {
        $o = $this->order();
        $url = app(PaymentService::class)->startPayment($o);
        $this->assertSame('https://secure.sandbox.tpay.com/?title=TR-1', $url);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/transactions') && $r['hiddenDescription'] === $o->uuid && $r['amount'] == 200.0);
        $this->notify($o)->assertOk()->assertSee('TRUE');
        $this->notify($o)->assertOk();
        $this->assertSame('PAID', $o->fresh()->status);
        $this->assertSame(1, Voucher::where('order_id', $o->id)->count());
    }

    public function test_bad_checksum_and_amount_mismatch_are_rejected(): void
    {
        $o = $this->order();
        $this->notify($o, ['md5sum' => 'zle'])->assertStatus(500);
        $this->assertSame('PENDING', $o->fresh()->status);
        $this->notify($o, ['tr_amount' => '1.00', 'tr_paid' => '1.00'])->assertOk();
        $this->assertSame('FAILED', $o->fresh()->status);
        $this->assertSame(0, Voucher::where('order_id', $o->id)->count());
        $this->assertDatabaseHas('integration_logs', ['integration' => 'tpay', 'event' => 'payment.amount_mismatch']);
    }

    public function test_refund_goes_through_tpay(): void
    {
        $o = $this->order();
        app(PaymentService::class)->startPayment($o);
        $this->notify($o);
        $v = Voucher::where('order_id', $o->id)->first();
        app(VoucherLifecycle::class)->refund($this->ownerCtx(), $v, 'odstąpienie');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/transactions/01HTPAY/refunds') && $r['amount'] == 200.0);
        $this->assertSame('CANCELLED', $v->fresh()->status->value);
    }
}
