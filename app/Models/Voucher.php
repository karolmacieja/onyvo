<?php

namespace App\Models;

use App\Enums\TaxMode;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    use BelongsToCompany;

    public const CHANNEL_ONLINE = 'ONLINE';

    public const CHANNEL_STATIONARY = 'STATIONARY';

    public const CHANNEL_PAPER = 'PAPER';

    public const CHANNEL_LEGACY = 'LEGACY';

    public const CHANNEL_PROMO = 'PROMO';

    protected function casts(): array
    {
        return [
            'status' => VoucherStatus::class,
            'type' => VoucherType::class,
            'tax_mode' => TaxMode::class,
            'external_pos_category_ids' => 'array',
            'is_legacy' => 'boolean',
            'visible_from' => 'datetime',
            'expires_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(VoucherTemplate::class, 'voucher_template_id');
    }

    public function design(): BelongsTo
    {
        return $this->belongsTo(VoucherDesign::class, 'voucher_design_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(VoucherTransaction::class)->orderBy('id');
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'voucher_locations');
    }

    public function issuingLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'issuing_location_id');
    }

    public function issuingLegalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'issuing_legal_entity_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function purchaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'purchaser_user_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(VoucherDelivery::class);
    }

    public function isPromo(): bool
    {
        return $this->tax_mode === TaxMode::Promo;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValidAt(Location $location): bool
    {
        if ($this->location_scope !== 'SELECTED_LOCATIONS') {
            return true;
        }

        return $this->locations()->whereKey($location->id)->exists();
    }

    public function hasRedemptions(): bool
    {
        return $this->transactions()->where('type', 'REDEEM')->exists();
    }

    /** Redemptions that were not reversed by a VOID. */
    public function hasRedemptionsNetOfVoids(): bool
    {
        $redeemed = $this->transactions()->where('type', 'REDEEM')->count();
        $voided = $this->transactions()->where('type', 'VOID')->count();

        return $redeemed > $voided;
    }

    /** "Untouched" = full balance, no redemptions (claimable transfer / refund rules). */
    public function isUntouched(): bool
    {
        return (int) $this->balance === (int) $this->initial_value && ! $this->hasRedemptionsNetOfVoids();
    }

    public function maskedCode(): string
    {
        return '…'.substr($this->code_normalized, -4);
    }

    public static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));
        // Legacy prefix ORYVO:V: (pre-rename test prints) is still accepted.
        if (str_starts_with($code, 'OVYLY:V:') || str_starts_with($code, 'ORYVO:V:')) {
            $code = substr($code, 8);
        }

        return preg_replace('/[^A-Z0-9]/', '', $code) ?? '';
    }
}
