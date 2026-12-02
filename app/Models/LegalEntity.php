<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Spółka (NIP) inside a company. */
class LegalEntity extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['vat_payer' => 'boolean'];
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }
}
