<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class DocumentsReport extends Report
{
    public static function audience(): string
    {
        return 'admin';
    }

    public static function key(): string
    {
        return 'documents';
    }

    public static function title(): string
    {
        return 'Rejestr dokumentów i powiązań POS';
    }

    public static function category(): string
    {
        return 'Podatki';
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
        $docs = DB::table('accounting_documents as d')->join('legal_entities as e', 'e.id', '=', 'd.legal_entity_id')
            ->leftJoin('vouchers as v', 'v.id', '=', 'd.voucher_id')
            ->where('d.company_id', $ctx->company->id)->whereBetween('d.created_at', [$ctx->from, $ctx->to])->orderBy('d.created_at')
            ->get(['d.created_at', 'd.type', 'd.number', 'e.name as entity', 'd.buyer_nip', 'v.code', 'd.gross_amount', 'd.vat_rate', 'd.vat_amount', 'd.ksef_status'])
            ->map(fn ($r) => (array) $r)->all();
        $pos = DB::table('voucher_transactions as t')->join('vouchers as v', 'v.id', '=', 't.voucher_id')->leftJoin('locations as l', 'l.id', '=', 't.location_id')
            ->where('t.company_id', $ctx->company->id)->whereNotNull('t.pos_receipt_number')->whereBetween('t.created_at', [$ctx->from, $ctx->to])
            ->orderBy('t.created_at')
            ->selectRaw('t.created_at, t.type, l.name as location, v.code, t.tax_mode, -LEAST(t.amount,0) as redeemed, GREATEST(t.amount,0) as added, COALESCE((SELECT c.new_number FROM receipt_corrections c WHERE c.voucher_transaction_id = t.id ORDER BY c.id DESC LIMIT 1), t.pos_receipt_number) as receipt, t.fiscal_amount')
            ->get()->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->section('Noty księgowe (MPV), potwierdzenia, faktury (SPV), korekty / zwroty (REFUND)', [
                'created_at' => ['Data', 'datetime'], 'type' => ['Rodzaj', 'text'], 'number' => ['Numer', 'text'], 'entity' => ['Spółka', 'text'],
                'buyer_nip' => ['NIP nabywcy', 'text'], 'code' => ['Voucher', 'text'], 'gross_amount' => ['Kwota', 'money'],
                'vat_rate' => ['VAT %', 'int'], 'vat_amount' => ['VAT', 'money'], 'ksef_status' => ['KSeF', 'text'],
            ], $docs, ReportResult::totals($docs, ['gross_amount', 'vat_amount'], ['created_at' => 'Razem']))
            ->section('Transakcje powiązane z numerami rachunków POS', [
                'created_at' => ['Data', 'datetime'], 'type' => ['Operacja', 'text'], 'location' => ['Lokal', 'text'], 'code' => ['Voucher', 'text'],
                'tax_mode' => ['Typ', 'text'], 'redeemed' => ['Pobrano', 'money'], 'added' => ['Przywrócono / sprzedano', 'money'],
                'receipt' => ['Nr rachunku POS', 'text'], 'fiscal_amount' => ['Do fiskalizacji', 'money'],
            ], $pos);
    }
}
