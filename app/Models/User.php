<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/** Global customer identity (one row per person across all companies). */
class User extends Authenticatable
{
    use HasApiTokens;

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $user) {
            $user->uuid ??= (string) Str::uuid();
            $user->card_token ??= self::newCardToken();
        });
    }

    public static function newCardToken(): string
    {
        return 'U'.strtoupper(Str::random(15));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    public function membershipFor(Company $company): ?CompanyMembership
    {
        return $this->memberships()->where('company_id', $company->id)->first();
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->email ?: ($this->phone ?: 'Gość'));
    }
}
