<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected function casts(): array
    {
        return ['modules' => 'array', 'user_tiers' => 'array', 'is_custom' => 'boolean', 'active' => 'boolean'];
    }
}
