<?php

namespace App\Models;

use App\Enums\TxType;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Append-only voucher ledger entry. Amounts in grosze, signed (+ adds to balance, - takes from it). */
class VoucherTransaction extends Model
{
    use AppendOnly;
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['type' => TxType::class, 'is_legacy' => 'boolean', 'is_promo' => 'boolean', 'scope_confirmed' => 'boolean'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_transaction_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(ReceiptCorrection::class)->orderBy('id');
    }

    /** Receipt number after manager corrections. */
    public function currentReceiptNumber(): ?string
    {
        return $this->corrections->last()?->new_number ?? $this->pos_receipt_number;
    }

    public function isVoided(): bool
    {
        return self::query()->where('related_transaction_id', $this->id)->where('type', TxType::Void->value)->exists();
    }
}
