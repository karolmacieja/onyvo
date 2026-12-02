<?php

namespace App\Reports\Platform;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class PlatformGmvReport extends Report
{
    public static function audience(): string
    {
        return 'superadmin';
    }

    public static function key(): string
    {
        return 'platform-gmv';
    }

    public static function title(): string
    {
        return 'Globalny wolumen GMV';
    }

    public static function category(): string
    {
        return 'Wolumeny';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $rows = DB::table('voucher_transactions as t')->join('companies as c', 'c.id', '=', 't.company_id')
            ->whereBetween('t.created_at', [$ctx->from, $ctx->to])
            ->groupBy('c.name')->orderBy('c.name')
            ->selectRaw('c.name')
            ->selectRaw("SUM(CASE WHEN t.type='ISSUE' AND t.channel='ONLINE' THEN t.amount ELSE 0 END) as www")
            ->selectRaw("SUM(CASE WHEN t.type='ISSUE' AND t.channel='STATIONARY' THEN t.amount ELSE 0 END) as stationary")
            ->selectRaw("SUM(CASE WHEN t.type='ISSUE' AND t.channel='PAPER' THEN t.amount ELSE 0 END) as paper")
            ->selectRaw("SUM(CASE WHEN t.type='MIGRATE_IMPORT' THEN t.amount ELSE 0 END) as legacy")
            ->selectRaw("SUM(CASE WHEN t.type='ISSUE' AND t.is_promo=1 THEN t.amount ELSE 0 END) as promo")
            ->selectRaw("SUM(CASE WHEN t.type='ISSUE' THEN 1 ELSE 0 END) as sold_count")
            ->selectRaw("-SUM(CASE WHEN t.type IN ('REDEEM','VOID') THEN t.amount ELSE 0 END) as redeemed")
            ->get()->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)->section(null, [
            'name' => ['Sieć', 'text'], 'www' => ['Sklep WWW', 'money'], 'stationary' => ['Stacjonarne cyfrowe', 'money'],
            'paper' => ['Papierowe', 'money'], 'legacy' => ['Migracja legacy', 'money'], 'promo' => ['Promo (0 zł)', 'money'],
            'sold_count' => ['Liczba emisji', 'int'], 'redeemed' => ['Zrealizowano', 'money'],
        ], $rows, ReportResult::totals($rows, ['www', 'stationary', 'paper', 'legacy', 'promo', 'sold_count', 'redeemed'], ['name' => 'Razem']));
    }
}
