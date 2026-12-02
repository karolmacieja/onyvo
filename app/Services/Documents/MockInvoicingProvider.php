<?php

namespace App\Services\Documents;

use App\Models\AccountingDocument;

final class MockInvoicingProvider implements InvoicingProvider
{
    public function issue(AccountingDocument $doc): array
    {
        return ['external_id' => 'mock-'.$doc->id, 'ksef_status' => 'ACCEPTED'];
    }
}
