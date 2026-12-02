<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class AuditReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'audit';
    }

    public static function title(): string
    {
        return 'Audyt i antyfraud';
    }

    public static function category(): string
    {
        return 'Bezpieczeństwo';
    }

    public const ACTIONS = [
        'voucher.voided' => 'Storno (VOID)',
        'voucher.receipt_corrected' => 'Korekta nr rachunku POS',
        'voucher.resent' => 'Ponowna wysyłka / zmiana adresu',
        'voucher.promo_issued' => 'Wydanie konkursowe 0 zł',
        'import.committed' => 'Import legacy',
        'import.rolled_back' => 'Cofnięcie importu',
        'import.on_the_fly' => 'Migracja w locie',
        'voucher.refunded' => 'Zwrot',
        'TRANSFER_OWNER' => 'Przekazanie vouchera',
        'loyalty.voided' => 'Storno lojalnościowe',
        'loyalty.manual_award' => 'Ręczne przyznanie',
        'device.revoked' => 'Odpięcie urządzenia',
    ];

    public function build(ReportContext $ctx): ReportResult
    {
        $q = DB::table('audit_logs as a')->leftJoin('staff_members as s', 's.id', '=', 'a.staff_member_id')->leftJoin('locations as l', 'l.id', '=', 'a.location_id')
            ->where('a.company_id', $ctx->company->id)->whereIn('a.action', array_keys(self::ACTIONS))->whereBetween('a.created_at', [$ctx->from, $ctx->to]);
        if (($locs = $ctx->locations()) !== null) {
            $q->whereIn('a.location_id', $locs);
        }
        if (! empty($ctx->filters['staff_id'])) {
            $q->where('a.staff_member_id', (int) $ctx->filters['staff_id']);
        }
        $rows = $q->orderBy('a.created_at')->get(['a.created_at', 'a.action', 'l.name as location', 's.name as staff', 'a.reason', 'a.data'])
            ->map(function ($r) {
                $r = (array) $r;
                $r['action'] = self::ACTIONS[$r['action']] ?? $r['action'];
                $r['details'] = mb_substr((string) $r['data'], 0, 160);
                unset($r['data']);

                return $r;
            })->all();
        $counts = [];
        foreach ($rows as $r) {
            $counts[$r['action']] = ($counts[$r['action']] ?? 0) + 1;
        }
        $res = new ReportResult;
        foreach ($counts as $a => $n) {
            $res->summary($a, $n, 'int');
        }

        return $res->section(null, ['created_at' => ['Czas', 'datetime'], 'action' => ['Operacja', 'text'], 'location' => ['Lokal', 'text'],
            'staff' => ['Pracownik', 'text'], 'reason' => ['Powód', 'text'], 'details' => ['Szczegóły', 'text']], $rows);
    }
}
