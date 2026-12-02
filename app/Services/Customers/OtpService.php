<?php

namespace App\Services\Customers;

use App\Exceptions\DomainException;
use App\Mail\BrandedMail;
use App\Models\Company;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Notifications\Messenger;
use App\Services\Vouchers\VoucherOwnership;
use App\Support\Codes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Passwordless login with one-time codes (SMS or e-mail). One global identity across all companies. */
final class OtpService
{
    public function __construct(private readonly Messenger $messenger, private readonly CustomerDirectory $customers) {}

    /** @return array{channel: string, identifier: string} */
    public function request(?Company $company, string $input): array
    {
        [$channel, $identifier] = $this->parse($input);
        $code = Codes::numeric(6);
        OtpCode::where('identifier', $identifier)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        OtpCode::create([
            'channel' => $channel,
            'identifier' => $identifier,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) config('oryvo.otp.ttl_minutes', 10)),
        ]);
        $brand = $company?->displayName() ?? 'ORYVO';
        if ($channel === 'sms') {
            $this->messenger->sms($company, $identifier, "{$brand}: Twój kod logowania to {$code}. Ważny 10 minut.", 'otp');
        } else {
            $this->messenger->email($company, $identifier, new BrandedMail($company, 'Kod logowania: '.$code, 'Twój kod logowania',
                ['Wpisz ten kod w aplikacji: '.$code, 'Kod jest ważny 10 minut. Jeśli to nie Ty, zignoruj tę wiadomość.']), 'otp');
        }
        if (app()->environment('local', 'testing')) {
            session()->flash('dev_otp', $code);
        }

        return ['channel' => $channel, 'identifier' => $identifier];
    }

    public function verify(string $input, string $code, ?Company $company = null): User
    {
        [$channel, $identifier] = $this->parse($input);

        return DB::transaction(function () use ($channel, $identifier, $code, $company) {
            $otp = OtpCode::where('identifier', $identifier)->whereNull('consumed_at')->where('expires_at', '>', now())
                ->latest('id')->lockForUpdate()->first();
            if (! $otp || $otp->attempts >= (int) config('oryvo.otp.max_attempts', 5)) {
                throw DomainException::make('otp.invalid', 'Kod wygasł lub wykorzystano limit prób. Poproś o nowy kod.', 422);
            }
            if (! Hash::check(trim($code), $otp->code_hash)) {
                $otp->increment('attempts');
                throw DomainException::make('otp.invalid', 'Nieprawidłowy kod.', 422);
            }
            $otp->consumed_at = now();
            $otp->save();
            $user = $channel === 'sms'
                ? $this->customers->findOrCreate($identifier, null)
                : $this->customers->findOrCreate(null, $identifier);
            if ($channel === 'sms') {
                $user->phone_verified_at ??= now();
            } else {
                $user->email_verified_at ??= now();
            }
            $user->last_seen_at = now();
            $user->save();
            app(VoucherOwnership::class)->attachPending($user);
            if ($company) {
                $this->customers->ensureMembership($user, $company, null, 'pwa');
            }

            return $user;
        });
    }

    /** @return array{0: string, 1: string} */
    private function parse(string $input): array
    {
        if ($email = Codes::normalizeEmail($input)) {
            return ['email', $email];
        }
        if ($phone = Codes::normalizePhone($input)) {
            return ['sms', $phone];
        }
        throw DomainException::make('otp.identifier', 'Podaj poprawny numer telefonu lub adres e-mail.');
    }
}
