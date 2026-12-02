<?php

namespace App\Enums;

enum VoucherStatus: string
{
    case Generated = 'GENERATED';
    case Active = 'ACTIVE';
    case PartiallyUsed = 'PARTIALLY_USED';
    case Redeemed = 'REDEEMED';
    case Expired = 'EXPIRED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Generated => 'Nieaktywny (wydrukowany)',
            self::Active => 'Aktywny',
            self::PartiallyUsed => 'Częściowo wykorzystany',
            self::Redeemed => 'Wykorzystany',
            self::Expired => 'Wygasły',
            self::Cancelled => 'Anulowany',
        };
    }

    public function isRedeemable(): bool
    {
        return $this === self::Active || $this === self::PartiallyUsed;
    }
}
