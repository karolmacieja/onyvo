<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Audit;
use App\Services\Documents\DocumentService;
use App\Services\OperationContext;
use App\Services\Payments\PaymentService;

/** Refunds (14-day consumer withdrawal for untouched online vouchers), nightly expiry (breakage). */
final class VoucherLifecycle
{
    public function __construct(private readonly VoucherLedger $ledger) {}

    public function refund(OperationContext $ctx, Voucher $voucher, string $reason): VoucherTransaction
    {
        if ($voucher->company_id !== $ctx->company->id) {
            abort(404);
        }
        if ($voucher->tax_mode === TaxMode::Promo) {
            throw DomainException::make('refund.promo', 'Bon konkursowy (0 zł) nie podlega zwrotowi.');
        }
        if (! $voucher->status->isRedeemable() || ! $voucher->isUntouched()) {
            throw DomainException::make('refund.used', 'Zwrot możliwy tylko dla niewykorzystanego vouchera (pełne saldo, brak realizacji).');
        }
        $issue = $voucher->transactions()->whereIn('type', ['ISSUE'])->first();
        $days = (int) config('oryvo.vouchers.refund_days', 14);
        if ($voucher->channel === Voucher::CHANNEL_ONLINE && $issue && $issue->created_at->lt(now()->subDays($days)) && ! $ctx->panelUser?->isCompanyAdmin()) {
            throw DomainException::make('refund.too_late', "Minął {$days}-dniowy termin odstąpienia. Zwrot może wykonać administrator sieci.");
        }
        if ($voucher->channel !== Voucher::CHANNEL_ONLINE && ! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Zwrot vouchera sprzedanego w lokalu wymaga managera.', 403);
        }

        // Money goes back first (the gateway may refuse); the ledger entry follows only after it succeeded.
        $alreadyRefunded = VoucherTransaction::where('company_id', $ctx->company->id)->where('idempotency_key', 'refund:'.$voucher->id)->exists();
        if (! $alreadyRefunded && $voucher->channel === Voucher::CHANNEL_ONLINE && $voucher->order_id) {
            app(PaymentService::class)->refundVoucher($voucher, (int) $voucher->paid_amount);
        }
        $tx = $this->ledger->record($ctx, $voucher->id, TxType::Refund, 'refund:'.$voucher->id, fn (Voucher $v) => [
            'amount' => -(int) $v->balance,
            'paid_amount' => -(int) $v->paid_amount,
            'clearing_value' => 0,
            'payment_method' => $issue?->payment_method,
            'note' => mb_substr($reason, 0, 250),
        ]);
        if (! $tx->getAttribute('replayed')) {
            app(DocumentService::class)->forRefund($voucher->fresh(), $tx);
            $voucher->deliveries()->where('status', 'SCHEDULED')->update(['status' => 'CANCELLED']);
            Audit::log($ctx, 'voucher.refunded', $voucher, $reason, ['amount' => $voucher->paid_amount]);
        }

        return $tx;
    }

    /** Cancel an unsold printed blank (e.g. damaged / stolen print). No ledger entry: it never had value. */
    public function cancelBlank(OperationContext $ctx, Voucher $voucher, string $reason): void
    {
        if ($voucher->company_id !== $ctx->company->id || $voucher->status !== VoucherStatus::Generated) {
            throw DomainException::make('blank.invalid', 'Anulować można tylko nieaktywny blankiet.');
        }
        $voucher->status = VoucherStatus::Cancelled;
        $voucher->save();
        Audit::log($ctx, 'voucher.blank_cancelled', $voucher, $reason);
    }

    public function expire(Company $company, Voucher $voucher): ?VoucherTransaction
    {
        $ctx = OperationContext::system($company);

        return $this->ledger->record($ctx, $voucher->id, TxType::Expire, 'expire:'.$voucher->id, function (Voucher $v) {
            if (! $v->status->isRedeemable() || ! $v->isExpired()) {
                throw DomainException::make('expire.skip', 'not due');
            }

            return [
                'amount' => -(int) $v->balance,
                // Breakage: unused MPV balance becomes issuer revenue (CIT/PIT). PROMO has no financial effect.
                'clearing_value' => 0,
                'location_id' => $v->issuing_location_id,
                'legal_entity_id' => $v->issuing_legal_entity_id,
            ];
        });
    }

    /** Nightly job: expire everything past its validity. Returns the number of expired vouchers. */
    public function expireDue(): int
    {
        $count = 0;
        Voucher::query()
            ->whereIn('status', [VoucherStatus::Active->value, VoucherStatus::PartiallyUsed->value])
            ->where('expires_at', '<', now())
            ->with('company')
            ->chunkById(200, function ($vouchers) use (&$count) {
                foreach ($vouchers as $v) {
                    try {
                        $this->expire($v->company, $v);
                        $count++;
                    } catch (DomainException) {
                        // raced with a redemption / already handled
                    }
                }
            });

        return $count;
    }
}
