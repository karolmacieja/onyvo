<?php

namespace App\Reports\Location;

use App\Models\Location;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Services\Vouchers\ClearingService;

class LocationBalanceReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'location-balance';
    }

    public static function title(): string
    {
        return 'Bilans lokalowy punktu';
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
        $rows = [];
        $svc = app(ClearingService::class);
        $locations = Location::forCompany($ctx->company)->where('is_virtual', false)
            ->when($ctx->locations() !== null, fn ($q) => $q->whereIn('id', $ctx->locations()))->orderBy('name')->get();
        foreach ($locations as $loc) {
            $b = $svc->locationBalance($ctx->company, $loc, $ctx->from, $ctx->to);
            $rows[] = ['location' => $loc->name] + $b;
        }

        return (new ReportResult)->section(null, [
            'location' => ['Lokal', 'text'], 'sold_here_redeemed_here' => ['Sprzedane i zrealizowane u nas', 'money'],
            'sold_here_redeemed_elsewhere' => ['Nasze bony zrealizowane gdzie indziej', 'money'],
            'sold_elsewhere_redeemed_here' => ['Bony innych lokali / Sklepu Online zrealizowane u nas', 'money'],
            'net_receivable' => ['Saldo (należność +)', 'money'],
        ], $rows);
    }
}
