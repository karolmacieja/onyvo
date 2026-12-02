<?php

namespace App\Services\Payments;

use App\Models\IntegrationLog;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Tpay Open API (credentials: client_id, client_secret, merchant_id, security_code).
 *  - OAuth2 client_credentials token (cached per gateway),
 *  - POST /transactions -> transactionPaymentUrl (order uuid travels in `hiddenDescription` = tr_crc),
 *  - notification (form POST): md5(id + tr_id + tr_amount + tr_crc + security_code) must match md5sum,
 *    merchant id must match, status TRUE = paid; Tpay expects the plain-text body "TRUE",
 *  - refunds: POST /transactions/{id}/refunds.
 */
final class TpayGateway implements PaymentGatewayDriver
{
    private function base(PaymentGateway $g): string
    {
        return $g->sandbox ? 'https://openapi.sandbox.tpay.com' : 'https://api.tpay.com';
    }

    private function token(PaymentGateway $g): string
    {
        return Cache::remember('tpay-token:'.$g->id.':'.md5((string) ($g->credentials['client_id'] ?? '')), 6000, function () use ($g) {
            $res = Http::asForm()->timeout(20)->post($this->base($g).'/oauth/auth', [
                'client_id' => $g->credentials['client_id'] ?? '',
                'client_secret' => $g->credentials['client_secret'] ?? '',
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('Tpay auth: '.$res->body());
            }

            return (string) $res->json('access_token');
        });
    }

    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string
    {
        $res = Http::withToken($this->token($gateway))->acceptJson()->timeout(20)->post($this->base($gateway).'/transactions', [
            'amount' => (float) Money::decimal((int) $order->amount),
            'description' => mb_substr('Vouchery '.$order->company->displayName(), 0, 128),
            'hiddenDescription' => $order->uuid,
            'lang' => 'pl',
            'payer' => ['email' => $order->buyer_email, 'name' => $order->buyer_name ?: $order->buyer_email],
            'callbacks' => [
                'payerUrls' => ['success' => $returnUrl, 'error' => $returnUrl.'?cancelled=1'],
                'notification' => ['url' => $notifyUrl],
            ],
        ]);
        if (! $res->successful() || ! $res->json('transactionPaymentUrl')) {
            throw new RuntimeException('Tpay: '.$res->body());
        }
        $order->gateway_ref = (string) $res->json('transactionId');
        $order->gateway_payload = ['tpay_title' => $res->json('title')];
        $order->save();

        return (string) $res->json('transactionPaymentUrl');
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?array
    {
        $d = $request->all();
        $expected = md5(($d['id'] ?? '').($d['tr_id'] ?? '').($d['tr_amount'] ?? '').($d['tr_crc'] ?? '').($gateway->credentials['security_code'] ?? ''));
        if (! hash_equals($expected, (string) ($d['md5sum'] ?? ''))) {
            throw new RuntimeException('Invalid Tpay checksum');
        }
        if ((string) ($d['id'] ?? '') !== (string) ($gateway->credentials['merchant_id'] ?? '')) {
            throw new RuntimeException('Tpay merchant id mismatch');
        }
        $paid = ($d['tr_status'] ?? '') === 'TRUE' && ($d['tr_error'] ?? 'none') === 'none';

        // 4th element: amount actually paid (grosze) - checked against the order by PaymentService.
        // ref = null: keep the Open API transactionId (needed for refunds) stored at start().
        return [(string) $d['tr_crc'], $paid, null, Money::parse((string) ($d['tr_paid'] ?? $d['tr_amount'] ?? '0'))];
    }

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void
    {
        $res = Http::withToken($this->token($gateway))->acceptJson()->timeout(20)
            ->post($this->base($gateway).'/transactions/'.urlencode((string) $order->gateway_ref).'/refunds', ['amount' => (float) Money::decimal($amount)]);
        IntegrationLog::create(['company_id' => $order->company_id, 'integration' => 'tpay', 'direction' => 'out', 'event' => 'refund.request',
            'success' => $res->successful(), 'http_status' => $res->status()]);
        if (! $res->successful()) {
            throw new RuntimeException('Tpay refund: '.$res->body());
        }
    }

    public function acknowledgement(): ?string
    {
        return 'TRUE';
    }
}
