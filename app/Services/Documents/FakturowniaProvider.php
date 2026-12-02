<?php

namespace App\Services\Documents;

use App\Models\AccountingDocument;
use App\Models\IntegrationLog;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Fakturownia.pl REST: issues a paid VAT invoice and sends it to KSeF (gov_save_and_send). */
final class FakturowniaProvider implements InvoicingProvider
{
    public function issue(AccountingDocument $doc): array
    {
        $domain = config('oryvo.fakturownia.domain');
        $res = Http::timeout(20)->post("https://{$domain}.fakturownia.pl/invoices.json", [
            'api_token' => config('oryvo.fakturownia.token'),
            'gov_save_and_send' => true,
            'invoice' => [
                'kind' => $doc->type === AccountingDocument::CORRECTION ? 'correction' : 'vat',
                'oid' => 'oryvo-'.$doc->id,
                'status' => 'paid',
                'seller_name' => $doc->legalEntity->name,
                'seller_tax_no' => $doc->legalEntity->nip,
                'buyer_name' => $doc->buyer_name ?: 'Klient detaliczny',
                'buyer_tax_no' => $doc->buyer_nip,
                'buyer_email' => $doc->buyer_email,
                'positions' => [[
                    'name' => $doc->meta['line'] ?? 'Bon podarunkowy (SPV)',
                    'quantity' => 1,
                    'total_price_gross' => Money::decimal((int) $doc->gross_amount),
                    'tax' => $doc->vat_rate,
                ]],
            ],
        ]);
        IntegrationLog::create(['company_id' => $doc->company_id, 'integration' => 'fakturownia', 'direction' => 'out',
            'event' => 'invoice.create', 'success' => $res->successful(), 'http_status' => $res->status()]);
        if (! $res->successful()) {
            throw new RuntimeException('Fakturownia: '.$res->body());
        }

        return ['external_id' => (string) $res->json('id'), 'ksef_status' => 'SENT'];
    }
}
