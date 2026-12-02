<?php

namespace App\Enums;

/** MPV = bon różnego przeznaczenia (default), SPV = bon jednego przeznaczenia (known VAT), PROMO = free (0 zł). */
enum TaxMode: string
{
    case Mpv = 'MPV';
    case Spv = 'SPV';
    case Promo = 'PROMO';

    public function label(): string
    {
        return match ($this) {
            self::Mpv => 'MPV (bon różnego przeznaczenia)',
            self::Spv => 'SPV (bon jednego przeznaczenia)',
            self::Promo => 'Konkursowy / promocyjny (0 zł)',
        };
    }
}
