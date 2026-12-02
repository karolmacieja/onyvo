<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** user × company: isolated loyalty balance and consents for one company. */
class CompanyMembership extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'consent_marketing_email' => 'boolean',
            'consent_marketing_sms' => 'boolean',
            'consent_marketing_push' => 'boolean',
            'consent_terms' => 'boolean',
            'tags' => 'array',
            'birthday' => 'date',
            'last_visit_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(UserReward::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class);
    }
}
