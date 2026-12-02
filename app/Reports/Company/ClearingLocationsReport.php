<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Services\Vouchers\ClearingService;

class ClearingLocationsReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'clearing-locations';
    }

    public static function title(): string
    {
        return 'Clearing lokalowy (zarządczy, P&L i food cost)';
    }

    public static function category(): string
    {
        return 'Rozliczenia';
    }

    public static function feature(): ?string
    {
        return 'vouchers';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $rows = app(ClearingService::class)->locationMatrix($ctx->company, $ctx->from, $ctx->to, $ctx->locations());

        return (new ReportResult)->section(null, [
            'issuer' => ['Lokal sprzedający (w tym Sklep Online)', 'text'], 'redeemer' => ['Lokal realizujący', 'text'], 'redemptions' => ['Realizacje', 'int'],
            'value' => ['Wartość', 'money'], 'legacy_value' => ['LEGACY', 'money'], 'promo_value' => ['PROMO', 'money'],
        ], $rows, ReportResult::totals($rows, ['redemptions', 'value', 'legacy_value', 'promo_value'], ['issuer' => 'Razem']))
            ->note('Rozliczenie wewnętrzne między lokalami (także w ramach jednej spółki) i wirtualnym Sklepem Online.');
    }
}
