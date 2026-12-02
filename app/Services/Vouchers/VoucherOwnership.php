<?php

namespace App\Services\Vouchers;

use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Audit;
use App\Services\Customers\CustomerDirectory;
use App\Services\Customers\EventHistory;
use App\Services\OperationContext;
use App\Support\Codes;
use Illuminate\Support\Facades\DB;

/**
 * Self-service in the PWA: "Przypisz voucher do mojego konta" (claim a bearer voucher) and
 * "Podaruj znajomemu" (transfer an unused voucher, TRANSFER_OWNER in the audit log).
 */
final class VoucherOwnership
{
    public function __construct(private readonly CustomerDirectory $customers) {}

    public function claim(Company $company, User $user, string $code): Voucher
    {
        return DB::transaction(function () use ($company, $user, $code) {
            $voucher = Voucher::forCompany($company)->where('code_normalized', Voucher::normalizeCode($code))->lockForUpdate()->first();
            if (! $voucher || $voucher->status === VoucherStatus::Generated) {
                throw DomainException::make('voucher.not_found', 'Nie znaleziono aktywnego vouchera o tym kodzie.', 404);
            }
            if ($voucher->owner_user_id === $user->id) {
                return $voucher;
            }
            if ($voucher->owner_user_id !== null) {
                throw DomainException::make('voucher.already_owned', 'Ten voucher jest już przypisany do innego konta.');
            }
            if (! $voucher->status->isRedeemable()) {
                throw DomainException::make('voucher.inactive', 'Ten voucher jest nieaktywny ('.$voucher->status->label().').');
            }
            $voucher->owner_user_id = $user->id;
            $voucher->pending_owner_email = null;
            $voucher->pending_owner_phone = null;
            $voucher->save();
            $this->customers->ensureMembership($user, $company, null, 'voucher_claim');
            EventHistory::record($company, $user->id, 'VOUCHER_CLAIMED', null, $voucher, (int) $voucher->balance);
            Audit::log(new OperationContext($company), 'voucher.claimed', $voucher, data: ['user_id' => $user->id]);

            return $voucher;
        });
    }

    public function transfer(Company $company, User $owner, Voucher $voucher, string $recipient): Voucher
    {
        if ($voucher->company_id !== $company->id || $voucher->owner_user_id !== $owner->id) {
            abort(404);
        }
        if (! $voucher->status->isRedeemable() || ! $voucher->isUntouched()) {
            throw DomainException::make('transfer.used', 'Przekazać można tylko nieużyty voucher (100% salda).');
        }
        $phone = Codes::normalizePhone($recipient);
        $email = Codes::normalizeEmail($recipient);
        if (! $phone && ! $email) {
            throw DomainException::make('transfer.recipient', 'Podaj numer telefonu lub e-mail znajomego.');
        }

        return DB::transaction(function () use ($company, $owner, $voucher, $phone, $email) {
            $target = $this->customers->findByPhoneOrEmail($phone, $email);
            $voucher->owner_user_id = $target?->id;
            $voucher->pending_owner_phone = $target ? null : $phone;
            $voucher->pending_owner_email = $target ? null : $email;
            if ($email) {
                $voucher->recipient_email = $email;
            }
            if ($phone) {
                $voucher->recipient_phone = $phone;
            }
            $voucher->save();
            if ($target) {
                $this->customers->ensureMembership($target, $company, null, 'voucher_transfer');
            }
            EventHistory::record($company, $owner->id, 'VOUCHER_TRANSFERRED', null, $voucher, (int) $voucher->balance);
            Audit::log(new OperationContext($company), 'TRANSFER_OWNER', $voucher, data: [
                'from_user_id' => $owner->id, 'to_user_id' => $target?->id, 'to' => $phone ?? $email,
            ]);
            app(VoucherDeliveries::class)->sendNow($voucher, $email ? 'email' : 'sms', $email ?? $phone);

            return $voucher;
        });
    }

    /** After the first login: vouchers waiting for this phone/e-mail become the user's. */
    public function attachPending(User $user): int
    {
        $q = Voucher::query()->whereNull('owner_user_id')->where(function ($q) use ($user) {
            if ($user->phone) {
                $q->orWhere('pending_owner_phone', $user->phone);
            }
            if ($user->email) {
                $q->orWhere('pending_owner_email', $user->email);
            }
        });
        if (! $user->phone && ! $user->email) {
            return 0;
        }
        $count = 0;
        foreach ($q->get() as $voucher) {
            $voucher->owner_user_id = $user->id;
            $voucher->pending_owner_phone = null;
            $voucher->pending_owner_email = null;
            $voucher->save();
            $this->customers->ensureMembership($user, $voucher->company, null, 'voucher_pending');
            $count++;
        }

        return $count;
    }
}
