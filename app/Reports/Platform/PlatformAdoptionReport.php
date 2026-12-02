<?php

namespace App\Reports\Platform;

use App\Models\Company;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class PlatformAdoptionReport extends Report
{
    public static function audience(): string
    {
        return 'superadmin';
    }

    public static function key(): string
    {
        return 'platform-adoption';
    }

    public static function title(): string
    {
        return 'Adopcja funkcji i lojalność';
    }

    public static function category(): string
    {
        return 'Produkt';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $rows = [];
        foreach (Company::orderBy('name')->get() as $c) {
            $rows[] = [
                'name' => $c->name,
                'members' => DB::table('company_memberships')->where('company_id', $c->id)->count(),
                'wallet' => DB::table('wallet_passes')->where('company_id', $c->id)->count(),
                'points' => (int) DB::table('loyalty_transactions')->where('company_id', $c->id)->where('points', '>', 0)->whereBetween('created_at', [$ctx->from, $ctx->to])->sum('points'),
                'rewards' => DB::table('user_rewards')->where('company_id', $c->id)->where('status', 'USED')->whereBetween('used_at', [$ctx->from, $ctx->to])->count(),
                'pos' => DB::table('pos_connections')->where('company_id', $c->id)->where('active', true)->count(),
            ];
        }

        return (new ReportResult)
            ->summary('Globalne konta klientów', DB::table('users')->count(), 'int')
            ->summary('Karty Apple/Google Wallet', DB::table('wallet_passes')->count(), 'int')
            ->section(null, ['name' => ['Sieć', 'text'], 'members' => ['Klienci', 'int'], 'wallet' => ['Karty Wallet', 'int'],
                'points' => ['Naliczone punkty', 'int'], 'rewards' => ['Odebrane nagrody', 'int'], 'pos' => ['Integracje POS', 'int']],
                $rows, ReportResult::totals($rows, ['members', 'wallet', 'points', 'rewards', 'pos'], ['name' => 'Razem']));
    }
}
