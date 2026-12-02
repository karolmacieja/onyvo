<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Domain extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }
}
