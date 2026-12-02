<?php

namespace App\Services\Pos;

use App\Models\Location;

/**
 * POS integration (Stage 3: iD POS via its official Integration Module, other POS later).
 * Stages 1-2 are POS-agnostic: the waiter enters the payment form in POS by hand and the receipt number here.
 */
interface PosProvider
{
    /** @return array{number: string, total: int, items: array<int, array{name: string, amount: int, category_id: ?string}>}|null */
    public function openBill(Location $location, string $billNumber): ?array;

    /** Apply a voucher as a payment form on an open bill, with the MPV/SPV fiscal flag. */
    public function applyVoucherPayment(Location $location, string $billNumber, int $amount, string $taxMode, string $voucherCode): bool;

    /** Apply a loyalty discount or reward item on an open bill. */
    public function applyDiscount(Location $location, string $billNumber, int $amount, string $label): bool;
}
