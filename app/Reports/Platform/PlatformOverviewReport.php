<?php

namespace App\Reports\Platform;

use App\Models\Company;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use App\Services\Billing\KpiService;
use App\Services\Billing\PricingCalculator;
use App\Services\Tenancy\Features;

class PlatformOverviewReport extends Report
{
    public static function audience(): string
    {
        return 'superadmin';
    }

    public static function key(): string
    {
        return 'platform-overview';
    }

    public static function title(): string
    {
        return 'Przegląd sieci i subskrypcji';
    }

    public static function category(): string
    {
        return 'Biznes i SaaS';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $pricing = app(PricingCalculator::class);
        $rows = [];
        foreach (Company::with('plan', 'addons')->withCount(['locations' => fn ($q) => $q->where('is_virtual', false), 'memberships'])->orderBy('name')->get() as $c) {
            $q = $pricing->quote($c);
            $flags = collect(Features::matrix($c))->filter(fn ($m) => $m['enabled'])->keys()->implode(', ');
            $rows[] = [
                'name' => $c->name, 'status' => $c->status, 'plan' => $c->plan?->name ?? 'Własny', 'modules' => $flags,
                'locations' => $c->locations_count, 'members' => $c->memberships_count, 'active_users' => $q['active_users'],
                'fee' => $q['total'],
            ];
        }
        $kpi = app(KpiService::class)->all();
        $r = (new ReportResult)
            ->summary('Aktywne sieci', $kpi['active_companies'], 'int')
            ->summary('MRR', $kpi['mrr'], 'money')
            ->summary('Churn (mies.)', $kpi['churn'], 'percent')
            ->summary('CAC', $kpi['cac'], 'money');

        return $r->section(null, [
            'name' => ['Sieć', 'text'], 'status' => ['Status', 'text'], 'plan' => ['Pakiet', 'text'], 'modules' => ['Aktywne moduły (Feature Flags)', 'text'],
            'locations' => ['Lokale', 'int'], 'members' => ['Klienci', 'int'], 'active_users' => ['Aktywni (30 dni)', 'int'], 'fee' => ['Opłata mies. netto', 'money'],
        ], $rows, ReportResult::totals($rows, ['locations', 'members', 'active_users', 'fee'], ['name' => 'Razem']));
    }
}
