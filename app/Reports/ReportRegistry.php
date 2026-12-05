<?php

namespace App\Reports;

use App\Models\Company;
use App\Models\PanelUser;
use App\Reports\Company\AuditReport;
use App\Reports\Company\ClearingEntitiesReport;
use App\Reports\Company\ClearingLocationsReport;
use App\Reports\Company\DocumentsReport;
use App\Reports\Company\EmployeeBenefitsReport;
use App\Reports\Company\GamificationReport;
use App\Reports\Company\LiabilityReport;
use App\Reports\Company\LoyaltyReport;
use App\Reports\Company\ReviewsReport;
use App\Reports\Company\SalesReport;
use App\Reports\Location\LocationBalanceReport;
use App\Reports\Location\LocationLoyaltyReport;
use App\Reports\Location\RedemptionsReport;
use App\Reports\Location\ShiftCashReport;
use App\Reports\Location\StaffActivityReport;
use App\Reports\Platform\PlatformAdoptionReport;
use App\Reports\Platform\PlatformGmvReport;
use App\Reports\Platform\PlatformMonitoringReport;
use App\Reports\Platform\PlatformOverviewReport;
use App\Services\Tenancy\Features;

final class ReportRegistry
{
    /** @return class-string<Report>[] */
    public static function all(): array
    {
        return [
            // SuperAdmin
            PlatformOverviewReport::class,
            PlatformGmvReport::class,
            PlatformAdoptionReport::class,
            PlatformMonitoringReport::class,
            // Company admin
            SalesReport::class,
            ClearingEntitiesReport::class,
            ClearingLocationsReport::class,
            LiabilityReport::class,
            DocumentsReport::class,
            LoyaltyReport::class,
            GamificationReport::class,
            AuditReport::class,
            ReviewsReport::class,
            EmployeeBenefitsReport::class,
            // Location manager (also visible to admins)
            ShiftCashReport::class,
            RedemptionsReport::class,
            LocationBalanceReport::class,
            StaffActivityReport::class,
            LocationLoyaltyReport::class,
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
