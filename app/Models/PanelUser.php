<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Panel account. SUPERADMIN = platform operator; OWNER/ADMIN = whole company (network admin);
 * MANAGER = only assigned locations.
 */
class PanelUser extends Authenticatable
{
    public const SUPERADMIN = 'SUPERADMIN';

    public const OWNER = 'OWNER';

    public const ADMIN = 'ADMIN';

    public const MANAGER = 'MANAGER';

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'blocked_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'panel_user_locations');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::SUPERADMIN;
    }

    public function isCompanyAdmin(): bool
    {
        return in_array($this->role, [self::OWNER, self::ADMIN], true);
    }

    public function isManager(): bool
    {
        return $this->role === self::MANAGER;
    }

    /** Location ids this user may see; null = every location of the company. */
    public function locationScope(): ?array
    {
        return $this->isManager() ? $this->locations()->pluck('locations.id')->all() : null;
    }

    public function canAccessLocation(Location|int $location): bool
    {
        $id = $location instanceof Location ? $location->id : $location;
        $scope = $this->locationScope();

        return $scope === null || in_array($id, $scope, true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::SUPERADMIN => 'Operator platformy',
            self::OWNER => 'Właściciel sieci',
            self::ADMIN => 'Administrator sieci',
            self::MANAGER => 'Manager lokalu',
            default => $this->role,
        };
    }
}
