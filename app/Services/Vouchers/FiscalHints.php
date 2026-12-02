<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Models\Company;
use App\Models\Voucher;
use App\Support\Money;

/**
 * Coloured instruction banners for the waiter (shown BEFORE the receipt is issued in POS).
 * colour: green | orange | red | yellow | blue
 */
final class FiscalHints
{
    public static function paymentName(Company $company): string
    {
        return (string) $company->setting('pos_payment_name', 'Voucher');
    }

    /** @return array{color: string, title: string, text: string} */
    public static function forRedemption(Voucher $voucher, Company $company): array
    {
        return match ($voucher->tax_mode) {
            TaxMode::Mpv => [
                'color' => 'green',
                'title' => 'FISKALIZUJ CAŁY RACHUNEK',
                'text' => 'Nabij cały rachunek ze stawkami pozycji (8% / 23%). Kwotę bonu zamknij w POS formą płatności: „'.self::paymentName($company).'”.',
            ],
            TaxMode::Spv => [
                'color' => 'orange',
                'title' => 'NIE FISKALIZUJ KWOTY VOUCHERA',
                'text' => 'VAT został rozliczony przy sprzedaży bonu (stawka '.$voucher->vat_rate.'%). Zafiskalizuj wyłącznie dopłatę gościa.',
            ],
            TaxMode::Promo => [
                'color' => 'yellow',
                'title' => 'VOUCHER KONKURSOWY / PROMO (0 ZŁ)',
                'text' => 'Rozlicz w POS wg polityki lokalu (rabat 100% / koszt reprezentacji). Zafiskalizuj tylko pozycje spoza zakresu nagrody.',
            ],
        };
    }

    /** @return array{color: string, title: string, text: string} */
    public static function forSale(TaxMode $mode, ?int $vatRate, bool $paper = false): array
    {
        return match ($mode) {
            TaxMode::Mpv => [
                'color' => 'red',
                'title' => 'NIE NABIJAJ NA KASĘ FISKALNĄ!',
                'text' => 'Bon MPV — brak podatku VAT w momencie sprzedaży (art. 8b ust. 1 ustawy o VAT). Pobierz płatność i zapisz ją jako sprzedaż bonu.',
            ],
            TaxMode::Spv => [
                'color' => 'green',
                'title' => 'ZAFISKALIZUJ SPRZEDAŻ (STAWKA '.$vatRate.'% VAT)',
                'text' => 'Bon SPV — nabij sprzedaż na kasę fiskalną i wpisz numer paragonu / faktury.',
            ],
            TaxMode::Promo => [
                'color' => 'yellow',
                'title' => 'WYDANIE NIEODPŁATNE (0 ZŁ)',
                'text' => 'Brak podatku VAT, brak noty, brak zapłaty. Wymagana autoryzacja PIN managera.',
            ],
        };
    }

    /**
     * Calculator: amount to register on the fiscal printer for a redemption.
     * MPV: the whole bill. SPV: only the guest's top-up. PROMO: only items outside the reward (top-up).
     *
     * @return array{surcharge: ?int, fiscal_amount: ?int}
     */
    public static function calculate(TaxMode $mode, int $voucherAmount, ?int $billTotal): array
    {
        if ($billTotal === null) {
            return ['surcharge' => null, 'fiscal_amount' => $mode === TaxMode::Mpv ? $voucherAmount : null];
        }
        $surcharge = max(0, $billTotal - $voucherAmount);

        return [
            'surcharge' => $surcharge,
            'fiscal_amount' => $mode === TaxMode::Mpv ? $billTotal : $surcharge,
        ];
    }

    public static function describeAmount(int $grosze): string
    {
        return Money::format($grosze);
    }
}
