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
            \App\Reports\Platform\PlatformOverviewReport::class,
            \App\Reports\Platform\PlatformGmvReport::class,
            \App\Reports\Platform\PlatformAdoptionReport::class,
            \App\Reports\Platform\PlatformMonitoringReport::class,
            // Company admin
            \App\Reports\Company\SalesReport::class,
            \App\Reports\Company\ClearingEntitiesReport::class,
            \App\Reports\Company\ClearingLocationsReport::class,
            \App\Reports\Company\LiabilityReport::class,
            \App\Reports\Company\DocumentsReport::class,
            \App\Reports\Company\LoyaltyReport::class,
            \App\Reports\Company\GamificationReport::class,
            \App\Reports\Company\AuditReport::class,
            \App\Reports\Company\ReviewsReport::class,
            // Location manager (also visible to admins)
            \App\Reports\Location\ShiftCashReport::class,
            \App\Reports\Location\RedemptionsReport::class,
            \App\Reports\Location\LocationBalanceReport::class,
            \App\Reports\Location\StaffActivityReport::class,
            \App\Reports\Location\LocationLoyaltyReport::class,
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
