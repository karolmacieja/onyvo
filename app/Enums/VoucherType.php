<?php

namespace App\Enums;

enum VoucherType: string
{
    case Monetary = 'MONETARY';
    case MonetaryRestricted = 'MONETARY_RESTRICTED';
    case ItemPackage = 'ITEM_PACKAGE';

    public function label(): string
    {
        return match ($this) {
            self::Monetary => 'Kwotowy',
            self::MonetaryRestricted => 'Kwotowy z ograniczeniem',
            self::ItemPackage => 'Rzeczowy / pakietowy',
        };
    }
}
