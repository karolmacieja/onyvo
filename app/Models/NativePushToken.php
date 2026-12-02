<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NativePushToken extends Model
{
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
