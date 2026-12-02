<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class WalletPass extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['last_updated_at' => 'datetime'];
    }
}
