<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Benefit rules shared by a group of employees (e.g. "Sala", "Kuchnia", "Biuro"). */
class EmployeeGroup extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true, 'location_scope' => 'ALL_LOCATIONS', 'meals_per_day' => 1, 'meal_allowance' => 0,
        'off_duty_discount_percent' => 0, 'on_duty_discount_percent' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'employee_group_locations');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    public function isAvailableAt(Location $location): bool
    {
        return $this->location_scope !== 'SELECTED_LOCATIONS' || $this->locations->contains('id', $location->id);
    }

    public function locationLabel(): string
    {
        return $this->location_scope !== 'SELECTED_LOCATIONS' ? 'Wszystkie lokale' : ($this->locations->pluck('name')->implode(', ') ?: 'brak lokali');
    }

    public function hasMeals(): bool
    {
        return (int) $this->meal_allowance > 0 && (int) $this->meals_per_day > 0;
    }

    public function summary(): string
    {
        $parts = [];
        if ($this->hasMeals()) {
            $parts[] = 'w pracy: posiłek do '.Money::format((int) $this->meal_allowance).($this->meals_per_day > 1 ? ' × '.$this->meals_per_day : '').' dziennie';
        }
        if ($this->on_duty_discount_percent) {
            $parts[] = 'w pracy: rabat '.$this->on_duty_discount_percent.'%';
        }
        if ($this->off_duty_discount_percent) {
            $parts[] = 'poza pracą: rabat '.$this->off_duty_discount_percent.'%';
        }
        if ($this->monthly_discount_limit) {
            $parts[] = 'limit rabatów '.Money::format((int) $this->monthly_discount_limit).'/mies.';
        }

        return implode(' · ', $parts) ?: 'brak świadczeń';
    }
}
