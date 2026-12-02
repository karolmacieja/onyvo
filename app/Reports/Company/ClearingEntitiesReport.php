<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Services\Vouchers\ClearingService;

class ClearingEntitiesReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'clearing-entities';
    }

    public static function title(): string
    {
        return 'Clearing spółkowy (między NIP-ami)';
    }

    public static function category(): string
    {
        return 'Rozliczenia';
    }

    public static function feature(): ?string
    {
        return 'vouchers';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $m = app(ClearingService::class)->legalEntityMatrix($ctx->company, $ctx->from, $ctx->to);

        return (new ReportResult)
            ->section('Kompensata netto (podstawa not obciążeniowych i przelewów)', [
                'payer' => ['Płaci (wystawca bonów)', 'text'], 'payer_nip' => ['NIP', 'text'],
                'payee' => ['Otrzymuje (realizujący)', 'text'], 'payee_nip' => ['NIP', 'text'], 'amount' => ['Kwota', 'money'],
            ], $m['net'])
            ->section('Macierz realizacji: spółka wystawiająca → spółka realizująca', [
                'issuer' => ['Wystawca', 'text'], 'redeemer' => ['Realizujący', 'text'], 'redemptions' => ['Realizacje', 'int'],
                'value' => ['Wartość', 'money'], 'legacy_value' => ['LEGACY', 'money'], 'promo_value' => ['PROMO (poza rozliczeniem)', 'money'],
            ], $m['rows'], ReportResult::totals($m['rows'], ['redemptions', 'value', 'legacy_value', 'promo_value'], ['issuer' => 'Razem']))
            ->note('Realizacje pomniejszone o storna (VOID). Bony PROMO wykazane osobno (clearing_value = 0), migrowane (LEGACY) w osobnej kolumnie.');
    }
}
