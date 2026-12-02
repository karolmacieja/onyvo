<?php

namespace App\Services\Vouchers;

use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Location;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Two-level clearing over REDEEM (net of VOID) ledger rows.
 *  Level 1 (legal entities / NIP): issuer received the money, redeemer served the guest -> issuer owes redeemer.
 *          Net compensation per pair = basis for monthly debit notes and transfers.
 *  Level 2 (locations, management P&L / food cost): the same between locations incl. the virtual online shop,
 *          also inside one legal entity.
 * PROMO and LEGACY are reported in separate columns and never mixed with money flows.
 */
final class ClearingService
{
    /**
     * @return array{rows: array<int, array>, net: array<int, array>}
     */
    public function legalEntityMatrix(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->aggregate($company, $from, $to, 'issuing_legal_entity_id', 'redeeming_legal_entity_id');
        $names = LegalEntity::forCompany($company)->get()->keyBy('id');
        foreach ($rows as &$r) {
            $r['issuer'] = $names[$r['issuer_id']]->name ?? '—';
            $r['issuer_nip'] = $names[$r['issuer_id']]->nip ?? '';
            $r['redeemer'] = $names[$r['redeemer_id']]->name ?? '—';
            $r['redeemer_nip'] = $names[$r['redeemer_id']]->nip ?? '';
        }
        unset($r);

        // Net compensation between each pair of different NIPs (only cash vouchers, legacy included).
        $pairs = [];
        foreach ($rows as $r) {
            if ($r['issuer_id'] === $r['redeemer_id'] || ! $r['issuer_id'] || ! $r['redeemer_id']) {
                continue;
            }
            $a = min($r['issuer_id'], $r['redeemer_id']);
            $b = max($r['issuer_id'], $r['redeemer_id']);
            $key = $a.'-'.$b;
            $pairs[$key] ??= ['a' => $a, 'b' => $b, 'a_owes_b' => 0];
            $value = $r['value'] + $r['legacy_value'];
            // issuer owes redeemer
            $pairs[$key]['a_owes_b'] += $r['issuer_id'] === $a ? $value : -$value;
        }
        $net = [];
        foreach ($pairs as $p) {
            if ($p['a_owes_b'] === 0) {
                continue;
            }
            [$payer, $payee, $amount] = $p['a_owes_b'] > 0 ? [$p['a'], $p['b'], $p['a_owes_b']] : [$p['b'], $p['a'], -$p['a_owes_b']];
            $net[] = [
                'payer_id' => $payer, 'payer' => $names[$payer]->name ?? '—', 'payer_nip' => $names[$payer]->nip ?? '',
                'payee_id' => $payee, 'payee' => $names[$payee]->name ?? '—', 'payee_nip' => $names[$payee]->nip ?? '',
                'amount' => $amount,
            ];
        }

        return ['rows' => $rows, 'net' => $net];
    }

    /** @return array<int, array> */
    public function locationMatrix(Company $company, CarbonInterface $from, CarbonInterface $to, ?array $locationScope = null): array
    {
        $rows = $this->aggregate($company, $from, $to, 'issuing_location_id', 'redeeming_location_id', $locationScope);
        $names = Location::forCompany($company)->get()->keyBy('id');
        foreach ($rows as &$r) {
            $r['issuer'] = $names[$r['issuer_id']]->name ?? '—';
            $r['redeemer'] = $names[$r['redeemer_id']]->name ?? '—';
        }

        return $rows;
    }

    /** Location balance: sold here & redeemed elsewhere vs sold elsewhere & redeemed here. */
    public function locationBalance(Company $company, Location $location, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->aggregate($company, $from, $to, 'issuing_location_id', 'redeeming_location_id');
        $soldHereRedeemedElsewhere = 0;
        $soldElsewhereRedeemedHere = 0;
        $soldHereRedeemedHere = 0;
        foreach ($rows as $r) {
            $v = $r['value'] + $r['legacy_value'];
            if ($r['issuer_id'] === $location->id && $r['redeemer_id'] === $location->id) {
                $soldHereRedeemedHere += $v;
            } elseif ($r['issuer_id'] === $location->id) {
                $soldHereRedeemedElsewhere += $v;
            } elseif ($r['redeemer_id'] === $location->id) {
                $soldElsewhereRedeemedHere += $v;
            }
        }

        return [
            'sold_here_redeemed_here' => $soldHereRedeemedHere,
            'sold_here_redeemed_elsewhere' => $soldHereRedeemedElsewhere,
            'sold_elsewhere_redeemed_here' => $soldElsewhereRedeemedHere,
            'net_receivable' => $soldElsewhereRedeemedHere - $soldHereRedeemedElsewhere,
        ];
    }

    private function aggregate(Company $company, CarbonInterface $from, CarbonInterface $to, string $issuerCol, string $redeemerCol, ?array $locationScope = null): array
    {
        $q = DB::table('voucher_transactions')
            ->where('company_id', $company->id)
            ->whereIn('type', ['REDEEM', 'VOID'])
            ->whereNotNull('redeeming_location_id')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy($issuerCol, $redeemerCol)
            ->selectRaw("{$issuerCol} as issuer_id, {$redeemerCol} as redeemer_id")
            ->selectRaw('SUM(CASE WHEN is_promo = 0 AND is_legacy = 0 THEN -amount ELSE 0 END) as value')
            ->selectRaw('SUM(CASE WHEN is_legacy = 1 AND is_promo = 0 THEN -amount ELSE 0 END) as legacy_value')
            ->selectRaw('SUM(CASE WHEN is_promo = 1 THEN -amount ELSE 0 END) as promo_value')
            ->selectRaw("SUM(CASE WHEN type = 'REDEEM' THEN 1 ELSE 0 END) - SUM(CASE WHEN type = 'VOID' THEN 1 ELSE 0 END) as redemptions");
        if ($locationScope !== null) {
            $q->where(fn ($w) => $w->whereIn('issuing_location_id', $locationScope)->orWhereIn('redeeming_location_id', $locationScope));
        }

        return $q->get()->map(fn ($r) => [
            'issuer_id' => $r->issuer_id ? (int) $r->issuer_id : null,
            'redeemer_id' => (int) $r->redeemer_id,
            'value' => (int) $r->value,
            'legacy_value' => (int) $r->legacy_value,
            'promo_value' => (int) $r->promo_value,
            'redemptions' => (int) $r->redemptions,
        ])->filter(fn ($r) => $r['value'] || $r['legacy_value'] || $r['promo_value'] || $r['redemptions'])->values()->all();
    }
}
