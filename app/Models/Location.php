<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Physical location or the virtual "Sklep Online / Centrala". */
class Location extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['is_virtual' => 'boolean', 'active' => 'boolean'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(StaffMember::class, 'location_staff')->withPivot(['id', 'role', 'active'])->withTimestamps();
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function googleReviewUrl(): ?string
    {
        if ($this->google_review_url) {
            return $this->google_review_url;
        }

        return $this->google_place_id
            ? 'https://search.google.com/local/writereview?placeid='.urlencode($this->google_place_id)
            : null;
    }

    public function receiptRegex(): string
    {
        return $this->receipt_regex ?: ($this->company?->setting('receipt_regex') ?: '^[A-Za-z0-9\/\-]{3,30}$');
    }
}
