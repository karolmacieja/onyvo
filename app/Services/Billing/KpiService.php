<?php

namespace App\Services\Billing;

use App\Models\Company;
use App\Models\PlatformCost;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The 8 ORYVO success metrics: active companies, active customers, repeat rate, voucher redemption,
 * booking conversion, MRR, churn and CAC. Scoped to one company when $company is given (ORYVO Business).
 */
final class KpiService
{
    public function __construct(private readonly PricingCalculator $pricing) {}

    public function all(?Company $company = null, ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $from = $at->copy()->subDays(30);

        return [
            'active_companies' => $company ? null : $this->activeCompanies(),
            'active_customers' => $this->activeCustomers($company, $from, $at),
            'repeat_rate' => $this->repeatRate($company, $from, $at),
            'voucher_redemption' => $this->voucherRedemption($company),
            'booking_conversion' => $this->bookingConversion($company, $from, $at),
            'mrr' => $company ? $this->pricing->quote($company)['total'] : $this->mrr(),
            'churn' => $company ? null : $this->churn($at),
            'cac' => $company ? null : $this->cac($at),
        ];
    }

    public function activeCompanies(): int
    {
        return Company::whereIn('status', ['ACTIVE', 'TRIAL'])->count();
    }

    public function activeCustomers(?Company $company, CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) DB::table('customer_events')->whereNotNull('user_id')
            ->when($company, fn ($q) => $q->where('company_id', $company->id))
            ->whereBetween('occurred_at', [$from, $to])->distinct()->count('user_id');
    }

    /** % of customers active in the period with at least 2 visits/transactions. */
    public function repeatRate(?Company $company, CarbonInterface $from, CarbonInterface $to): ?float
    {
        $rows = DB::table('customer_events')->whereNotNull('user_id')
            ->when($company, fn ($q) => $q->where('company_id', $company->id))
            ->whereIn('type', ['LOYALTY_EARNED', 'VOUCHER_REDEEMED', 'VOUCHER_PURCHASED', 'BOOKING_COMPLETED', 'VISIT'])
            ->whereBetween('occurred_at', [$from, $to])
            ->groupBy('user_id', 'company_id')->selectRaw('COUNT(*) as n')->pluck('n');
        if ($rows->isEmpty()) {
            return null;
        }

        return round($rows->filter(fn ($n) => $n >= 2)->count() / $rows->count() * 100, 1);
    }

    /** Redeemed value / issued value (cash vouchers, lifetime), in %. */
    public function voucherRedemption(?Company $company): ?float
    {
        $q = DB::table('voucher_transactions')->when($company, fn ($q) => $q->where('company_id', $company->id));
        $issued = (int) (clone $q)->whereIn('type', ['ISSUE', 'MIGRATE_IMPORT'])->sum('amount');
        $redeemed = -(int) (clone $q)->whereIn('type', ['REDEEM', 'VOID'])->sum('amount');

        return $issued > 0 ? round($redeemed / $issued * 100, 1) : null;
    }

    public function bookingConversion(?Company $company, CarbonInterface $from, CarbonInterface $to): ?float
    {
        $q = DB::table('bookings')->when($company, fn ($q) => $q->where('company_id', $company->id))->whereBetween('starts_at', [$from, $to]);
        $all = (clone $q)->count();
        $done = (clone $q)->whereIn('status', ['COMPLETED', 'CONFIRMED'])->count();

        return $all ? round($done / $all * 100, 1) : null;
    }

    public function mrr(): int
    {
        $sum = 0;
        foreach (Company::whereIn('status', ['ACTIVE'])->with('plan', 'addons')->get() as $c) {
            $sum += $this->pricing->quote($c)['total'];
        }

        return $sum;
    }

    /** Companies cancelled during the last month / companies at its start, in %. */
    public function churn(CarbonInterface $at): ?float
    {
        $start = $at->copy()->startOfMonth();
        $base = Company::where('created_at', '<', $start)->where(fn ($q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>=', $start))->count();
        $lost = Company::whereBetween('cancelled_at', [$start, $at])->count();

        return $base ? round($lost / $base * 100, 2) : null;
    }

    /** (marketing + sales spend of the month) / new companies in the month. */
    public function cac(CarbonInterface $at): ?int
    {
        $cost = PlatformCost::where('period', $at->format('Y-m'))->first();
        $new = Company::whereBetween('created_at', [$at->copy()->startOfMonth(), $at])->count();
        if (! $cost || ! $new) {
            return null;
        }

        return intdiv((int) $cost->marketing_spend + (int) $cost->sales_spend, $new);
    }
}
