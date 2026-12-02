<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class BillingPeriod extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'paid_at' => 'datetime'];
    }
}
