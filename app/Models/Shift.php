<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'opened_by_staff_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'closed_by_staff_id');
    }
}
