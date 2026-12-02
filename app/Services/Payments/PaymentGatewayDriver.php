<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;

/**
 * A company's own payment gateway. Funds go directly to the issuing company (no PSD2/KNF exposure of the operator).
 */
interface PaymentGatewayDriver
{
    /** Start the payment; returns the URL to redirect the buyer to. */
    public function start(PaymentGateway $gateway, Order $order, string $returnUrl, string $notifyUrl): string;

    /**
     * Verify an incoming notification. Returns [orderUuid, paid(bool), gatewayRef] or null for irrelevant events.
     *
     * @return array{0: string, 1: bool, 2: ?string}|null
     */
    public function handleNotification(PaymentGateway $gateway, Request $request): ?array;

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void;
}
