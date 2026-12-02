<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Codes
{
    /** Random voucher code (12 chars, unambiguous alphabet), formatted XXXX-XXXX-XXXX when printed. */
    public static function voucher(?int $length = null): string
    {
        $length ??= (int) config('oryvo.vouchers.code_length', 12);
        $alphabet = (string) config('oryvo.vouchers.code_alphabet');
        $max = strlen($alphabet) - 1;
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }

    public static function pretty(string $normalized): string
    {
        return implode('-', str_split($normalized, 4));
    }

    public static function numeric(int $digits): string
    {
        $s = '';
        for ($i = 0; $i < $digits; $i++) {
            $s .= (string) random_int(0, 9);
        }

        return $s;
    }

    public static function token(int $length = 40): string
    {
        return Str::random($length);
    }

    /** Keyed deterministic hash (used for PINs per location, pairing codes, device tokens). */
    public static function hmac(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/[^0-9+]/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        }
        if (! str_starts_with($digits, '+')) {
            $digits = strlen($digits) === 9 ? '+48'.$digits : '+'.$digits;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/', $digits) ? $digits : null;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null || trim($email) === '') {
            return null;
        }
        $email = strtolower(trim($email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function validNip(string $nip): bool
    {
        $nip = preg_replace('/[^0-9]/', '', $nip) ?? '';
        if (strlen($nip) !== 10) {
            return false;
        }
        $w = [6, 5, 7, 2, 3, 4, 5, 6, 7];
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += $w[$i] * (int) $nip[$i];
        }

        return $sum % 11 === (int) $nip[9];
    }
}
