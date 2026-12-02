<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\Location;
use App\Models\ReceiptCorrection;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Audit;
use App\Services\Customers\EventHistory;
use App\Services\Loyalty\MissionEngine;
use App\Services\OperationContext;
use App\Services\Reviews\ReviewService;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Redemption at the table / counter. Step 1: preview (balance, restrictions, fiscal banner).
 * Step 2: redeem with amount and the mandatory POS receipt number. Corrections: VOID (waiter 15 min,
 * manager any time with PIN) and receipt number correction (manager PIN, audited, balance untouched).
 */
final class VoucherRedeemer
{
    public function __construct(private readonly VoucherLedger $ledger) {}

    public function find(Company $company, string $code): Voucher
    {
        $voucher = Voucher::forCompany($company)->where('code_normalized', Voucher::normalizeCode($code))->first();
        if (! $voucher) {
            throw DomainException::make('voucher.not_found', 'Nie znaleziono vouchera o tym kodzie w tej sieci.', 404);
        }

        return $voucher;
    }

    /** Step 1: read-only view for the scanner. */
    public function preview(Company $company, Location $location, string $code): array
    {
        $voucher = $this->find($company, $code);
        $this->expireIfDue($company, $voucher);
        $problems = $this->problems($voucher, $location);

        return [
            'voucher' => $voucher,
            'redeemable' => $problems === [],
            'problems' => $problems,
            'banner' => FiscalHints::forRedemption($voucher, $company),
            'requires_scope_confirmation' => $this->requiresScopeConfirmation($voucher),
            'single_use' => $voucher->usage_mode === 'SINGLE',
            'allowed_locations' => $voucher->location_scope === 'SELECTED_LOCATIONS'
                ? $voucher->locations()->pluck('name')->all() : null,
        ];
    }

    /**
     * Step 2.
     *
     * @param  array{code:string, amount?:?int, bill_total?:?int, pos_receipt_number:string,
     *               scope_confirmed?:bool, idempotency_key:string}  $data
     */
    public function redeem(OperationContext $ctx, array $data): VoucherTransaction
    {
        $location = $ctx->location ?? throw DomainException::make('location.required', 'Brak kontekstu lokalu.');
        $receipt = ReceiptValidator::assertValid($location, $data['pos_receipt_number'] ?? null);
        $voucher = $this->find($ctx->company, $data['code']);
        $this->expireIfDue($ctx->company, $voucher);
        $billTotal = isset($data['bill_total']) && $data['bill_total'] !== null ? (int) $data['bill_total'] : null;

        $tx = $this->ledger->record($ctx, $voucher->id, TxType::Redeem, $data['idempotency_key'], function (Voucher $v) use ($location, $data, $billTotal, $receipt) {
            if ($problems = $this->problems($v, $location)) {
                throw DomainException::make('voucher.not_redeemable', implode(' ', $problems));
            }
            if ($this->requiresScopeConfirmation($v) && empty($data['scope_confirmed'])) {
                throw DomainException::make('voucher.scope_unconfirmed', 'Potwierdź zgodność pozycji na rachunku z zakresem bonu.');
            }
            // Single-use vouchers are always consumed in full (no change is given).
            $amount = $v->usage_mode === 'SINGLE' ? (int) $v->balance : (int) ($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw DomainException::make('voucher.amount_required', 'Podaj kwotę do pobrania z vouchera.');
            }
            if ($amount > $v->balance) {
                throw DomainException::make('voucher.insufficient_balance', 'Kwota przekracza saldo vouchera ('.Money::format((int) $v->balance).').');
            }
            // A multi-use voucher never pays more than the bill: the rest stays on its balance.
            if ($v->usage_mode !== 'SINGLE' && $billTotal !== null && $amount > $billTotal) {
                throw DomainException::make('voucher.amount_exceeds_bill', 'Kwota z vouchera nie może być wyższa niż rachunek ('.Money::format($billTotal).'). Reszta zostanie na voucherze.');
            }
            $calc = FiscalHints::calculate($v->tax_mode, $amount, $billTotal, $v->usage_mode === 'SINGLE');

            return [
                'amount' => -$amount,
                'clearing_value' => $v->tax_mode === TaxMode::Promo ? 0 : $amount,
                'pos_receipt_number' => $receipt,
                'bill_total' => $billTotal,
                'surcharge' => $calc['surcharge'],
                'service_amount' => $calc['service'],
                'fiscal_amount' => $calc['fiscal_amount'],
                'scope_confirmed' => (bool) ($data['scope_confirmed'] ?? false),
            ];
        });

        if (! $tx->getAttribute('replayed')) {
            $this->afterRedeem($ctx, $location, $voucher, $tx, $receipt);
        }

        return $tx;
    }

