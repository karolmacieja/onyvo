<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocationStaff extends Model
{
    protected $attributes = ['active' => true];

    public const WAITER = 'WAITER';

    public const MANAGER = 'MANAGER';

    protected $table = 'location_staff';

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function isManager(): bool
    {
        return $this->role === self::MANAGER;
    }
}
