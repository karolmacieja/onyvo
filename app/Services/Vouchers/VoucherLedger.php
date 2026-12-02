<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\OperationContext;
use App\Services\Wallet\WalletUpdater;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of voucher balances.
 *
 * Every change is a new row in the append-only `voucher_transactions` ledger, written inside a DB transaction
 * that holds `SELECT ... FOR UPDATE` on the voucher row. An idempotency key (unique per company) makes retries
 * from devices safe: replaying a request returns the original transaction instead of charging twice.
 */
final class VoucherLedger
{
    /**
     * @param  Closure(Voucher): array  $build  receives the locked voucher, validates business rules and returns the
     *                                          transaction attributes (must contain 'amount'; may set 'status').
     */
    public function record(OperationContext $ctx, int $voucherId, TxType $type, string $idempotencyKey, Closure $build): VoucherTransaction
    {
        $idempotencyKey = substr($idempotencyKey, 0, 100);

        try {
            return DB::transaction(function () use ($ctx, $voucherId, $type, $idempotencyKey, $build) {
                $existing = $this->existing($ctx->company->id, $idempotencyKey);
                if ($existing) {
                    return $this->replay($existing, $voucherId, $type);
                }

                /** @var Voucher $voucher */
                $voucher = Voucher::query()->whereKey($voucherId)->where('company_id', $ctx->company->id)->lockForUpdate()->firstOrFail();

                $attrs = $build($voucher);
                $amount = (int) $attrs['amount'];
                $newBalance = (int) $voucher->balance + $amount;
                if ($newBalance < 0) {
                    throw DomainException::make('voucher.insufficient_balance', 'Niewystarczające saldo vouchera.');
                }
                $status = $attrs['status'] ?? $this->deriveStatus($voucher, $type, $newBalance);
                unset($attrs['status']);

                $redeemingLocation = in_array($type, [TxType::Redeem, TxType::Void], true) ? $ctx->location : null;

                $tx = VoucherTransaction::create(array_merge([
                    'company_id' => $voucher->company_id,
                    'voucher_id' => $voucher->id,
                    'type' => $type,
                    'balance_after' => $newBalance,
                    'tax_mode' => $voucher->tax_mode->value,
                    'channel' => $voucher->channel,
                    'is_legacy' => $voucher->is_legacy,
                    'is_promo' => $voucher->tax_mode === TaxMode::Promo,
                    'idempotency_key' => $idempotencyKey,
                    'location_id' => $ctx->location?->id,
                    'legal_entity_id' => $ctx->location?->legal_entity_id,
                    'issuing_location_id' => $voucher->issuing_location_id,
                    'issuing_legal_entity_id' => $voucher->issuing_legal_entity_id,
                    'redeeming_location_id' => $redeemingLocation?->id,
                    'redeeming_legal_entity_id' => $redeemingLocation?->legal_entity_id,
                    'device_id' => $ctx->device?->id,
                    'staff_member_id' => $ctx->staff?->id,
                    'panel_user_id' => $ctx->panelUser?->id,
                    'shift_id' => $ctx->shift?->id,
                ], $attrs, ['amount' => $amount]));

                $voucher->balance = $newBalance;
                $voucher->status = $status;
                if ($type === TxType::Issue || $type === TxType::MigrateImport) {
                    $voucher->activated_at ??= now();
                }
                $voucher->save();
                app(WalletUpdater::class)->touch('voucher', $voucher->id);

                return $tx;
            });
        } catch (QueryException $e) {
            // Two concurrent requests with the same key: the loser hits the unique index -> replay the winner.
            if ($this->isDuplicateKey($e) && ($existing = $this->existing($ctx->company->id, $idempotencyKey))) {
                return $this->replay($existing, $voucherId, $type);
            }
            throw $e;
        }
    }

    public function deriveStatus(Voucher $voucher, TxType $type, int $newBalance): VoucherStatus
    {
        return match ($type) {
            TxType::Refund => VoucherStatus::Cancelled,
            TxType::Expire => VoucherStatus::Expired,
            default => $newBalance === 0
                ? VoucherStatus::Redeemed
                : ($newBalance >= (int) $voucher->initial_value ? VoucherStatus::Active : VoucherStatus::PartiallyUsed),
        };
    }

    private function existing(int $companyId, string $key): ?VoucherTransaction
    {
        return VoucherTransaction::query()->where('company_id', $companyId)->where('idempotency_key', $key)->first();
    }

    private function replay(VoucherTransaction $tx, int $voucherId, TxType $type): VoucherTransaction
    {
        if ($tx->voucher_id !== $voucherId || $tx->type !== $type) {
            throw DomainException::make('idempotency.conflict', 'Klucz idempotencji został już użyty dla innej operacji.', 409);
        }
        $tx->setAttribute('replayed', true);

        return $tx;
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062, 19], true) || str_contains($e->getMessage(), 'UNIQUE');
    }
}
