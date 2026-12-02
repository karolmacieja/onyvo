<?php

namespace App\Reports;

use App\Models\Company;
use App\Models\PanelUser;
use App\Services\Tenancy\Features;

final class ReportRegistry
{
    /** @return class-string<Report>[] */
    public static function all(): array
    {
        return [
            // SuperAdmin
            Platform\PlatformOverviewReport::class,
            Platform\PlatformGmvReport::class,
            Platform\PlatformAdoptionReport::class,
            Platform\PlatformMonitoringReport::class,
            // Company admin
            Company\SalesReport::class,
            Company\ClearingEntitiesReport::class,
            Company\ClearingLocationsReport::class,
            Company\LiabilityReport::class,
            Company\DocumentsReport::class,
            Company\LoyaltyReport::class,
            Company\GamificationReport::class,
            Company\AuditReport::class,
            Company\ReviewsReport::class,
            // Location manager (also visible to admins)
            Location\ShiftCashReport::class,
            Location\RedemptionsReport::class,
            Location\LocationBalanceReport::class,
            Location\StaffActivityReport::class,
            Location\LocationLoyaltyReport::class,
        ];
    }

    /** @return class-string<Report>|null */
    public static function find(string $key): ?string
    {
        foreach (self::all() as $class) {
            if ($class::key() === $key) {
                return $class;
            }
        }

        return null;
    }

    public static function allowed(string $class, PanelUser $user, ?Company $company): bool
    {
        $aud = $class::audience();
        $ok = match ($aud) {
            'superadmin' => $user->isSuperAdmin() && $company === null,
            'admin' => $company !== null && ($user->isSuperAdmin() || $user->isCompanyAdmin()),
            'manager' => $company !== null,
            default => false,
        };
        if ($ok && $company && $class::feature()) {
            $ok = Features::enabled($company, $class::feature());
        }

        return $ok;
    }

    /** @return array<string, class-string<Report>[]> grouped by category */
    public static function available(PanelUser $user, ?Company $company): array
    {
        $out = [];
        foreach (self::all() as $class) {
            if (self::allowed($class, $user, $company)) {
                $out[$class::category()][] = $class;
            }
        }

        return $out;
    }
}
