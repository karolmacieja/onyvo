<?php

namespace App\Services\Documents;

use App\Enums\TaxMode;
use App\Models\AccountingDocument;
use App\Models\LegalEntity;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Support\Money;
use App\Support\Pdf;
use Throwable;

/**
 * Sales documents per tax regime:
 *  MPV  - no VAT at sale: accounting note (B2B, with NIP) or non-fiscal sale confirmation (B2C).
 *  SPV  - VAT at sale: fiscal receipt on POS (stationary, number stored on the ledger row) or VAT invoice
 *         via the invoicing provider (online, or when the buyer gives a NIP).
 *  PROMO - no document.
 */
final class DocumentService
{
    public function __construct(private readonly InvoicingProvider $invoicing) {}

    public function forVoucherSale(Voucher $voucher, VoucherTransaction $tx, ?string $buyerCompany = null): ?AccountingDocument
    {
        if ($voucher->tax_mode === TaxMode::Promo || (int) $voucher->paid_amount === 0 || ! $voucher->issuing_legal_entity_id) {
            return null;
        }
        $existing = AccountingDocument::where('voucher_transaction_id', $tx->id)->first();
        if ($existing) {
            return $existing;
        }
        $b2b = (bool) $voucher->purchaser_nip;
        if ($voucher->tax_mode === TaxMode::Mpv) {
            $type = $b2b ? AccountingDocument::NOTE : AccountingDocument::CONFIRMATION;
        } else {
            $stationaryReceipt = $voucher->channel !== Voucher::CHANNEL_ONLINE && ! $b2b;
            if ($stationaryReceipt) {
                return null; // fiscal receipt printed by POS; receipt number is on the ledger row
            }
            $type = AccountingDocument::INVOICE;
        }

        return $this->create($voucher, $tx, $type, (int) $voucher->paid_amount, $buyerCompany);
    }

    public function forRefund(Voucher $voucher, VoucherTransaction $tx): ?AccountingDocument
    {
        $original = AccountingDocument::where('voucher_id', $voucher->id)->whereIn('type', ['NOTE', 'CONFIRMATION', 'INVOICE'])->first();
        if (! $original && $voucher->tax_mode !== TaxMode::Spv) {
            return null;
        }
        $doc = $this->create($voucher, $tx, AccountingDocument::CORRECTION, -(int) $voucher->paid_amount, null);
        if ($original) {
            $doc->related_document_id = $original->id;
            $doc->save();
        }

        return $doc;
    }

    public function intercompanyNote(LegalEntity $from, LegalEntity $to, int $amount, string $period): AccountingDocument
    {
        return AccountingDocument::create([
            'company_id' => $from->company_id,
            'legal_entity_id' => $from->id,
            'type' => AccountingDocument::INTERCOMPANY_NOTE,
            'number' => DocumentNumbering::next($from->id, AccountingDocument::INTERCOMPANY_NOTE),
            'buyer_name' => $to->name,
            'buyer_nip' => $to->nip,
            'gross_amount' => $amount,
            'meta' => ['period' => $period, 'line' => 'Rozliczenie voucherów zrealizowanych w okresie '.$period, 'to_legal_entity_id' => $to->id],
        ]);
    }

    private function create(Voucher $voucher, VoucherTransaction $tx, string $type, int $gross, ?string $buyerCompany): AccountingDocument
    {
        $isVat = $voucher->tax_mode === TaxMode::Spv;
        $doc = AccountingDocument::create([
            'company_id' => $voucher->company_id,
            'legal_entity_id' => $voucher->issuing_legal_entity_id,
            'type' => $type,
            'number' => DocumentNumbering::next($voucher->issuing_legal_entity_id, $type),
            'voucher_id' => $voucher->id,
            'order_id' => $voucher->order_id,
            'voucher_transaction_id' => $tx->id,
            'buyer_name' => $buyerCompany ?: ($voucher->purchaser_email ?? null),
            'buyer_nip' => $voucher->purchaser_nip,
            'buyer_email' => $voucher->purchaser_email,
            'gross_amount' => $gross,
            'vat_rate' => $isVat ? $voucher->vat_rate : null,
            'vat_amount' => $isVat && $voucher->vat_rate ? Money::vatFromGross($gross, (int) $voucher->vat_rate) : 0,
            'meta' => [
                'line' => ($voucher->tax_mode === TaxMode::Mpv ? 'Bon różnego przeznaczenia (MPV)' : 'Bon jednego przeznaczenia (SPV)')
                    .' nr '.$voucher->code,
                'payment_method' => $tx->payment_method,
            ],
        ]);
        if ($isVat && in_array($type, [AccountingDocument::INVOICE, AccountingDocument::CORRECTION], true)) {
            try {
                $r = $this->invoicing->issue($doc);
                $doc->external_provider = config('ovyly.providers.invoicing');
                $doc->external_id = $r['external_id'];
                $doc->ksef_status = $r['ksef_status'];
            } catch (Throwable $e) {
                report($e);
                $doc->ksef_status = 'ERROR';
            }
            $doc->save();
        }

        return $doc;
    }

    public function pdf(AccountingDocument $doc): string
    {
        $doc->loadMissing('legalEntity', 'voucher');

        return Pdf::render(view('documents.pdf', ['doc' => $doc])->render());
    }
}
