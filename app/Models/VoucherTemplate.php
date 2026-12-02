<?php

namespace App\Models;

use App\Enums\TaxMode;
use App\Enums\VoucherType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Voucher product definition (type, tax mode, value, scope, restrictions). */
class VoucherTemplate extends Model
{
    use BelongsToCompany;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'type' => VoucherType::class,
            'tax_mode' => TaxMode::class,
            'amount_options' => 'array',
            'external_pos_category_ids' => 'array',
            'sold_online' => 'boolean',
            'sold_stationary' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'voucher_template_locations');
    }

    public function defaultDesign(): BelongsTo
    {
        return $this->belongsTo(VoucherDesign::class, 'default_design_id');
    }

    public function isOpenAmount(): bool
    {
        return $this->face_value === null && $this->tax_mode !== TaxMode::Promo;
    }

    /** Amount the buyer pays for a voucher of the given face value. */
    public function priceFor(int $faceValue): int
    {
        if ($this->tax_mode === TaxMode::Promo) {
            return 0;
        }

        return $this->price ?? $faceValue;
    }

    /** Validate an amount chosen for an open (in blanco) template. */
    public function acceptsAmount(int $amount): bool
    {
        if ($this->face_value !== null) {
            return $amount === (int) $this->face_value;
        }
        if ($amount <= 0) {
            return false;
        }
        if ($this->min_amount !== null && $amount < $this->min_amount) {
            return false;
        }

        return ! ($this->max_amount !== null && $amount > $this->max_amount);
    }
}
