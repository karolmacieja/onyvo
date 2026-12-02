<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['segment' => 'array', 'scheduled_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
