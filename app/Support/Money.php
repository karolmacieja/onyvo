<?php

namespace App\Support;

use InvalidArgumentException;

/** All money is integer grosze. Never floats in storage or arithmetic. */
final class Money
{
    public static function format(?int $grosze, bool $withCurrency = true): string
    {
        if ($grosze === null) {
            return '—';
        }
        $sign = $grosze < 0 ? '-' : '';
        $abs = abs($grosze);
        $s = $sign.number_format(intdiv($abs, 100), 0, ',', ' ').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return $withCurrency ? $s.' zł' : $s;
    }

    /** Plain decimal for exports (e.g. 1234.50). */
    public static function decimal(?int $grosze): string
    {
        if ($grosze === null) {
            return '';
        }
        $sign = $grosze < 0 ? '-' : '';
        $abs = abs($grosze);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Parse "200", "200,50", "200.5", "1 200,00 zł" into grosze using string arithmetic. */
    public static function parse(string|int|float|null $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value * 100;
        }
        $s = str_replace([' ', "\u{00A0}", 'zł', 'PLN'], '', (string) $value);
        $s = str_replace(',', '.', $s);
        if (! preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new InvalidArgumentException("Invalid amount: {$value}");
        }
        $grosze = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$grosze : $grosze;
    }

    /** VAT contained in a gross amount: gross * rate / (100 + rate), rounded half up. */
    public static function vatFromGross(int $gross, int $rate): int
    {
        return intdiv($gross * $rate * 2 + (100 + $rate), (100 + $rate) * 2);
    }
}
