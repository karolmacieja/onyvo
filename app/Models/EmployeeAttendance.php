<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One working day of an employee. Sources: SCHEDULE (panel), PIN (scanner login), MANAGER (check-in on the scanner). */
class EmployeeAttendance extends Model
{
    use BelongsToCompany;

    public const SOURCES = ['SCHEDULE' => 'grafik', 'PIN' => 'logowanie do skanera', 'MANAGER' => 'potwierdzenie managera'];

    protected $table = 'employee_attendance';

    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'staff_member_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
