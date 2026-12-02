<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tenant-owned model: always query through the company (`scopeForCompany`) from client-facing code. */
trait BelongsToCompany
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        return $query->where($this->getTable().'.company_id', $company instanceof Company ? $company->id : $company);
    }
}
