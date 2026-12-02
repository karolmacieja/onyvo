<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceiptCorrection extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VoucherTransaction::class, 'voucher_transaction_id');
    }
}
