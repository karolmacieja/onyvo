<?php

namespace App\Reports\Location;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class LocationLoyaltyReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'location-loyalty';
    }

    public static function title(): string
    {
        return 'Raport lojalnościowy punktu';
    }

    public static function category(): string
    {
        return 'Lojalność';
    }

    public static function feature(): ?string
    {
        return 'rewards';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $rows = $ctx->scope(DB::table('loyalty_transactions as t'), 't.company_id', 't.location_id')->join('locations as l', 'l.id', '=', 't.location_id')
            ->whereBetween('t.created_at', [$ctx->from, $ctx->to])->groupBy('l.name')
            ->selectRaw("l.name as location, SUM(t.type='EARN') as scans, SUM(CASE WHEN t.type IN ('EARN','VOID') THEN t.points ELSE 0 END) as points, SUM(CASE WHEN t.type IN ('EARN','VOID') THEN t.stamps ELSE 0 END) as stamps")
            ->get()->map(fn ($r) => (array) $r)->keyBy('location')->all();
        $rewards = $ctx->scope(DB::table('user_rewards as u'), 'u.company_id', 'u.used_location_id')->join('locations as l', 'l.id', '=', 'u.used_location_id')
            ->where('u.status', 'USED')->whereBetween('u.used_at', [$ctx->from, $ctx->to])->groupBy('l.name')->selectRaw('l.name as location, COUNT(*) as n')->pluck('n', 'location');
        foreach ($rewards as $loc => $n) {
            $rows[$loc] ??= ['location' => $loc, 'scans' => 0, 'points' => 0, 'stamps' => 0];
            $rows[$loc]['rewards'] = (int) $n;
        }
        $rows = array_values(array_map(fn ($r) => $r + ['rewards' => 0], $rows));

        return (new ReportResult)->section(null, ['location' => ['Lokal', 'text'], 'scans' => ['Skany kart', 'int'], 'points' => ['Punkty', 'int'],
            'stamps' => ['Pieczątki', 'int'], 'rewards' => ['Wydane nagrody', 'int']], $rows, ReportResult::totals($rows, ['scans', 'points', 'stamps', 'rewards'], ['location' => 'Razem']));
    }
}
