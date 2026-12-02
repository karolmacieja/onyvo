<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingResource extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['opening_hours' => 'array', 'active' => 'boolean'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