    /**
     * One bill paid with several vouchers (scanned in this order). Vouchers are used one after another until the bill
     * is covered: a single-use voucher always in full (its rest above the bill becomes a service line), a multi-use one
     * only as much as is still due. All of them succeed or none does. Bill totals (top-up, service, amount to fiscalise)
     * are stored on the group's last transaction, so reports never count them twice.
     *
     * @param  array{codes: list<string>, bill_total: int, pos_receipt_number: string, scope_confirmed?: bool, idempotency_key: string}  $data
     * @return list<VoucherTransaction>
     */
    public function redeemMany(OperationContext $ctx, array $data): array
    {
        $location = $ctx->location ?? throw DomainException::make('location.required', 'Brak kontekstu lokalu.');
        $receipt = ReceiptValidator::assertValid($location, $data['pos_receipt_number'] ?? null);
        $bill = (int) ($data['bill_total'] ?? 0);
        if ($bill <= 0) {
            throw DomainException::make('bill.required', 'Podaj kwotę całego rachunku.');
        }
        $codes = array_values(array_unique(array_map(fn ($c) => Voucher::normalizeCode((string) $c), $data['codes'] ?? [])));
        if (count($codes) < 1 || count($codes) > 20) {
            throw DomainException::make('bill.vouchers', 'Dodaj od 1 do 20 voucherów do rachunku.');
        }
        $key = (string) $data['idempotency_key'];
        // Replay of a bill that already went through (e.g. a retried request): return its rows unchanged.
        $first = VoucherTransaction::forCompany($ctx->company)->where('idempotency_key', $key.'#0')->first();
        if ($first) {
            return $this->groupOf($first)->each(fn ($tx) => $tx->setAttribute('replayed', true))->all();
        }
        $vouchers = [];
        foreach ($codes as $code) {
            $v = $this->find($ctx->company, $code);
            $this->expireIfDue($ctx->company, $v);
            $vouchers[] = $v;
        }
        $group = (string) Str::uuid();

        $txs = DB::transaction(function () use ($ctx, $location, $vouchers, $bill, $receipt, $data, $group, $key) {
            // Lock in id order (no deadlocks with other bills), allocate in scan order.
            $locked = Voucher::forCompany($ctx->company)->whereIn('id', array_map(fn ($v) => $v->id, $vouchers))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $remaining = $bill;
            $plan = [];
            foreach ($vouchers as $v) {
                $v = $locked[$v->id];
                if ($problems = $this->problems($v, $location)) {
                    throw DomainException::make('voucher.not_redeemable', $v->code.': '.implode(' ', $problems));
                }
                if ($this->requiresScopeConfirmation($v) && empty($data['scope_confirmed'])) {
                    throw DomainException::make('voucher.scope_unconfirmed', 'Potwierdź zgodność pozycji na rachunku z zakresem bonów.');
                }
                if ($remaining <= 0) {
                    throw DomainException::make('bill.covered', 'Rachunek jest już pokryty wcześniejszymi voucherami. Usuń voucher '.$v->code.'.');
                }
                $single = $v->usage_mode === 'SINGLE';
                $amount = $single ? (int) $v->balance : min((int) $v->balance, $remaining);
                if ($amount <= 0) {
                    throw DomainException::make('voucher.insufficient_balance', 'Voucher '.$v->code.' ma zerowe saldo.');
                }
                $remaining -= $amount;
                $plan[] = ['voucher' => $v, 'amount' => $amount, 'single' => $single];
            }
            $calc = FiscalHints::settle(array_map(fn ($p) => ['mode' => $p['voucher']->tax_mode, 'amount' => $p['amount'], 'single' => $p['single']], $plan), $bill);

            $txs = [];
            foreach ($plan as $i => $p) {
                $last = $i === count($plan) - 1;
                $txs[] = $this->ledger->record($ctx, $p['voucher']->id, TxType::Redeem, $key.'#'.$i, fn (Voucher $v) => [
                    'amount' => -$p['amount'],
                    'clearing_value' => $v->tax_mode === TaxMode::Promo ? 0 : $p['amount'],
                    'pos_receipt_number' => $receipt,
                    'bill_total' => $bill,
                    'redemption_group' => $group,
                    'surcharge' => $last ? $calc['surcharge'] : null,
                    'service_amount' => $last ? $calc['service'] : null,
                    'fiscal_amount' => $last ? $calc['fiscal_amount'] : null,
                    'scope_confirmed' => (bool) ($data['scope_confirmed'] ?? false),
                ]);
            }

            return $txs;
        });

        foreach ($txs as $i => $tx) {
            if (! $tx->getAttribute('replayed')) {
                $this->afterRedeem($ctx, $location, $vouchers[$i], $tx, $receipt);
            }
        }

        return $txs;
    }

