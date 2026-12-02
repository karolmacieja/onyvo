<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingDocument extends Model
{
    use BelongsToCompany;

    public const NOTE = 'NOTE';

    public const CONFIRMATION = 'CONFIRMATION';

    public const INVOICE = 'INVOICE';

    public const CORRECTION = 'CORRECTION';

    public const INTERCOMPANY_NOTE = 'INTERCOMPANY_NOTE';

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::NOTE => 'Nota księgowa',
            self::CONFIRMATION => 'Potwierdzenie sprzedaży bonu',
            self::INVOICE => 'Faktura VAT',
            self::CORRECTION => 'Korekta / zwrot',
            self::INTERCOMPANY_NOTE => 'Nota obciążeniowa (clearing)',
            default => $this->type,
        };
    }
}
