<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Stripe Checkout on the company's own Stripe account (credentials: secret_key, webhook_secret). */
final class StripeGateway implements PaymentGatewayDriver
{
    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string
    {
        $res = Http::withToken($gateway->credentials['secret_key'] ?? '')->asForm()->timeout(20)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $returnUrl,
                'cancel_url' => $returnUrl.'?cancelled=1',
                'customer_email' => $order->buyer_email,
                'client_reference_id' => $order->uuid,
                'metadata[order]' => $order->uuid,
                'payment_method_types[0]' => 'card',
                'payment_method_types[1]' => 'blik',
                'payment_method_types[2]' => 'p24',
                'line_items[0][quantity]' => 1,
                'line_items[0][price_data][currency]' => 'pln',
                'line_items[0][price_data][unit_amount]' => $order->amount,
                'line_items[0][price_data][product_data][name]' => 'Vouchery '.$order->company->displayName().' ('.Money::format($order->amount).')',
            ]);
        if (! $res->successful()) {
            throw new RuntimeException('Stripe: '.$res->json('error.message'));
        }
        $order->gateway_ref = $res->json('id');
        $order->save();

        return (string) $res->json('url');
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?array
    {
        $payload = $request->getContent();
        $this->verifySignature($payload, (string) $request->header('Stripe-Signature'), $gateway->credentials['webhook_secret'] ?? '');
        $event = json_decode($payload, true);
        if (($event['type'] ?? '') !== 'checkout.session.completed') {
            return null;
        }
        $session = $event['data']['object'];

        return [(string) ($session['metadata']['order'] ?? $session['client_reference_id']), ($session['payment_status'] ?? '') === 'paid', $session['payment_intent'] ?? $session['id']];
    }

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void
    {
        $res = Http::withToken($gateway->credentials['secret_key'] ?? '')->asForm()
            ->post('https://api.stripe.com/v1/refunds', ['payment_intent' => $order->gateway_ref, 'amount' => $amount]);
        if (! $res->successful()) {
            throw new RuntimeException('Stripe refund: '.$res->json('error.message'));
        }
    }

    private function verifySignature(string $payload, string $header, string $secret): void
    {
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
            $parts[$k][] = $v;
        }
        $t = $parts['t'][0] ?? '';
        $expected = hash_hmac('sha256', $t.'.'.$payload, $secret);
        $ok = $t !== '' && abs(time() - (int) $t) < 600
            && collect($parts['v1'] ?? [])->contains(fn ($sig) => hash_equals($expected, $sig));
        if (! $ok) {
            throw new RuntimeException('Invalid Stripe signature');
        }
    }

    public function acknowledgement(): ?string
    {
        return null;
    }
}
