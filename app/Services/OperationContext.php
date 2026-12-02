<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Device;
use App\Models\Location;
use App\Models\LocationStaff;
use App\Models\PanelUser;
use App\Models\Shift;
use App\Models\StaffMember;

/** Who does an operation, where and on which device (attached to ledger rows and the audit log). */
final class OperationContext
{
    public function __construct(
        public readonly Company $company,
        public readonly ?Location $location = null,
        public readonly ?Device $device = null,
        public readonly ?StaffMember $staff = null,
        public readonly ?LocationStaff $staffRole = null,
        public readonly ?PanelUser $panelUser = null,
        public readonly ?Shift $shift = null,
        public readonly ?string $ip = null,
        /** Manager who authorised this operation with their PIN (escalation). */
        public readonly ?LocationStaff $authorizedBy = null,
        /** Operations started by the platform itself (automations, contests) with management-level rights. */
        public readonly bool $systemAuthorized = false,
    ) {}

    /** System actor with manager rights (e.g. marketing automations issuing promo vouchers). */
    public static function automation(Company $company, ?Location $location = null): self
    {
        return new self($company, $location, systemAuthorized: true);
    }

    public static function system(Company $company): self
    {
        return new self($company);
    }

    public static function panel(PanelUser $user, Company $company, ?Location $location = null, ?string $ip = null): self
    {
        return new self($company, $location, panelUser: $user, ip: $ip);
    }

    public function withAuthorization(?LocationStaff $manager): self
    {
        return new self($this->company, $this->location, $this->device, $this->staff, $this->staffRole,
            $this->panelUser, $this->shift, $this->ip, $manager, $this->systemAuthorized);
    }

    /** Manager-level rights: a manager PIN on the floor, a manager's PIN escalation, or any panel user. */
    public function isManager(): bool
    {
        return $this->panelUser !== null || $this->systemAuthorized
            || ($this->staffRole?->isManager() ?? false)
            || ($this->authorizedBy?->isManager() ?? false);
    }

    public function actorType(): string
    {
        return match (true) {
            $this->panelUser !== null => 'panel_user',
            $this->staff !== null => 'staff',
            $this->device !== null => 'device',
            default => 'system',
        };
    }

    public function actorId(): ?int
    {
        return $this->panelUser?->id ?? $this->staff?->id ?? $this->device?->id;
    }
}
