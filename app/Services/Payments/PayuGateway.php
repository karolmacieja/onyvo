<?php

namespace App\Services\Payments;

use App\Models\IntegrationLog;
use App\Models\Order;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * PayU REST API v2.1 (credentials: pos_id, client_id, client_secret, second_key).
 *  - OAuth client_credentials (cached), POST /api/v2_1/orders (no redirect following; answer carries redirectUri),
 *    our order uuid travels as extOrderId,
 *  - notification: JSON body signed in header OpenPayu-Signature (md5 or sha256 of body + second_key);
 *    COMPLETED = paid, CANCELED = failed, other statuses are intermediate and ignored,
 *  - refunds: POST /api/v2_1/orders/{orderId}/refunds.
 */
final class PayuGateway implements PaymentGatewayDriver
{
    private function base(PaymentGateway $g): string
    {
        return $g->sandbox ? 'https://secure.snd.payu.com' : 'https://secure.payu.com';
    }

    private function token(PaymentGateway $g): string
    {
        return Cache::remember('payu-token:'.$g->id.':'.md5((string) ($g->credentials['client_id'] ?? '')), 3000, function () use ($g) {
            $res = Http::asForm()->timeout(20)->post($this->base($g).'/pl/standard/user/oauth/authorize', [
                'grant_type' => 'client_credentials',
                'client_id' => $g->credentials['client_id'] ?? '',
                'client_secret' => $g->credentials['client_secret'] ?? '',
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('PayU auth: '.$res->body());
            }

            return (string) $res->json('access_token');
        });
    }

    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string
    {
        $res = Http::withToken($this->token($gateway))->acceptJson()->withoutRedirecting()->timeout(20)
            ->post($this->base($gateway).'/api/v2_1/orders', [
                'notifyUrl' => $notifyUrl,
                'continueUrl' => $returnUrl,
                'customerIp' => request()?->ip() ?? '127.0.0.1',
                'merchantPosId' => (string) ($gateway->credentials['pos_id'] ?? ''),
                'description' => mb_substr('Vouchery '.$order->company->displayName(), 0, 255),
                'currencyCode' => 'PLN',
                'totalAmount' => (string) $order->amount,
                'extOrderId' => $order->uuid,
                'buyer' => ['email' => $order->buyer_email, 'language' => 'pl'],
                'products' => collect($order->items)->map(fn ($i) => ['name' => 'Voucher', 'unitPrice' => (string) $i['price'], 'quantity' => '1'])->values()->all(),
            ]);
        if (! in_array($res->status(), [200, 201, 302], true) || $res->json('status.statusCode') !== 'SUCCESS') {
            throw new RuntimeException('PayU: '.$res->body());
        }
        $order->gateway_ref = (string) $res->json('orderId');
        $order->save();

        return (string) $res->json('redirectUri');
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?array
    {
        $body = $request->getContent();
        $header = [];
        foreach (explode(';', (string) $request->header('OpenPayu-Signature')) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            $header[trim($k)] = trim($v);
        }
        $key = (string) ($gateway->credentials['second_key'] ?? '');
        $algo = strtoupper($header['algorithm'] ?? 'MD5');
        $expected = $algo === 'SHA-256' || $algo === 'SHA256' ? hash('sha256', $body.$key) : md5($body.$key);
        if (! hash_equals($expected, $header['signature'] ?? '')) {
            throw new RuntimeException('Invalid PayU signature');
        }
        $order = json_decode($body, true)['order'] ?? null;
        if (! $order || ! in_array($order['status'] ?? '', ['COMPLETED', 'CANCELED'], true)) {
            return null; // PENDING / WAITING_FOR_CONFIRMATION: wait for the final status
        }

        return [(string) $order['extOrderId'], $order['status'] === 'COMPLETED', (string) $order['orderId'], (int) $order['totalAmount']];
    }

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void
    {
        $res = Http::withToken($this->token($gateway))->acceptJson()->timeout(20)
            ->post($this->base($gateway).'/api/v2_1/orders/'.urlencode((string) $order->gateway_ref).'/refunds', [
                'refund' => ['description' => 'Zwrot vouchera', 'amount' => (string) $amount, 'currencyCode' => 'PLN'],
            ]);
        IntegrationLog::create(['company_id' => $order->company_id, 'integration' => 'payu', 'direction' => 'out', 'event' => 'refund.request',
            'success' => $res->successful(), 'http_status' => $res->status()]);
        if (! $res->successful()) {
            throw new RuntimeException('PayU refund: '.$res->body());
        }
    }

    public function acknowledgement(): ?string
    {
        return null;
    }
}
