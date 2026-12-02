<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['items' => 'array', 'gateway_payload' => 'array', 'terms_accepted' => 'boolean', 'paid_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $o) => $o->uuid ??= (string) Str::uuid());
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
