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
     * Verify an incoming notification. Returns [orderUuid, paid(bool), gatewayRef, paidAmount?(grosze)] or null for
     * irrelevant events. When the paid amount is given, it must equal the order amount.
     *
     * @return array{0: string, 1: bool, 2: ?string, 3?: ?int}|null
     */
    public function handleNotification(PaymentGateway $gateway, Request $request): ?array;

    public function refund(PaymentGateway $gateway, Order $order, int $amount): void;

    /** Plain-text body the gateway expects in the webhook response (null = JSON {"ok":true}). */
    public function acknowledgement(): ?string;
}
