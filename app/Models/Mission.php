<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mission extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    /** Google forbids rewarding reviews, so there is deliberately no "write a review" mission kind. */
    public const KINDS = [
        'VISITS' => 'Liczba wizyt',
        'DISTINCT_LOCATIONS' => 'Odwiedź różne lokale',
        'SPEND' => 'Wydaj kwotę',
        'VOUCHER_REDEMPTIONS' => 'Zrealizuj vouchery',
        'SURVEY' => 'Wypełnij wewnętrzną ankietę satysfakcji',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'repeatable' => 'boolean', 'active' => 'boolean'];
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    public function periodKey(\DateTimeInterface $at): string
    {
        return $this->period === 'MONTH' ? $at->format('Y-m') : 'all';
    }

    public function isRunning(\DateTimeInterface $at): bool
    {
        return $this->active
            && ($this->starts_at === null || $this->starts_at <= $at)
            && ($this->ends_at === null || $this->ends_at >= $at);
    }
}
