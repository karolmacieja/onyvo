<?php

namespace App\Services\Pos;

use App\Models\Location;

/** Simulated POS for development and demos (bill number "R<amount in zł>" yields a bill of that amount). */
final class MockPosProvider implements PosProvider
{
    public function openBill(Location $location, string $billNumber): ?array
    {
        if (! preg_match('/^R(\d+)$/i', $billNumber, $m)) {
            return null;
        }
        $total = (int) $m[1] * 100;

        return ['number' => $billNumber, 'total' => $total, 'items' => [
            ['name' => 'Danie główne', 'amount' => (int) round($total * 0.6), 'category_id' => 'MAIN'],
            ['name' => 'Deser', 'amount' => (int) round($total * 0.2), 'category_id' => 'DESSERT'],
            ['name' => 'Wino', 'amount' => $total - (int) round($total * 0.6) - (int) round($total * 0.2), 'category_id' => 'ALCOHOL'],
        ]];
    }

    public function applyVoucherPayment(Location $location, string $billNumber, int $amount, string $taxMode, string $voucherCode): bool
    {
        return true;
    }

    public function applyDiscount(Location $location, string $billNumber, int $amount, string $label): bool
    {
        return true;
    }
}
