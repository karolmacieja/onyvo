<?php

namespace App\Reports;

abstract class Report
{
    /** Who may open it: superadmin | admin | manager */
    abstract public static function audience(): string;

    abstract public static function key(): string;

    abstract public static function title(): string;

    abstract public static function category(): string;

    public static function description(): string
    {
        return '';
    }

    /** Required module (feature flag) or null. */
    public static function feature(): ?string
    {
        return null;
    }

    public static function usesLocationFilter(): bool
    {
        return true;
    }

    abstract public function build(ReportContext $ctx): ReportResult;
}
