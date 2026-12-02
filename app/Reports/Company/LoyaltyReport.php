<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Services\Billing\KpiService;
use Illuminate\Support\Facades\DB;

class LoyaltyReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'loyalty';
    }

    public static function title(): string
    {
        return 'Analityka programu lojalnościowego';
    }

    public static function category(): string
    {
        return 'Lojalność';
    }

    public static function feature(): ?string
    {
        return 'rewards';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $cid = $ctx->company->id;
        $growth = DB::table('company_memberships')->where('company_id', $cid)->whereBetween('created_at', [$ctx->from, $ctx->to])
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as new_members")->groupBy('month')->orderBy('month')
            ->get()->map(fn ($r) => (array) $r)->all();
        $top = DB::table('user_rewards as u')->join('rewards as r', 'r.id', '=', 'u.reward_id')->leftJoin('locations as l', 'l.id', '=', 'u.used_location_id')
            ->where('u.company_id', $cid)->where('u.status', 'USED')->whereBetween('u.used_at', [$ctx->from, $ctx->to])
            ->groupBy('r.name', 'l.name')->selectRaw("r.name as reward, COALESCE(l.name,'—') as location, COUNT(*) as count")
            ->orderByDesc('count')->limit(30)->get()->map(fn ($r) => (array) $r)->all();
        $campaigns = DB::table('campaigns')->where('company_id', $cid)->whereBetween('created_at', [$ctx->from, $ctx->to])
            ->get(['name', 'channel', 'status', 'recipients_count', 'skipped_count'])->map(fn ($r) => (array) $r)->all();
        $contests = DB::table('contests as c')->where('c.company_id', $cid)->whereBetween('c.starts_at', [$ctx->from, $ctx->to])
            ->selectRaw('c.name, c.status, (SELECT COUNT(*) FROM contest_entries e WHERE e.contest_id = c.id) as entries')
            ->get()->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->summary('Członkowie programu', DB::table('company_memberships')->where('company_id', $cid)->count(), 'int')
            ->summary('Wskaźnik powracalności', app(KpiService::class)->repeatRate($ctx->company, $ctx->from, $ctx->to), 'percent')
            ->summary('Punkty w obiegu', (int) DB::table('company_memberships')->where('company_id', $cid)->sum('points_balance'), 'int')
            ->summary('Pieczątki w obiegu', (int) DB::table('company_memberships')->where('company_id', $cid)->sum('stamps_balance'), 'int')
            ->section('Przyrost bazy gości', ['month' => ['Miesiąc', 'text'], 'new_members' => ['Nowi członkowie', 'int']], $growth)
            ->section('Najpopularniejsze nagrody wg lokali', ['reward' => ['Nagroda', 'text'], 'location' => ['Lokal', 'text'], 'count' => ['Wydano', 'int']], $top)
            ->section('Kampanie push / e-mail / SMS', ['name' => ['Kampania', 'text'], 'channel' => ['Kanał', 'text'], 'status' => ['Status', 'text'], 'recipients_count' => ['Odbiorcy', 'int'], 'skipped_count' => ['Pominięci (brak zgody)', 'int']], $campaigns)
            ->section('Konkursy', ['name' => ['Konkurs', 'text'], 'status' => ['Status', 'text'], 'entries' => ['Zgłoszenia', 'int']], $contests);
    }
}
