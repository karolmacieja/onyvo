<?php

namespace App\Support;

/**
 * Human-friendly Polish labels for internal codes shown in the UI (statuses, event types, audit actions, channels).
 * Unknown codes fall back to a readable form of the code, so new codes never break a screen.
 */
final class Labels
{
    public const STATUS = [
        'ACTIVE' => 'aktywny', 'INACTIVE' => 'nieaktywny', 'TRIAL' => 'okres próbny', 'SUSPENDED' => 'zawieszony',
        'CANCELLED' => 'anulowany', 'PAID' => 'opłacony', 'PENDING' => 'oczekuje', 'FAILED' => 'nieudany', 'SENT' => 'wysłany',
        'DELIVERED' => 'dostarczony', 'SCHEDULED' => 'zaplanowany', 'DRAFT' => 'szkic', 'CONFIRMED' => 'potwierdzona',
        'COMPLETED' => 'zakończony', 'NO_SHOW' => 'nieobecność', 'EXPIRED' => 'wygasły', 'ERROR' => 'błąd', 'BLOCKED' => 'zablokowany',
        'AVAILABLE' => 'do odbioru', 'REDEEMED' => 'odebrana', 'ISSUED' => 'wystawiony', 'OVERDUE' => 'po terminie', 'VOID' => 'anulowany',
        'DRY_RUN' => 'próba', 'COMMITTED' => 'zatwierdzony', 'ROLLED_BACK' => 'wycofany', 'LEFT' => 'opuścił program',
        'RESOLVED' => 'rozstrzygnięty', 'CLOSED' => 'zamknięty', 'OPEN' => 'otwarty', 'DISABLED' => 'wyłączony', 'SKIPPED' => 'pominięty',
        'QUEUED' => 'w kolejce', 'UNASSIGNED' => 'nieprzypisana', 'ASSIGNED' => 'przypisana',
    ];

    public const VOUCHER_TX = [
        'ISSUE' => 'Sprzedaż vouchera', 'REDEEM' => 'Realizacja', 'VOID' => 'Storno', 'REFUND' => 'Zwrot',
        'EXPIRE' => 'Wygaśnięcie', 'MIGRATE_IMPORT' => 'Przeniesienie starego vouchera',
    ];

    public const LOYALTY_TX = [
        'EARN' => 'Punkty za wizytę', 'SPEND' => 'Odbiór nagrody', 'MANUAL' => 'Przyznane ręcznie', 'VOID' => 'Cofnięcie',
        'MISSION' => 'Bonus za misję', 'MISSION_BONUS' => 'Bonus za misję', 'CONTEST' => 'Konkurs', 'CONTEST_PRIZE' => 'Nagroda w konkursie',
        'EXPIRE' => 'Wygaśnięcie punktów',
    ];

    public const EVENTS = [
        'MEMBERSHIP_JOINED' => 'Dołączenie do programu', 'LOYALTY_EARNED' => 'Zebrane punkty', 'LOYALTY_SCAN' => 'Skan karty',
        'VOUCHER_PURCHASED' => 'Zakup vouchera', 'VOUCHER_REDEEMED' => 'Realizacja vouchera', 'VOUCHER_CLAIMED' => 'Voucher dodany do konta',
        'VOUCHER_TRANSFERRED' => 'Voucher podarowany', 'REWARD_REDEEMED' => 'Odebrana nagroda', 'REWARD_GRANTED' => 'Przyznana nagroda',
        'MISSION_COMPLETED' => 'Ukończona misja', 'CONTEST_JOINED' => 'Udział w konkursie', 'CONTEST_PRIZE' => 'Wygrana w konkursie',
        'BOOKING_CREATED' => 'Rezerwacja', 'BOOKING_COMPLETED' => 'Wizyta z rezerwacji', 'REVIEW_INVITED' => 'Zaproszenie do opinii',
        'REVIEW_CLICKED' => 'Przejście do opinii Google',
    ];

