<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The company's OWN gateway account (money goes straight to the issuer, never through the operator). */
class PaymentGateway extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'sandbox' => 'boolean', 'active' => 'boolean'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
