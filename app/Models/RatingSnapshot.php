<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RatingSnapshot extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['taken_on' => 'date'];
    }
}
