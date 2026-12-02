<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRun extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['granted' => 'array', 'delivered' => 'boolean'];
    }
}
