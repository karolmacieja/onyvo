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
     * Calculator for one voucher: amount to register on the fiscal printer.
     *
     * @return array{surcharge: ?int, fiscal_amount: ?int, service: ?int}
     */
    public static function calculate(TaxMode $mode, int $voucherAmount, ?int $billTotal, bool $singleUse = false): array
    {
        return self::settle([['mode' => $mode, 'amount' => $voucherAmount, 'single' => $singleUse]], $billTotal);
    }

    /**
     * Calculator for one bill paid with one or more vouchers.
     *  - surcharge: what the guest pays on top (bill minus vouchers).
     *  - service: a single-use voucher is always used in full; when it is worth more than the bill, the rest is added
     *    to the bill as a service line (never for PROMO vouchers: their unused rest simply lapses).
     *  - fiscal_amount: MPV vouchers are fiscalised at redemption (the whole bill incl. service), SPV and PROMO amounts
     *    are not, so the printer gets: bill + service - (SPV + PROMO amounts), never below zero.
     *
     * @param  list<array{mode: TaxMode, amount: int, single?: bool}>  $parts
     * @return array{surcharge: ?int, fiscal_amount: ?int, service: ?int}
     */
    public static function settle(array $parts, ?int $billTotal): array
    {
        $total = $promo = $notFiscalised = 0;
        foreach ($parts as $p) {
            $total += $p['amount'];
            if ($p['mode'] === TaxMode::Promo) {
                $promo += $p['amount'];
            }
            if ($p['mode'] !== TaxMode::Mpv) {
                $notFiscalised += $p['amount'];
            }
        }
        if ($billTotal === null) {
            $mpv = $total - $notFiscalised;

            return ['surcharge' => null, 'fiscal_amount' => $mpv > 0 ? $mpv : null, 'service' => null];
        }
        $hasSingle = (bool) array_filter($parts, fn ($p) => ($p['single'] ?? false) && $p['mode'] !== TaxMode::Promo);
        // PROMO covers its items first; only the paid vouchers' rest becomes service.
        $service = $hasSingle ? max(0, ($total - $promo) - max(0, $billTotal - $promo)) : 0;
        $surcharge = max(0, $billTotal - $total);

        return [
            'surcharge' => $surcharge,
            'fiscal_amount' => max(0, $billTotal + $service - $notFiscalised),
            'service' => $service > 0 ? $service : null,
        ];
    }

    public static function describeAmount(int $grosze): string
    {
        return Money::format($grosze);
    }
}
