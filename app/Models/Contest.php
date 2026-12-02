<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contest extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ContestEntry::class);
    }

    public function prizeReward(): BelongsTo
    {
        return $this->belongsTo(Reward::class, 'prize_reward_id');
    }

    public function prizeTemplate(): BelongsTo
    {
        return $this->belongsTo(VoucherTemplate::class, 'prize_voucher_template_id');
    }

    public function isOpen(\DateTimeInterface $at): bool
    {
        return $this->status === 'ACTIVE' && $this->starts_at <= $at && $this->ends_at >= $at;
    }
}
