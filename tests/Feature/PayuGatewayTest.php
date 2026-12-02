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

class PayuGatewayTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        $this->gateway = PaymentGateway::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityA->id, 'provider' => 'payu', 'sandbox' => true,
            'credentials' => ['pos_id' => '300746', 'client_id' => '300746', 'client_secret' => 's', 'second_key' => 'b6ca15b0d1020e8094d9b5f8d163db54']]);
        Http::fake([
            'secure.snd.payu.com/pl/standard/user/oauth/authorize' => Http::response(['access_token' => 'tok']),
            'secure.snd.payu.com/api/v2_1/orders' => Http::response(['status' => ['statusCode' => 'SUCCESS'], 'redirectUri' => 'https://merch-prod.snd.payu.com/pay/?orderId=PAYU1', 'orderId' => 'PAYU1'], 302),
            'secure.snd.payu.com/api/v2_1/orders/PAYU1/refunds' => Http::response(['status' => ['statusCode' => 'SUCCESS']]),
        ]);
    }

    private function notify(Order $o, string $status, int $amount = 20000, ?string $sig = null)
    {
        $body = json_encode(['order' => ['orderId' => 'PAYU1', 'extOrderId' => $o->uuid, 'totalAmount' => (string) $amount, 'status' => $status]]);
        $sig ??= md5($body.'b6ca15b0d1020e8094d9b5f8d163db54');

        return $this->call('POST', 'http://api.'.config('ovyly.root_domain').'/v1/webhooks/payments/'.$this->gateway->id, [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_OPENPAYU_SIGNATURE' => "sender=checkout;signature={$sig};algorithm=MD5;content=DOCUMENT"], $body);
    }

    public function test_payu_full_flow(): void
    {
        $svc = app(PaymentService::class);
        $o = $svc->createOrder($this->company, null, [['template_id' => $this->mpv->id]], ['email' => 'k@example.com', 'terms' => true]);
        $this->assertStringContainsString('orderId=PAYU1', $svc->startPayment($o));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/v2_1/orders') && $r['extOrderId'] === $o->uuid && $r['totalAmount'] === '20000');

        $this->notify($o, 'COMPLETED', 20000, 'zly')->assertStatus(500);
        $this->notify($o, 'PENDING')->assertOk();
        $this->assertSame('PENDING', $o->fresh()->status);
        $this->notify($o, 'COMPLETED')->assertOk();
        $this->notify($o, 'COMPLETED')->assertOk();
        $this->assertSame('PAID', $o->fresh()->status);
        $v = Voucher::where('order_id', $o->id)->sole();

        app(VoucherLifecycle::class)->refund($this->ownerCtx(), $v, 'odstąpienie');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/orders/PAYU1/refunds') && $r['refund']['amount'] === '20000');
    }

    public function test_amount_mismatch_fails_order(): void
    {
        $svc = app(PaymentService::class);
        $o = $svc->createOrder($this->company, null, [['template_id' => $this->mpv->id]], ['email' => 'k@example.com', 'terms' => true]);
        $this->notify($o, 'COMPLETED', 100)->assertOk();
        $this->assertSame('FAILED', $o->fresh()->status);
    }
}