    /** All redemptions paid on the same bill as this one (just this one when it was redeemed alone). */
    public function groupOf(VoucherTransaction $tx): Collection
    {
        return $tx->redemption_group
            ? VoucherTransaction::where('company_id', $tx->company_id)->where('redemption_group', $tx->redemption_group)->where('type', TxType::Redeem->value)->orderBy('id')->with('voucher')->get()
            : collect([$tx]);
    }

    private function afterRedeem(OperationContext $ctx, Location $location, Voucher $voucher, VoucherTransaction $tx, string $receipt): void
    {
        $voucher->refresh();
        Audit::log($ctx, 'voucher.redeemed', $tx, data: ['amount' => -$tx->amount, 'receipt' => $receipt, 'service' => $tx->service_amount, 'group' => $tx->redemption_group]);
        EventHistory::record($ctx->company, $voucher->owner_user_id, 'VOUCHER_REDEEMED', $location, $voucher, -$tx->amount);
        if ($voucher->owner_user_id) {
            app(MissionEngine::class)->onVoucherRedeemed($ctx->company, $voucher->owner_user_id, $location);
            app(ReviewService::class)->scheduleAfterVisit($ctx, $voucher->owner_user_id, 'VOUCHER_REDEEM');
        }
    }

    /**
     * Storno of a redemption: puts the money back on the voucher. A redemption paid together with other vouchers on
     * one bill is cancelled together with them (one bill, one storno); the returned row is the one asked for.
     */
    public function void(OperationContext $ctx, int $transactionId, string $reason, string $idempotencyKey): VoucherTransaction
    {
        $original = VoucherTransaction::forCompany($ctx->company)->whereKey($transactionId)->first();
        if (! $original || $original->type !== TxType::Redeem) {
            throw DomainException::make('void.invalid', 'Storno dotyczy wyłącznie realizacji.', 404);
        }
        if ($original->redemption_group) {
            return DB::transaction(function () use ($ctx, $original, $reason) {
                $result = null;
                foreach ($this->groupOf($original) as $member) {
                    $tx = $this->voidOne($ctx, $member, $reason, 'void:'.$member->id);
                    if ($member->id === $original->id) {
                        $result = $tx;
                    }
                }

                return $result;
            });
        }

        return $this->voidOne($ctx, $original, $reason, $idempotencyKey);
    }

