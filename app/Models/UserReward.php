<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserReward extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(CompanyMembership::class, 'company_membership_id');
    }

    public function onlyLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'only_location_id');
    }

    public function isUsableAt(Location $location): bool
    {
        if ($this->status !== 'AVAILABLE' || ($this->expires_at && $this->expires_at->isPast())) {
            return false;
        }
        if ($this->only_location_id) {
            return $this->only_location_id === $location->id;
        }

        return $this->reward->isAvailableAt($location);
    }
}
