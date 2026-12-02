<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class SalesReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'sales';
    }

    public static function title(): string
    {
        return 'Sprzedaż i dynamika';
    }

    public static function category(): string
    {
        return 'Sprzedaż';
    }

    public static function feature(): ?string
    {
        return 'vouchers';
    }

    private function base(ReportContext $ctx, $from, $to)
    {
        return $ctx->scope(DB::table('voucher_transactions'), 'voucher_transactions.company_id', 'voucher_transactions.issuing_location_id')
            ->where('voucher_transactions.type', 'ISSUE')->whereBetween('voucher_transactions.created_at', [$from, $to]);
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $byChannel = $this->base($ctx, $ctx->from, $ctx->to)->groupBy('channel', 'tax_mode', 'payment_method')
            ->selectRaw('channel, tax_mode, payment_method, COUNT(*) as count, SUM(amount) as face_value, SUM(paid_amount) as paid')
            ->orderBy('channel')->get()->map(fn ($r) => ['channel' => \App\Support\Labels::channel($r->channel), 'payment_method' => \App\Support\Labels::payment($r->payment_method)] + (array) $r)->all();
        $ranking = $this->base($ctx, $ctx->from, $ctx->to)->join('locations as l', 'l.id', '=', 'voucher_transactions.issuing_location_id')
            ->groupBy('l.name')->selectRaw('l.name as location, COUNT(*) as count, SUM(paid_amount) as paid')
            ->orderByDesc('paid')->get()->map(fn ($r) => (array) $r)->all();

        $days = $ctx->from->diffInDays($ctx->to) + 1;
        $prevTo = $ctx->from->copy()->subSecond();
        $prevFrom = $prevTo->copy()->subDays($days)->addSecond();
        $yoyFrom = $ctx->from->copy()->subYear();
        $yoyTo = $ctx->to->copy()->subYear();
        $now = (int) $this->base($ctx, $ctx->from, $ctx->to)->sum('paid_amount');
        $prev = (int) $this->base($ctx, $prevFrom, $prevTo)->sum('paid_amount');
        $yoy = (int) $this->base($ctx, $yoyFrom, $yoyTo)->sum('paid_amount');

        return (new ReportResult)
            ->summary('Sprzedaż (wpłaty)', $now, 'money')
            ->summary('Poprzedni okres (MoM)', $prev, 'money')
            ->summary('Zmiana MoM', $prev ? round(($now - $prev) / $prev * 100, 1) : null, 'percent')
            ->summary('Rok wcześniej (YoY)', $yoy, 'money')
            ->section('Wg kanału, typu podatkowego i metody płatności', [
                'channel' => ['Kanał', 'text'], 'tax_mode' => ['Typ', 'text'], 'payment_method' => ['Płatność', 'text'],
                'count' => ['Liczba', 'int'], 'face_value' => ['Wartość nominalna', 'money'], 'paid' => ['Wpłaty', 'money'],
            ], $byChannel, ReportResult::totals($byChannel, ['count', 'face_value', 'paid'], ['channel' => 'Razem']))
            ->section('Ranking lokali', ['location' => ['Lokal', 'text'], 'count' => ['Liczba', 'int'], 'paid' => ['Wpłaty', 'money']], $ranking)
            ->note('Typ: MPV = bon różnego przeznaczenia, SPV = bon jednego przeznaczenia, PROMO = wydanie konkursowe za 0 zł.');
    }
}
