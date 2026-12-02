<?php

namespace App\Services\Customers;

use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\ConsentLog;
use App\Models\Location;
use App\Models\LoyaltyCard;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use App\Support\Codes;
use Illuminate\Support\Facades\DB;

/**
 * One global identity, separate memberships. A company only "sees" a customer once they have a membership
 * (first visit / purchase / sign-up in that company).
 */
final class CustomerDirectory
{
    public function findByPhoneOrEmail(?string $phone, ?string $email): ?User
    {
        $phone = Codes::normalizePhone($phone);
        $email = Codes::normalizeEmail($email);
        if ($phone && ($u = User::where('phone', $phone)->first())) {
            return $u;
        }

        return $email ? User::where('email', $email)->first() : null;
    }

    public function findOrCreate(?string $phone, ?string $email, ?string $name = null): User
    {
        $phone = Codes::normalizePhone($phone);
        $email = Codes::normalizeEmail($email);
        if (! $phone && ! $email) {
            throw DomainException::make('customer.identifier_required', 'Podaj poprawny numer telefonu lub e-mail.');
        }

        return DB::transaction(function () use ($phone, $email, $name) {
            $user = $this->findByPhoneOrEmail($phone, $email);
            if (! $user) {
                return User::create(['phone' => $phone, 'email' => $email, 'name' => $name]);
            }
            // Fill missing identifiers only when they are not taken by someone else.
            if ($phone && ! $user->phone && ! User::where('phone', $phone)->exists()) {
                $user->phone = $phone;
            }
            if ($email && ! $user->email && ! User::where('email', $email)->exists()) {
                $user->email = $email;
            }
            if ($name && ! $user->name) {
                $user->name = $name;
            }
            $user->save();

            return $user;
        });
    }

    /**
     * Resolve a customer from anything a waiter can scan or type: universal QR (OVYLY:C:...), static card token,
     * physical card number of this company, phone number or e-mail.
     */
    public function resolveIdentifier(Company $company, string $input, bool $create = false): ?User
    {
        $value = trim($input);
        if (str_starts_with(strtoupper($value), 'OVYLY:C:') || str_starts_with(strtoupper($value), 'ORYVO:C:')) {
            $value = substr($value, 8);
        }
        if ($u = User::where('card_token', strtoupper($value))->first()) {
            return $u;
        }
        $card = LoyaltyCard::where('company_id', $company->id)->where('number', strtoupper($value))->with('membership.user')->first();
        if ($card) {
            if ($card->status === 'BLOCKED') {
                throw DomainException::make('card.blocked', 'Ta karta jest zablokowana.');
            }
            if (! $card->membership) {
                throw DomainException::make('card.unassigned', 'Nowa karta — wpisz numer telefonu klienta, aby ją aktywować.');
            }

            return $card->membership->user;
        }
        $phone = Codes::normalizePhone($value);
        $email = Codes::normalizeEmail($value);
        if (! $phone && ! $email) {
            return null;
        }

        return $create ? $this->findOrCreate($phone, $email) : $this->findByPhoneOrEmail($phone, $email);
    }

    /** Bind a printed, unassigned physical card to a customer (found or created by phone / e-mail). */
    public function bindCard(Company $company, string $cardNumber, string $phoneOrEmail, ?Location $location = null): User
    {
        $card = LoyaltyCard::where('company_id', $company->id)->where('number', strtoupper(trim($cardNumber)))->lockForUpdate()->first();
        if (! $card || $card->status !== 'UNASSIGNED') {
            throw DomainException::make('card.invalid', 'Karty nie można przypisać (nieznana, zablokowana lub już przypisana).');
        }
        $user = $this->findOrCreate(Codes::normalizePhone($phoneOrEmail), Codes::normalizeEmail($phoneOrEmail));
        $m = $this->ensureMembership($user, $company, $location, 'physical_card');
        $card->update(['company_membership_id' => $m->id, 'status' => 'ACTIVE']);

        return $user;
    }

    public function ensureMembership(User $user, Company $company, ?Location $location = null, string $source = 'scanner'): CompanyMembership
    {
        $m = CompanyMembership::firstOrCreate(
            ['user_id' => $user->id, 'company_id' => $company->id],
            ['first_location_id' => $location?->id, 'status' => 'ACTIVE'],
        );
        if ($m->wasRecentlyCreated) {
            EventHistory::record($company, $user->id, 'MEMBERSHIP_JOINED', $location, $m, data: ['source' => $source]);
            $welcome = (int) $company->setting('loyalty.welcome_points', 0);
            if ($welcome > 0) {
                app(LoyaltyService::class)->grantWelcome($m, $welcome);
            }
        }
        if ($m->status === 'BLOCKED') {
            throw DomainException::make('membership.blocked', 'Konto klienta w tej sieci jest zablokowane.');
        }

        return $m;
    }

    /** Set consents for one company only (never shared with other companies). */
    public function setConsents(CompanyMembership $m, array $consents, string $source, ?string $ip = null): void
    {
        $map = ['email' => 'consent_marketing_email', 'sms' => 'consent_marketing_sms', 'push' => 'consent_marketing_push', 'terms' => 'consent_terms'];
        foreach ($map as $channel => $column) {
            if (! array_key_exists($channel, $consents)) {
                continue;
            }
            $value = (bool) $consents[$channel];
            if ((bool) $m->{$column} !== $value) {
                $m->{$column} = $value;
                ConsentLog::create(['company_membership_id' => $m->id, 'channel' => $channel, 'granted' => $value, 'source' => $source, 'ip' => $ip]);
            }
        }
        $m->save();
    }
}
