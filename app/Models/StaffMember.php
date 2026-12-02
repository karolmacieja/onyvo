<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A waiter / floor manager. PINs live per location in `location_staff`. */
class StaffMember extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_staff')->withPivot(['id', 'role', 'active'])->withTimestamps();
    }
}
