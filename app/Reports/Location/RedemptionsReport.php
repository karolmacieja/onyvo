<?php

namespace App\Reports\Location;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class RedemptionsReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'redemptions';
    }

    public static function title(): string
    {
        return 'Rejestr realizacji w lokalu';
    }

    public static function category(): string
    {
        return 'Operacje';
    }

    public static function feature(): ?string
    {
        return 'vouchers';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $rows = $ctx->scope(DB::table('voucher_transactions as t'), 't.company_id', 't.location_id')
            ->join('vouchers as v', 'v.id', '=', 't.voucher_id')->leftJoin('staff_members as s', 's.id', '=', 't.staff_member_id')->leftJoin('locations as l', 'l.id', '=', 't.location_id')
            ->whereIn('t.type', ['REDEEM', 'VOID'])->whereBetween('t.created_at', [$ctx->from, $ctx->to])->orderBy('t.created_at')
            ->selectRaw("t.created_at, l.name as location, t.type, v.code, CASE WHEN t.is_promo=1 THEN 'PROMO' WHEN t.is_legacy=1 THEN CONCAT(t.tax_mode,' / LEGACY') ELSE t.tax_mode END as kind, -t.amount as amount, t.surcharge, t.service_amount as service, COALESCE((SELECT c.new_number FROM receipt_corrections c WHERE c.voucher_transaction_id = t.id ORDER BY c.id DESC LIMIT 1), t.pos_receipt_number) as receipt, s.name as staff")
            ->get()->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)->section(null, ['created_at' => ['Czas', 'datetime'], 'location' => ['Lokal', 'text'], 'type' => ['Operacja', 'text'], 'code' => ['Kod', 'text'],
            'kind' => ['Typ', 'text'], 'amount' => ['Kwota z vouchera', 'money'], 'surcharge' => ['Dopłata gościa', 'money'], 'service' => ['Serwis', 'money'], 'receipt' => ['Nr rachunku POS', 'text'], 'staff' => ['Kelner', 'text']],
            $rows, ReportResult::totals($rows, ['amount', 'surcharge', 'service'], ['created_at' => 'Razem']));
    }
}
