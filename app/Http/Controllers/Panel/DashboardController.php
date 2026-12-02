<?php

namespace App\Http\Controllers\Panel;

use App\Models\FeedbackMessage;
use App\Models\RatingSnapshot;
use App\Services\Billing\KpiService;
use Illuminate\Support\Facades\DB;

class DashboardController extends PanelController
{
    public function __invoke()
    {
        $company = $this->company();
        $scope = $this->user()->locationScope();
        $today = now()->startOfDay();
        $tx = fn () => DB::table('voucher_transactions')->where('company_id', $company->id)
            ->when($scope !== null, fn ($q) => $q->whereIn('location_id', $scope));

        $stats = [
            'sold_today' => (int) $tx()->where('type', 'ISSUE')->where('created_at', '>=', $today)->sum('paid_amount'),
            'redeemed_today' => -(int) $tx()->whereIn('type', ['REDEEM', 'VOID'])->where('created_at', '>=', $today)->sum('amount'),
            'sold_month' => (int) $tx()->where('type', 'ISSUE')->where('created_at', '>=', now()->startOfMonth())->sum('paid_amount'),
            'liability' => (int) DB::table('vouchers')->where('company_id', $company->id)->whereIn('status', ['ACTIVE', 'PARTIALLY_USED'])->sum('balance'),
            'members' => DB::table('company_memberships')->where('company_id', $company->id)->count(),
            'scans_today' => DB::table('loyalty_transactions')->where('company_id', $company->id)->where('type', 'EARN')->where('created_at', '>=', $today)
                ->when($scope !== null, fn ($q) => $q->whereIn('location_id', $scope))->count(),
        ];
        $kpi = app(KpiService::class)->all($company);
        $recent = DB::table('voucher_transactions as t')->join('vouchers as v', 'v.id', '=', 't.voucher_id')->leftJoin('locations as l', 'l.id', '=', 't.location_id')
            ->where('t.company_id', $company->id)->when($scope !== null, fn ($q) => $q->whereIn('t.location_id', $scope))
            ->orderByDesc('t.id')->limit(12)->get(['t.created_at', 't.type', 't.amount', 'v.code', 'v.id as voucher_id', 'l.name as location']);
        $ratings = RatingSnapshot::query()->whereIn('location_id', $this->locations()->pluck('id'))->where('taken_on', '>=', now()->subDays(7))
            ->orderByDesc('taken_on')->get()->unique('location_id');
        $unread = FeedbackMessage::forCompany($company)->whereNull('read_at')->count();

        return view('panel.dashboard', compact('stats', 'kpi', 'recent', 'ratings', 'unread'));
    }
}
