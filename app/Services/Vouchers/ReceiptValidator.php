<?php

namespace App\Services\Vouchers;

use App\Exceptions\DomainException;
use App\Models\Location;

/** POS receipt number rules: location/company regex plus a block list of dummy values (0000, 1111, test...). */
final class ReceiptValidator
{
    public static function normalize(?string $number): string
    {
        return strtoupper(trim((string) $number));
    }

    public static function isValid(Location $location, ?string $number): bool
    {
        $n = self::normalize($number);
        if ($n === '') {
            return false;
        }
        if (in_array($n, config('oryvo.vouchers.blocked_receipts', []), true)) {
            return false;
        }
        // Same digit repeated (0000, 99999...) or a plain ascending run (1234, 123456) is never a real receipt.
        if (preg_match('/^(.)\1+$/', $n) || str_contains('0123456789', $n)) {
            return false;
        }
        $regex = '#'.str_replace('#', '\#', $location->receiptRegex()).'#u';

        return @preg_match($regex, $n) === 1;
    }

    public static function assertValid(Location $location, ?string $number): string
    {
        if (! self::isValid($location, $number)) {
            throw DomainException::make('receipt.invalid', 'Nieprawidłowy numer rachunku POS. Wpisz numer z paragonu / rachunku (atrapy typu 0000, 1111, 1234 są blokowane).');
        }

        return self::normalize($number);
    }
}