    public const AUDIT = [
        'automation.saved' => 'Zapisano automatyzację', 'campaign.sent' => 'Wysłano kampanię', 'card.toggled' => 'Zmieniono kartę fizyczną',
        'clearing.notes_issued' => 'Wystawiono noty clearingowe', 'contest.resolved' => 'Rozstrzygnięto konkurs', 'crud.deleted' => 'Usunięto pozycję',
        'customer.updated' => 'Zmieniono dane klienta', 'design.saved' => 'Zapisano wzór graficzny', 'device.paired' => 'Sparowano urządzenie',
        'employee.benefit_applied' => 'Naliczono świadczenie pracownicze', 'employee.benefit_voided' => 'Storno świadczenia pracowniczego',
        'employee.card_issued' => 'Wydano kartę pracowniczą', 'employee.card_reissued' => 'Wydano nową kartę pracowniczą',
        'employee.card_revoked' => 'Unieważniono kartę pracowniczą', 'employee.checked_in' => 'Potwierdzono obecność pracownika',
        'employee.group_assigned' => 'Zmieniono grupę świadczeń pracownika', 'employee.schedule_saved' => 'Zapisano grafik pracy',
        'device.pairing_created' => 'Utworzono kod parowania', 'device.revoked' => 'Odpięto urządzenie', 'feature.toggled' => 'Przełączono moduł',
        'gateway.saved' => 'Zapisano bramkę płatności', 'import.committed' => 'Zatwierdzono import', 'import.on_the_fly' => 'Przeniesiono stary voucher',
        'import.rolled_back' => 'Wycofano import', 'loyalty.manual_award' => 'Ręczne przyznanie punktów', 'loyalty.rules_saved' => 'Zmieniono zasady programu',
        'loyalty.voided' => 'Cofnięto punkty', 'panel_user.created' => 'Dodano użytkownika panelu', 'panel_user.updated' => 'Zmieniono użytkownika panelu',
        'reward.redeemed' => 'Wydano nagrodę', 'settings.saved' => 'Zapisano ustawienia', 'shift.closed' => 'Zamknięto zmianę',
        'staff.assignment_toggled' => 'Zmieniono przypisanie pracownika', 'staff.created' => 'Dodano pracownika', 'staff.pin_set' => 'Ustawiono PIN',
        'voucher.assigned' => 'Przypisano voucher', 'voucher.blank_cancelled' => 'Anulowano blankiet', 'voucher.claimed' => 'Gość dodał voucher do konta',
        'voucher.paper_activated' => 'Aktywowano blankiet', 'voucher.paper_series_generated' => 'Wygenerowano serię blankietów',
        'voucher.promo_issued' => 'Wydano voucher konkursowy', 'voucher.receipt_corrected' => 'Poprawiono numer paragonu',
        'voucher.redeemed' => 'Zrealizowano voucher', 'voucher.refunded' => 'Zwrócono voucher', 'voucher.resent' => 'Wysłano voucher ponownie',
        'voucher.sold' => 'Sprzedano voucher', 'voucher.voided' => 'Storno realizacji',
    ];

    public const BENEFIT = ['MEAL' => 'Posiłek pracowniczy', 'DISCOUNT' => 'Rabat pracowniczy', 'VOID' => 'Storno'];

    public const CHANNEL = ['ONLINE' => 'Sklep WWW', 'STATIONARY' => 'W lokalu', 'PAPER' => 'Blankiet papierowy', 'PROMO' => 'Konkursowy', 'LEGACY' => 'Stary voucher', 'API' => 'API'];

    public const PAYMENT = ['CASH' => 'Gotówka', 'CARD' => 'Karta', 'ONLINE' => 'Płatność online', 'NONE' => '—', 'TRANSFER' => 'Przelew'];

    public static function status(string $code): string
    {
        return self::STATUS[$code] ?? self::humanize($code);
    }

    public static function voucherTx(string $code): string
    {
        return self::VOUCHER_TX[$code] ?? self::humanize($code);
    }

    public static function loyaltyTx(string $code): string
    {
        return self::LOYALTY_TX[$code] ?? self::humanize($code);
    }

    public static function event(string $code): string
    {
        return self::EVENTS[$code] ?? self::humanize($code);
    }

    public static function audit(string $code): string
    {
        return self::AUDIT[$code] ?? self::humanize(str_replace('.', ' ', $code));
    }

    public static function channel(?string $code): string
    {
        return $code === null ? '—' : (self::CHANNEL[$code] ?? self::humanize($code));
    }

    public static function benefit(string $code): string
    {
        return self::BENEFIT[$code] ?? self::humanize($code);
    }

    public static function payment(?string $code): string
    {
        return $code === null ? '—' : (self::PAYMENT[$code] ?? self::humanize($code));
    }

    public static function humanize(string $code): string
    {
        return mb_strtoupper(mb_substr($s = mb_strtolower(str_replace('_', ' ', $code)), 0, 1)).mb_substr($s, 1);
    }
}
