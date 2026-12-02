<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class LiabilityReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'liability';
    }

    public static function title(): string
    {
        return 'Zobowiązania i wygaśnięcia (Liability & Breakage)';
    }

    public static function category(): string
    {
        return 'Finanse';
    }

    public static function feature(): ?string
    {
        return 'vouchers';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $cid = $ctx->company->id;
        $liability = DB::table('vouchers as v')->leftJoin('legal_entities as e', 'e.id', '=', 'v.issuing_legal_entity_id')
            ->where('v.company_id', $cid)->whereIn('v.status', ['ACTIVE', 'PARTIALLY_USED'])
            ->groupBy('e.name', 'v.tax_mode')
            ->selectRaw("COALESCE(e.name, '—') as entity, v.tax_mode, COUNT(*) as count, SUM(v.balance) as balance")
            ->selectRaw('SUM(CASE WHEN v.expires_at < DATE_ADD(NOW(), INTERVAL 30 DAY) THEN v.balance ELSE 0 END) as exp_30')
            ->selectRaw('SUM(CASE WHEN v.expires_at >= DATE_ADD(NOW(), INTERVAL 30 DAY) AND v.expires_at < DATE_ADD(NOW(), INTERVAL 90 DAY) THEN v.balance ELSE 0 END) as exp_90')
            ->selectRaw('SUM(CASE WHEN v.expires_at >= DATE_ADD(NOW(), INTERVAL 90 DAY) OR v.expires_at IS NULL THEN v.balance ELSE 0 END) as exp_later')
            ->get()->map(fn ($r) => (array) $r)->all();
        $breakage = DB::table('voucher_transactions as t')->leftJoin('legal_entities as e', 'e.id', '=', 't.issuing_legal_entity_id')
            ->where('t.company_id', $cid)->where('t.type', 'EXPIRE')->whereBetween('t.created_at', [$ctx->from, $ctx->to])
            ->groupBy('e.name', 't.tax_mode')
            ->selectRaw("COALESCE(e.name, '—') as entity, t.tax_mode, COUNT(*) as count, -SUM(t.amount) as expired")
            ->get()->map(function ($r) {
                $r = (array) $r;
                $r['tax_effect'] = match ($r['tax_mode']) {
                    'MPV' => 'Przychód CIT/PIT wystawcy (bez VAT)',
                    'SPV' => 'VAT rozliczony przy sprzedaży — brak korekty',
                    default => 'Brak skutków (PROMO)',
                };

                return $r;
            })->all();
        $avgDays = DB::table('voucher_transactions as r')->join('voucher_transactions as i', function ($j) {
            $j->on('i.voucher_id', '=', 'r.voucher_id')->where('i.type', '=', 'ISSUE');
        })->where('r.company_id', $cid)->where('r.type', 'REDEEM')->whereBetween('r.created_at', [$ctx->from, $ctx->to])
            ->selectRaw('AVG(DATEDIFF(r.created_at, i.created_at)) as d')->value('d');

        return (new ReportResult)
            ->summary('Wartość voucherów w obiegu', array_sum(array_column($liability, 'balance')), 'money')
            ->summary('Wygasło w okresie (breakage)', array_sum(array_column($breakage, 'expired')), 'money')
            ->summary('Średni czas do realizacji (dni)', $avgDays !== null ? round((float) $avgDays, 1) : null, 'text')
            ->section('Aktywne niewykorzystane vouchery wg spółki i horyzontu wygaśnięcia', [
                'entity' => ['Spółka', 'text'], 'tax_mode' => ['Typ', 'text'], 'count' => ['Liczba', 'int'], 'balance' => ['Saldo', 'money'],
                'exp_30' => ['Wygasa < 30 dni', 'money'], 'exp_90' => ['30–90 dni', 'money'], 'exp_later' => ['> 90 dni', 'money'],
            ], $liability, ReportResult::totals($liability, ['count', 'balance', 'exp_30', 'exp_90', 'exp_later'], ['entity' => 'Razem']))
            ->section('Przeterminowane środki w okresie (EXPIRE)', [
                'entity' => ['Spółka', 'text'], 'tax_mode' => ['Typ', 'text'], 'count' => ['Liczba', 'int'], 'expired' => ['Kwota', 'money'], 'tax_effect' => ['Skutek', 'text'],
            ], $breakage, ReportResult::totals($breakage, ['count', 'expired'], ['entity' => 'Razem']));
    }
}
