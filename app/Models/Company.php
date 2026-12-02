<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Tenant: a brand / network of locations. */
class Company extends Model
{
    protected function casts(): array
    {
        return [
            'entitled_modules' => 'array',
            'disabled_features' => 'array',
            'pricing' => 'array',
            'branding' => 'array',
            'settings' => 'array',
            'in_oryvo_app' => 'boolean',
            'trial_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->uuid ??= (string) Str::uuid();
            $c->entitled_modules ??= [];
            $c->in_oryvo_app ??= true;
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(Addon::class, 'company_addons')->withPivot('monthly_fee')->withTimestamps();
    }

    public function legalEntities(): HasMany
    {
        return $this->hasMany(LegalEntity::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function voucherTemplates(): HasMany
    {
        return $this->hasMany(VoucherTemplate::class);
    }

    public function designs(): HasMany
    {
        return $this->hasMany(VoucherDesign::class);
    }

    public function staffMembers(): HasMany
    {
        return $this->hasMany(StaffMember::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class);
    }

    public function panelUsers(): HasMany
    {
        return $this->hasMany(PanelUser::class);
    }

    public function onlineLocation(): ?Location
    {
        return $this->locations()->where('is_virtual', true)->orderBy('id')->first();
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    public function brand(string $key, mixed $default = null): mixed
    {
        return data_get($this->branding ?? [], $key, $default);
    }

    public function displayName(): string
    {
        return $this->brand('app_name') ?: $this->name;
    }

    public function isOperational(): bool
    {
        return in_array($this->status, ['TRIAL', 'ACTIVE'], true);
    }
}
