<?php

namespace App\Services\Documents;

use App\Models\AccountingDocument;

/** External VAT invoicing (SPV sales): Fakturownia / wFirma / iFirma -> KSeF. */
interface InvoicingProvider
{
    /** @return array{external_id: ?string, ksef_status: ?string} */
    public function issue(AccountingDocument $doc): array;
}