    private function voidOne(OperationContext $ctx, VoucherTransaction $original, string $reason, string $idempotencyKey): VoucherTransaction
    {
        if ($ctx->location && ! $ctx->panelUser && $original->location_id !== $ctx->location->id) {
            throw DomainException::make('void.other_location', 'Storno możliwe tylko w lokalu, w którym dokonano realizacji.', 403);
        }
        if (trim($reason) === '') {
            throw DomainException::make('void.reason_required', 'Podaj powód storna.');
        }
        $waiterWindow = (int) config('ovyly.vouchers.waiter_void_minutes', 15);
        $isPromo = $original->is_promo;
        if (! $ctx->isManager()) {
            if ($isPromo) {
                throw DomainException::make('auth.manager_required', 'Storno bonu konkursowego wymaga PIN-u managera.', 403);
            }
            if ($original->created_at->lt(now()->subMinutes($waiterWindow))) {
                throw DomainException::make('auth.manager_required', "Minęło {$waiterWindow} minut od realizacji — storno wymaga PIN-u managera.", 403);
            }
        }

        $tx = $this->ledger->record($ctx, $original->voucher_id, TxType::Void, $idempotencyKey, function (Voucher $v) use ($original, $reason) {
            if (VoucherTransaction::where('related_transaction_id', $original->id)->where('type', TxType::Void->value)->exists()) {
                throw DomainException::make('void.already', 'Ta realizacja została już anulowana.');
            }
            if (in_array($v->status, [VoucherStatus::Cancelled], true)) {
                throw DomainException::make('void.cancelled', 'Voucher jest anulowany.');
            }

            return [
                'amount' => -$original->amount,
                'clearing_value' => -$original->clearing_value,
                'related_transaction_id' => $original->id,
                'pos_receipt_number' => $original->currentReceiptNumber(),
                // Storno is booked against the same redeeming location as the original.
                'redeeming_location_id' => $original->redeeming_location_id,
                'redeeming_legal_entity_id' => $original->redeeming_legal_entity_id,
                'note' => mb_substr($reason, 0, 250),
            ];
        });
        if (! $tx->getAttribute('replayed')) {
            Audit::log($ctx, 'voucher.voided', $tx, $reason, ['original_transaction_id' => $original->id, 'amount' => $tx->amount]);
        }

        return $tx;
    }

    /** Manager fixes a typo in the POS receipt number; the ledger row stays untouched. */
    public function correctReceipt(OperationContext $ctx, int $transactionId, string $newNumber, string $reason): ReceiptCorrection
    {
        if (! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Korekta numeru rachunku wymaga PIN-u managera.', 403);
        }
        $tx = VoucherTransaction::forCompany($ctx->company)->whereKey($transactionId)->with('corrections')->firstOrFail();
        $location = $tx->location ?? $ctx->location;
        $new = ReceiptValidator::assertValid($location, $newNumber);
        if (trim($reason) === '') {
            throw DomainException::make('correction.reason_required', 'Podaj powód korekty.');
        }
        $c = ReceiptCorrection::create([
            'company_id' => $ctx->company->id,
            'voucher_transaction_id' => $tx->id,
            'old_number' => $tx->currentReceiptNumber(),
            'new_number' => $new,
            'reason' => $reason,
            'staff_member_id' => $ctx->authorizedBy?->staff_member_id ?? $ctx->staff?->id,
            'panel_user_id' => $ctx->panelUser?->id,
        ]);
        Audit::log($ctx, 'voucher.receipt_corrected', $tx, $reason, ['old' => $c->old_number, 'new' => $new]);

        return $c;
    }

    /** Moves a past-due voucher to EXPIRED (also run nightly by the scheduler). */
    public function expireIfDue(Company $company, Voucher $voucher): void
    {
        if ($voucher->status->isRedeemable() && $voucher->isExpired()) {
            app(VoucherLifecycle::class)->expire($company, $voucher);
            $voucher->refresh();
        }
    }

    /** @return string[] human readable reasons why the voucher can't be redeemed here */
    public function problems(Voucher $voucher, Location $location): array
    {
        $p = [];
        if ($voucher->status === VoucherStatus::Generated) {
            $p[] = 'Blankiet nie został aktywowany przy sprzedaży — nie można go zrealizować.';
        } elseif (! $voucher->status->isRedeemable()) {
            $p[] = 'Voucher ma status: '.$voucher->status->label().'.';
        }
        if ($voucher->isExpired() && $voucher->status !== VoucherStatus::Generated) {
            $p[] = 'Voucher stracił ważność '.$voucher->expires_at->format('d.m.Y').'.';
        }
        if ($voucher->visible_from && $voucher->visible_from->isFuture()) {
            $p[] = 'Voucher jest aktywny od '.$voucher->visible_from->format('d.m.Y H:i').'.';
        }
        if (! $voucher->isValidAt($location)) {
            $p[] = 'Voucher nie jest ważny w tym lokalu.';
        }
        if ($location->is_virtual) {
            $p[] = 'Realizacja możliwa tylko w lokalu fizycznym.';
        }

        return $p;
    }

    private function requiresScopeConfirmation(Voucher $voucher): bool
    {
        return $voucher->type === VoucherType::ItemPackage
            || $voucher->type === VoucherType::MonetaryRestricted
            || $voucher->tax_mode === TaxMode::Promo;
    }
}
