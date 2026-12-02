<?php

namespace App\Reports;

use App\Models\Company;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

final class ReportContext
{
    /** @param int[]|null $locationScope locations the viewer may see (null = all of the company) */
    public function __construct(
        public readonly ?Company $company,
        public readonly CarbonInterface $from,
        public readonly CarbonInterface $to,
        public readonly ?array $locationScope = null,
        public readonly ?int $locationId = null,
        public readonly ?int $shiftId = null,
        public readonly array $filters = [],
    ) {}

    /** Effective location filter: explicit choice (must be inside the scope) or the whole scope. */
    public function locations(): ?array
    {
        if ($this->locationId) {
            return $this->locationScope === null || in_array($this->locationId, $this->locationScope, true) ? [$this->locationId] : [0];
        }

        return $this->locationScope;
    }

    public function scope(Builder $q, string $companyCol = 'company_id', ?string $locationCol = 'location_id'): Builder
    {
        if ($this->company) {
            $q->where($companyCol, $this->company->id);
        }
        if ($locationCol && ($locs = $this->locations()) !== null) {
            $q->whereIn($locationCol, $locs);
        }

        return $q;
    }
}
