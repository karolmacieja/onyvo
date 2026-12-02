<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class GamificationReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'gamification';
    }

    public static function title(): string
    {
        return 'Misje, konkursy i ręcznie przyznane nagrody';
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
        $missions = DB::table('missions as m')->where('m.company_id', $cid)
            ->selectRaw('m.name, m.kind, m.target, (SELECT COUNT(*) FROM mission_progress p WHERE p.mission_id = m.id) as participants')
            ->selectRaw("(SELECT COUNT(*) FROM customer_events e WHERE e.subject_type = 'App\\\\Models\\\\Mission' AND e.subject_id = m.id AND e.type = 'MISSION_COMPLETED' AND e.occurred_at BETWEEN ? AND ?) as completed", [$ctx->from, $ctx->to])
            ->get()->map(fn ($r) => (array) $r)->all();
        $winners = DB::table('contest_entries as e')->join('contests as c', 'c.id', '=', 'e.contest_id')
            ->join('company_memberships as m', 'm.id', '=', 'e.company_membership_id')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('c.company_id', $cid)->where('e.is_winner', true)->whereBetween('c.resolved_at', [$ctx->from, $ctx->to])
            ->selectRaw('c.name as contest, e.rank, COALESCE(u.name, u.email, u.phone) as customer, e.score, e.tickets')
            ->orderBy('c.name')->orderBy('e.rank')->get()->map(fn ($r) => (array) $r)->all();
        $manual = DB::table('audit_logs as a')->leftJoin('panel_users as p', function ($j) {
            $j->on('p.id', '=', 'a.actor_id')->where('a.actor_type', '=', 'panel_user');
        })->where('a.company_id', $cid)->whereIn('a.action', ['loyalty.manual_award', 'voucher.promo_issued'])->whereBetween('a.created_at', [$ctx->from, $ctx->to])
            ->orderBy('a.created_at')->get(['a.created_at', 'a.action', 'p.name as who', 'a.reason', 'a.data'])
            ->map(function ($r) {
                $r = (array) $r;
                $d = json_decode((string) $r['data'], true) ?: [];
                $r['to'] = isset($d['members']) ? count($d['members']).' klient(ów)' : '';
                $r['what'] = $d['kind'] ?? ($r['action'] === 'voucher.promo_issued' ? 'voucher promo' : '');
                unset($r['data']);

                return $r;
            })->all();

        return (new ReportResult)
            ->section('Misje', ['name' => ['Misja', 'text'], 'kind' => ['Rodzaj', 'text'], 'target' => ['Cel', 'int'], 'participants' => ['Uczestnicy', 'int'], 'completed' => ['Ukończone w okresie', 'int']], $missions)
            ->section('Zwycięzcy konkursów', ['contest' => ['Konkurs', 'text'], 'rank' => ['Miejsce', 'int'], 'customer' => ['Klient', 'text'], 'score' => ['Wynik', 'int'], 'tickets' => ['Losy', 'int']], $winners)
            ->section('Ręcznie przyznane nagrody, punkty i vouchery (audyt)', ['created_at' => ['Data', 'datetime'], 'who' => ['Kto', 'text'], 'what' => ['Co', 'text'], 'to' => ['Komu', 'text'], 'reason' => ['Powód', 'text']], $manual);
    }
}
