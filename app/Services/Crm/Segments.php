<?php

namespace App\Services\Crm;

use App\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** OVYLY CRM: RFM segmentation per company (recency, frequency, monetary) on the shared event history. */
final class Segments
{
    public const LABELS = [
        'champions' => 'Najlepsi (Champions)',
        'loyal' => 'Lojalni',
        'promising' => 'Obiecujący (nowi)',
        'at_risk' => 'Zagrożeni odejściem',
        'lost' => 'Utraceni',
        'other' => 'Pozostali',
    ];

    /** @return Collection<int, array{membership_id:int, user_id:int, recency_days:int, frequency:int, monetary:int, segment:string}> */
    public function rfm(Company $company): Collection
    {
        $rows = DB::table('company_memberships as m')->where('m.company_id', $company->id)
            ->leftJoin('customer_events as e', fn ($j) => $j->on('e.user_id', '=', 'm.user_id')->where('e.company_id', '=', $company->id)
                ->whereIn('e.type', ['LOYALTY_EARNED', 'VOUCHER_REDEEMED', 'VOUCHER_PURCHASED', 'BOOKING_COMPLETED', 'VISIT']))
            ->groupBy('m.id', 'm.user_id', 'm.created_at')
            ->selectRaw('m.id as membership_id, m.user_id, m.created_at, MAX(e.occurred_at) as last_at, COUNT(e.id) as frequency, COALESCE(SUM(e.amount),0) as monetary')
            ->get();

        return $rows->map(function ($r) {
            $recency = $r->last_at ? (int) now()->diffInDays($r->last_at, true) : (int) now()->diffInDays($r->created_at, true);
            $f = (int) $r->frequency;
            $segment = match (true) {
                $f >= 6 && $recency <= 30 => 'champions',
                $f >= 3 && $recency <= 60 => 'loyal',
                $f <= 2 && $recency <= 30 => 'promising',
                $f >= 3 && $recency > 60 && $recency <= 180 => 'at_risk',
                $recency > 180 => 'lost',
                default => 'other',
            };

            return ['membership_id' => (int) $r->membership_id, 'user_id' => (int) $r->user_id, 'recency_days' => $recency,
                'frequency' => $f, 'monetary' => (int) $r->monetary, 'segment' => $segment];
        });
    }
}
