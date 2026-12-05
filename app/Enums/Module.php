<?php

namespace App\Enums;

/**
 * The nine core OVYLY modules, the Staff add-on module (employee cards) plus switchable submodules (feature flags).
 * Level 1 (SuperAdmin) entitles modules; level 2 (company admin) switches modules/submodules off and on.
 */
enum Module: string
{
    case Vouchers = 'vouchers';
    case Rewards = 'rewards';
    case Reviews = 'reviews';
    case Bookings = 'bookings';
    case Crm = 'crm';
    case Marketing = 'marketing';
    case Analytics = 'analytics';
    case Payments = 'payments';
    case Integrations = 'integrations';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Vouchers => 'Vouchers — vouchery i karty podarunkowe',
            self::Rewards => 'Rewards — program lojalnościowy',
            self::Reviews => 'Reviews — opinie Google',
            self::Bookings => 'Bookings — rezerwacje',
            self::Crm => 'CRM — klienci',
            self::Marketing => 'Marketing — kampanie',
            self::Analytics => 'Analytics — raporty',
            self::Payments => 'Payments — płatności online',
            self::Integrations => 'Integrations — POS i integracje',
            self::Staff => 'Staff — karty pracownicze (rabaty i posiłki)',
        };
    }

    /** @return array<string, string> submodule key => label */
    public function submodules(): array
    {
        return match ($this) {
            self::Vouchers => [
                'vouchers.online' => 'Sprzedaż w sklepie WWW',
                'vouchers.stationary' => 'Sprzedaż stacjonarna voucherów cyfrowych',
                'vouchers.paper' => 'Vouchery papierowe (blankiety)',
                'vouchers.promo' => 'Wydania konkursowe / promocyjne',
                'vouchers.legacy' => 'Migracja voucherów ze starego systemu',
            ],
            self::Rewards => [
                'rewards.missions' => 'Misje',
                'rewards.contests' => 'Konkursy',
                'rewards.manual' => 'Ręczne przypisywanie nagród',
                'rewards.wallet' => 'Apple / Google Wallet',
                'rewards.cards' => 'Karty fizyczne',
            ],
            self::Reviews => [
                'reviews.invitations' => 'Automatyczne zaproszenia do opinii',
                'reviews.sync' => 'Synchronizacja ocen z Google',
            ],
            default => [],
        };
    }

    /** Modules included in every plan at no cost. */
    public static function standard(): array
    {
        return [self::Reviews->value, self::Analytics->value];
    }

    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }
}
