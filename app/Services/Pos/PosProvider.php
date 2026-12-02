<?php

namespace App\Services\Pos;

use App\Models\Location;

/**
 * Generic POS integration extension point (Stage 3 - native iD POS integration - is postponed;
 * implement `IdPosProvider` here when it resumes; only the simulator ships for now). The platform is POS-agnostic: the waiter enters the payment form in POS by hand and the receipt number here.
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
