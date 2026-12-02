<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Przelewy24 REST v1 (credentials: merchant_id, pos_id, crc, api_key). */
final class Przelewy24Gateway implements PaymentGatewayDriver
{
    private function base(PaymentGateway $g): string
    {
        return $g->sandbox ? 'https://sandbox.przelewy24.pl' : 'https://secure.przelewy24.pl';
    }

    private function http(PaymentGateway $g)
    {
        return Http::withBasicAuth((string) ($g->credentials['pos_id'] ?? ''), (string) ($g->credentials['api_key'] ?? ''))->timeout(20);
    }

    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string
    {
        $c = $gateway->credentials;
        $sign = hash('sha384', json_encode([
            'sessionId' => $order->uuid, 'merchantId' => (int) $c['merchant_id'], 'amount' => $order->amount,
            'currency' => 'PLN', 'crc' => $c['crc'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $res = $this->http($gateway)->post($this->base($gateway).'/api/v1/transaction/register', [
            'merchantId' => (int) $c['merchant_id'], 'posId' => (int) $c['pos_id'], 'sessionId' => $order->uuid,
            'amount' => $order->amount, 'currency' => 'PLN', 'description' => 'Vouchery '.$order->company->displayName(),
            'email' => $order->buyer_email, 'country' => 'PL', 'language' => 'pl',
            'urlReturn' => $returnUrl, 'urlStatus' => $notifyUrl, 'sign' => $sign,
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('P24: '.$res->body());
        }

        return $this->base($gateway).'/trnRequest/'.$res->json('data.token');
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?array
    {
        $c = $gateway->credentials;
        $data = $request->all();
        $expected = hash('sha384', json_encode([
            'merchantId' => (int) $data['merchantId'], 'posId' => (int) $data['posId'], 'sessionId' => $data['sessionId'],
            'amount' => (int) $data['amount'], 'originAmount' => (int) $data['originAmount'], 'currency' => $data['currency'],
            'orderId' => (int) $data['orderId'], 'methodId' => (int) $data['methodId'], 'statement' => $data['statement'],
            'crc' => $c['crc'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (! hash_equals($expected, (string) ($data['sign'] ?? ''))) {
            throw new RuntimeException('Invalid P24 signature');
        }
        // Verification call is mandatory before treating the payment as complete.
        $verifySign = hash('sha384', json_encode([
            'sessionId' => $data['sessionId'], 'orderId' => (int) $data['orderId'], 'amount' => (int) $data['amount'],
            'currency' => 'PLN', 'crc' => $c['crc'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $res = $this->http($gateway)->put($this->base($gateway).'/api/v1/transaction/verify', [
            'merchantId' => (int) $c['merchant_id'], 'posId' => (int) $c['pos_id'], 'sessionId' => $data['sessionId'],
            'amount' => (int) $data['amount'], 'currency' => 'PLN', 'orderId' => (int) $data['orderId'], 'sign' => $verifySign,
        ]);

        return [(string) $data['sessionId'], $res->successful() && $res->json('data.status') === 'success', (string) $data['orderId']];
    }

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void
    {
        $res = $this->http($gateway)->post($this->base($gateway).'/api/v1/transaction/refund', [
            'requestId' => $order->uuid.'-refund-'.time(),
            'refunds' => [['orderId' => (int) $order->gateway_ref, 'sessionId' => $order->uuid, 'amount' => $amount, 'description' => 'Zwrot vouchera']],
            'refundsUuid' => (string) Str::uuid(),
        ]);
        if (! $res->successful()) {
            throw new RuntimeException('P24 refund: '.$res->body());
        }
    }

    public function acknowledgement(): ?string
    {
        return null;
    }
}
