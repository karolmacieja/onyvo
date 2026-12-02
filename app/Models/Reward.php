<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Reward extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'reward_locations');
    }

    public function isAvailableAt(Location $location): bool
    {
        return $this->location_scope !== 'SELECTED_LOCATIONS' || $this->locations->contains('id', $location->id);
    }

    /** Human label shown to the guest in the catalog. */
    public function locationLabel(): string
    {
        if ($this->location_scope !== 'SELECTED_LOCATIONS') {
            return 'Do odbioru we wszystkich lokalach';
        }
        $names = $this->locations->pluck('name')->all();

        return count($names) === 1 ? 'Tylko w: '.$names[0] : 'Tylko w: '.implode(', ', $names);
    }
}
