<?php

namespace App\Services\Billing;

use App\Enums\Module;
use App\Models\BillingPeriod;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\ModulePrice;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Price = base fee (plan, or sum of module prices for a custom package) + users component (per active user or
 * tiers) + add-ons - discount. Configurable by the SuperAdmin; individual overrides in Company::pricing.
 * "Active users" = customers of the company with any activity in the last 30 days.
 */
final class PricingCalculator
{
    public function activeUsers(Company $company, ?CarbonInterface $at = null): int
    {
        $at ??= now();

        return (int) DB::table('customer_events')->where('company_id', $company->id)
            ->whereNotNull('user_id')
            ->whereBetween('occurred_at', [$at->copy()->subDays(30), $at])
            ->distinct()->count('user_id');
    }

    public function registeredUsers(Company $company): int
    {
        return CompanyMembership::where('company_id', $company->id)->count();
    }

    /** @return array{base_fee:int, active_users:int, users_fee:int, addons_fee:int, discount:int, total:int, lines: array} */
    public function quote(Company $company, ?int $activeUsers = null): array
    {
        $plan = $company->plan;
        $pricing = $company->pricing ?? [];
        $activeUsers ??= $this->activeUsers($company);
        $lines = [];

        if (isset($pricing['base_fee'])) {
            $base = (int) $pricing['base_fee'];
            $lines[] = ['Opłata podstawowa (indywidualna)', $base];
        } elseif ($plan && ! $plan->is_custom) {
            $base = (int) $plan->base_fee;
            $lines[] = ['Pakiet '.$plan->name, $base];
        } else {
            $prices = ModulePrice::pluck('base_fee', 'module');
            $base = 0;
            foreach ($company->entitled_modules ?? [] as $module) {
                if (in_array($module, Module::standard(), true)) {
                    continue; // Reviews + Analytics are included at no cost
                }
                $fee = (int) ($prices[$module] ?? 0);
                $base += $fee;
                $lines[] = ['Moduł '.(Module::tryFrom($module)?->label() ?? $module), $fee];
            }
            $base += (int) ($plan?->base_fee ?? 0);
        }

        $usersFee = $this->usersFee($plan?->user_tiers, (int) ($pricing['per_user_fee'] ?? $plan?->per_user_fee ?? 0), (int) ($plan?->included_users ?? 0), $activeUsers);
        $lines[] = ['Aktywni użytkownicy: '.$activeUsers, $usersFee];

        $addons = 0;
        foreach ($company->addons as $addon) {
            $fee = (int) ($addon->pivot->monthly_fee ?? $addon->monthly_fee);
            $addons += $fee;
            $lines[] = ['Dodatek: '.$addon->name, $fee];
        }
        $subtotal = $base + $usersFee + $addons;
        $discount = intdiv($subtotal * (int) ($pricing['discount_percent'] ?? 0), 100);
        if ($discount) {
            $lines[] = ['Rabat '.$pricing['discount_percent'].'%', -$discount];
        }

        return [
            'base_fee' => $base, 'active_users' => $activeUsers, 'users_fee' => $usersFee, 'addons_fee' => $addons,
            'discount' => $discount, 'total' => $subtotal - $discount, 'lines' => $lines,
        ];
    }

    /** Tiers: [{up_to: 500, fee: 0}, {up_to: 2000, fee: 10}, {up_to: null, fee: 5}] = grosze per user in each band. */
    public function usersFee(?array $tiers, int $perUser, int $included, int $users): int
    {
        if ($tiers) {
            $fee = 0;
            $prev = 0;
            foreach ($tiers as $t) {
                $cap = $t['up_to'] === null ? PHP_INT_MAX : (int) $t['up_to'];
                $inBand = max(0, min($users, $cap) - $prev);
                $fee += $inBand * (int) $t['fee'];
                $prev = $cap;
                if ($users <= $cap) {
                    break;
                }
            }

            return $fee;
        }

        return max(0, $users - $included) * $perUser;
    }

    /** Monthly billing run (SuperAdmin or scheduler on the 1st): one BillingPeriod per operational company. */
    public function generatePeriod(string $period): int
    {
        $n = 0;
        foreach (Company::whereIn('status', ['ACTIVE', 'TRIAL'])->with('plan', 'addons')->get() as $company) {
            if ($company->status === 'TRIAL' && $company->trial_ends_at?->isFuture()) {
                continue;
            }
            $q = $this->quote($company);
            BillingPeriod::updateOrCreate(['company_id' => $company->id, 'period' => $period], [
                'base_fee' => $q['base_fee'], 'active_users' => $q['active_users'], 'users_fee' => $q['users_fee'],
                'addons_fee' => $q['addons_fee'], 'discount' => $q['discount'], 'total' => $q['total'], 'breakdown' => $q['lines'],
            ]);
            $n++;
        }

        return $n;
    }
}
