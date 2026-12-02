<?php

namespace App\Reports\Location;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class StaffActivityReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'staff-activity';
    }

    public static function title(): string
    {
        return 'Aktywność i rozliczenie personelu';
    }

    public static function category(): string
    {
        return 'Personel';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $v = $ctx->scope(DB::table('voucher_transactions as t'), 't.company_id', 't.location_id')->join('staff_members as s', 's.id', '=', 't.staff_member_id')
            ->whereBetween('t.created_at', [$ctx->from, $ctx->to])->groupBy('s.id', 's.name')
            ->selectRaw("s.id, s.name as staff, SUM(t.type='ISSUE') as sales, SUM(CASE WHEN t.type='ISSUE' THEN t.paid_amount ELSE 0 END) as sales_value, SUM(t.type='REDEEM') as redemptions, SUM(t.type='VOID') as voids")
            ->get()->keyBy('id');
        $l = $ctx->scope(DB::table('loyalty_transactions as t'), 't.company_id', 't.location_id')->whereNotNull('t.staff_member_id')
            ->whereBetween('t.created_at', [$ctx->from, $ctx->to])->groupBy('t.staff_member_id')
            ->selectRaw("t.staff_member_id as id, SUM(t.type='EARN') as scans")->pluck('scans', 'id');
        $c = $ctx->scope(DB::table('audit_logs as a'), 'a.company_id', 'a.location_id')->whereIn('a.action', ['voucher.receipt_corrected', 'voucher.resent'])
            ->whereBetween('a.created_at', [$ctx->from, $ctx->to])->whereNotNull('a.staff_member_id')->groupBy('a.staff_member_id')
            ->selectRaw('a.staff_member_id as id, COUNT(*) as n')->pluck('n', 'id');
        $rows = [];
        foreach ($v as $id => $r) {
            $rows[] = ['staff' => $r->staff, 'sales' => (int) $r->sales, 'sales_value' => (int) $r->sales_value, 'redemptions' => (int) $r->redemptions,
                'voids' => (int) $r->voids, 'corrections' => (int) ($c[$id] ?? 0), 'scans' => (int) ($l[$id] ?? 0)];
        }
        $devices = $ctx->scope(DB::table('devices as d'), 'd.company_id', 'd.location_id')->join('locations as l', 'l.id', '=', 'd.location_id')
            ->get(['l.name as location', 'd.name', 'd.paired_at', 'd.last_seen_at', 'd.revoked_at'])->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->section('Personel', ['staff' => ['Pracownik', 'text'], 'sales' => ['Sprzedaże', 'int'], 'sales_value' => ['Wartość sprzedaży', 'money'],
                'redemptions' => ['Realizacje', 'int'], 'voids' => ['Storna', 'int'], 'corrections' => ['Korekty / ponowne wysyłki', 'int'], 'scans' => ['Nabicia lojalnościowe', 'int']], $rows)
            ->section('Sparowane urządzenia', ['location' => ['Lokal', 'text'], 'name' => ['Urządzenie', 'text'], 'paired_at' => ['Sparowano', 'datetime'],
                'last_seen_at' => ['Ostatnio aktywne', 'datetime'], 'revoked_at' => ['Odpięte', 'datetime']], $devices);
    }
}
