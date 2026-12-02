<?php

namespace App\Reports\Location;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

/**
 * Shift / day closing: stationary voucher sales split into cash in the drawer vs card terminal (MPV and SPV
 * separately), redemptions, voids, guest top-ups and loyalty activity. MPV sales never appear on the fiscal
 * printer's daily report, so this is what reconciles the drawer.
 */
class ShiftCashReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'shift-cash';
    }

    public static function title(): string
    {
        return 'Podsumowanie dnia / zmiany (kasa, vouchery, lojalność)';
    }

    public static function category(): string
    {
        return 'Kasa';
    }

    private function tx(ReportContext $ctx)
    {
        $q = $ctx->scope(DB::table('voucher_transactions'));
        if ($ctx->shiftId) {
            return $q->where('shift_id', $ctx->shiftId);
        }

        return $q->whereBetween('created_at', [$ctx->from, $ctx->to]);
    }

    private function loyalty(ReportContext $ctx)
    {
        $q = $ctx->scope(DB::table('loyalty_transactions'));

        return $ctx->shiftId ? $q->where('shift_id', $ctx->shiftId) : $q->whereBetween('created_at', [$ctx->from, $ctx->to]);
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $sales = $this->tx($ctx)->where('type', 'ISSUE')->whereIn('channel', ['STATIONARY', 'PAPER'])
            ->groupBy('tax_mode', 'payment_method')->selectRaw('tax_mode, payment_method, COUNT(*) as count, SUM(paid_amount) as paid')
            ->orderBy('tax_mode')->get()->map(fn ($r) => (array) $r)->all();
        $cash = array_sum(array_map(fn ($r) => $r['payment_method'] === 'CASH' ? (int) $r['paid'] : 0, $sales));
        $card = array_sum(array_map(fn ($r) => $r['payment_method'] === 'CARD' ? (int) $r['paid'] : 0, $sales));
        $mpvCash = array_sum(array_map(fn ($r) => $r['payment_method'] === 'CASH' && $r['tax_mode'] === 'MPV' ? (int) $r['paid'] : 0, $sales));

        $red = $this->tx($ctx)->whereIn('type', ['REDEEM', 'VOID'])->groupBy('tax_mode')
            ->selectRaw("tax_mode, SUM(type='REDEEM') as redemptions, SUM(type='VOID') as voids, -SUM(amount) as net_value, SUM(CASE WHEN type='REDEEM' AND NOT EXISTS (SELECT 1 FROM voucher_transactions vv WHERE vv.related_transaction_id = voucher_transactions.id AND vv.type = 'VOID') THEN COALESCE(surcharge,0) ELSE 0 END) as surcharge, SUM(CASE WHEN type='REDEEM' AND NOT EXISTS (SELECT 1 FROM voucher_transactions vv WHERE vv.related_transaction_id = voucher_transactions.id AND vv.type = 'VOID') THEN COALESCE(service_amount,0) ELSE 0 END) as service, SUM(CASE WHEN type='REDEEM' AND NOT EXISTS (SELECT 1 FROM voucher_transactions vv WHERE vv.related_transaction_id = voucher_transactions.id AND vv.type = 'VOID') THEN COALESCE(fiscal_amount,0) ELSE 0 END) as fiscal")
            ->get()->map(fn ($r) => (array) $r)->all();
        $refunds = (int) $this->tx($ctx)->where('type', 'REFUND')->sum('paid_amount');

        $l = $this->loyalty($ctx);
        $loyalty = [
            ['metric' => 'Skany kart (naliczenia)', 'value' => (clone $l)->where('type', 'EARN')->count()],
            ['metric' => 'Naliczone punkty', 'value' => (int) (clone $l)->where('type', 'EARN')->sum('points')],
            ['metric' => 'Naliczone pieczątki', 'value' => (int) (clone $l)->where('type', 'EARN')->sum('stamps')],
            ['metric' => 'Storna lojalnościowe', 'value' => (clone $l)->where('type', 'VOID')->count()],
        ];
        $rewardsQ = $ctx->scope(DB::table('user_rewards'), 'company_id', 'used_location_id')->where('status', 'USED');
        if ($ctx->shiftId) {
            $shift = DB::table('shifts')->find($ctx->shiftId);
            $rewardsQ->whereBetween('used_at', [$shift->opened_at, $shift->closed_at ?? now()]);
        } else {
            $rewardsQ->whereBetween('used_at', [$ctx->from, $ctx->to]);
        }
        $loyalty[] = ['metric' => 'Wydane nagrody', 'value' => $rewardsQ->count()];

        return (new ReportResult)
            ->summary('Gotówka w szufladzie (sprzedaż bonów)', $cash - max(0, 0), 'money')
            ->summary('w tym MPV gotówka', $mpvCash, 'money')
            ->summary('Terminal płatniczy (sprzedaż bonów)', $card, 'money')
            ->summary('Zwroty', -$refunds, 'money')
            ->section('Sprzedaż stacjonarna voucherów', ['tax_mode' => ['Typ', 'text'], 'payment_method' => ['Płatność', 'text'], 'count' => ['Liczba', 'int'], 'paid' => ['Kwota', 'money']],
                $sales, ReportResult::totals($sales, ['count', 'paid'], ['tax_mode' => 'Razem']))
            ->section('Realizacje voucherów', ['tax_mode' => ['Typ', 'text'], 'redemptions' => ['Realizacje', 'int'], 'voids' => ['Storna', 'int'],
                'net_value' => ['Wartość netto', 'money'], 'surcharge' => ['Dopłaty gości', 'money'], 'service' => ['Serwis z voucherów', 'money'], 'fiscal' => ['Do fiskalizacji', 'money']],
                $red, ReportResult::totals($red, ['redemptions', 'voids', 'net_value', 'surcharge', 'service', 'fiscal'], ['tax_mode' => 'Razem']))
            ->section('Lojalność', ['metric' => ['Pozycja', 'text'], 'value' => ['Wartość', 'int']], $loyalty)
            ->note('Serwis z voucherów: reszta z voucherów jednorazowych wartych więcej niż rachunek, dobita do rachunku. Dopłaty, serwis i fiskalizacja nie obejmują realizacji anulowanych stornem.')
            ->note('MPV: sprzedaż bonu NIE jest nabijana na kasę fiskalną — gotówka z tej sprzedaży nie figuruje na raporcie dobowym drukarki.');
    }
}
