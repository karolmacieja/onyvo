<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Support\Hosts;
use Illuminate\Http\Request;

/** Local test gateway: a page on the shop host with "Zapłać" / "Odrzuć" buttons. */
final class MockGateway implements PaymentGatewayDriver
{
    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string
    {
        return Hosts::url(Hosts::tenant($order->company->slug), 'sklep/platnosc-testowa/'.$order->uuid);
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?array
    {
        return [(string) $request->input('order'), $request->input('result') === 'paid', 'mock-'.$request->input('order')];
    }

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void {}

    public function acknowledgement(): ?string
    {
        return null;
    }
}
