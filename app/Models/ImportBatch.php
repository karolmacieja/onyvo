<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use BelongsToCompany;

    public const IN_CIRCULATION = 'IN_CIRCULATION';

    public const BLANK_POOL = 'BLANK_POOL';

    protected function casts(): array
    {
        return ['errors' => 'array', 'payload' => 'array', 'committed_at' => 'datetime', 'rolled_back_at' => 'datetime'];
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }
}
