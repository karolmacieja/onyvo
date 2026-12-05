<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only register of staff meals and employee discounts (corrections are VOID rows). */
class EmployeeBenefit extends Model
{
    use AppendOnly;
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['on_duty' => 'boolean', 'created_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EmployeeGroup::class, 'employee_group_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function servedBy(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'served_by_staff_id');
    }

    public function voided(): bool
    {
        return self::where('related_benefit_id', $this->id)->where('type', 'VOID')->exists();
    }
}
