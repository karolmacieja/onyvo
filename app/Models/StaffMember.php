<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A waiter / floor manager. PINs live per location in `location_staff`. */
class StaffMember extends Model
{
    use BelongsToCompany;

    protected $hidden = ['card_token'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'card_issued_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EmployeeGroup::class, 'employee_group_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(EmployeeAttendance::class);
    }

    public function hasCard(): bool
    {
        return $this->card_code !== null;
    }

    /** Content of the card QR code. */
    public function cardQrPayload(): string
    {
        return 'OVYLY:E:'.$this->card_code;
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_staff')->withPivot(['id', 'role', 'active'])->withTimestamps();
    }
}
