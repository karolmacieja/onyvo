# Architektura ORYVO

## Produkty
- **ORYVO Core** — ten silnik: REST API, baza danych, tożsamość klienta, wspólna historia zdarzeń.
- **ORYVO Business (B2B)** — `panel.{root}`: Panel Operatora (SuperAdmin) oraz panel sieci (właściciel / admin
  widzi całą sieć, manager — tylko przypisane lokale) + skaner kelnerski `skaner.{root}`.
- **ORYVO App Individual (B2C)** — PWA każdej sieci na `{slug}.{root}` lub własnej domenie (white-label,
  dynamiczny `manifest.webmanifest`, service worker per origin, Web Push, Apple/Google Wallet).
- **ORYVO App (B2C)** — wspólna aplikacja natywna (Etap 4A) korzysta z tego samego API: `/v1/me/wallet`
  (skonsolidowany portfel firm z `in_oryvo_app = true`) i uniwersalny QR (`/v1/scanner/identify`).

## Hierarchia i tożsamość
`companies` (tenant) → `legal_entities` (NIP) → `locations` (fizyczne + wirtualny „Sklep Online / Centrala”).
`users` = globalna tożsamość (telefon / e-mail, logowanie OTP, stały `card_token`). `company_memberships` =
relacja użytkownik × firma z saldem punktów/pieczątek, statusem, tagami CRM i **osobnymi zgodami** (historia w
`consent_logs`). Firma widzi klienta dopiero po powstaniu członkostwa (pierwsza wizyta, zakup, rejestracja).
Każda interakcja trafia do `customer_events` (wspólna historia zdarzeń).

## Moduły i Feature Flags
`App\Enums\Module`: vouchers, rewards, reviews, bookings, crm, marketing, analytics, payments, integrations
+ podmoduły (np. `vouchers.paper`, `rewards.missions`). Poziom 1: `companies.entitled_modules` (SuperAdmin,
pakiet). Poziom 2: `companies.disabled_features` (admin sieci). Reviews i Analytics są w standardzie.
Wyłączenie ukrywa funkcję w panelu, skanerze, sklepie, PWA i API — dane i księga pozostają.

## Vouchery
- Typy: `MONETARY`, `MONETARY_RESTRICTED`, `ITEM_PACKAGE`; reżimy: `MPV` (domyślny), `SPV` (znana stawka VAT),
  `PROMO` (0 zł, `clearing_value = 0`). Zasięg `ALL_LOCATIONS` / `SELECTED_LOCATIONS`, realizacja `MULTI` / `SINGLE`.
- Stany: `GENERATED → ACTIVE → PARTIALLY_USED → REDEEMED`, oraz `EXPIRED`, `CANCELLED`.
- Kanały: sklep WWW (własna bramka sieci: Stripe, Przelewy24, Tpay, PayU; środki trafiają bezpośrednio do spółki), sprzedaż
  cyfrowa w lokalu (gotówka/terminal, wysyłka e-mail/SMS natychmiast lub w dniu prezentu), blankiety papierowe
  (serie `GENERATED`, aktywacja przy kasie), wydania konkursowe (PIN managera), migracja legacy.
- Kody: 12 znaków z alfabetu bez znaków mylących, QR `ORYVO:V:<kod>`, normalizacja (spacje, myślniki, wielkość
  liter). Karta lojalnościowa: stały QR `ORYVO:C:<token>`. Wydawanie nagród: token dynamiczny `ORYVO:T:…`
  (HMAC, 60 s, jednorazowy — tabela `used_tokens`).
- Właściciel: domyślnie bon na okaziciela; opcjonalne przypisanie przy sprzedaży (telefon / e-mail / karta),
  „oczekujący właściciel” do pierwszego logowania, samoobsługowe „Przypisz do konta” i „Podaruj znajomemu”
  (`TRANSFER_OWNER` w audycie), blokada przejęcia przypisanego bonu.
- Wzory graficzne: biblioteka wzorów per sieć (czcionki wbudowane DejaVu z polskimi znakami + upload
  .ttf/.otf/.woff2, kolory, tło/ramka, logo, pozycje elementów w mm, sezonowość, ograniczenie do rodzajów),
  podgląd na żywo i PDF z tego samego szablonu (`resources/views/vouchers/_elements.blade.php`).

## Księga (append-only)
`voucher_transactions`: `ISSUE`, `REDEEM`, `VOID`, `REFUND`, `EXPIRE`, `MIGRATE_IMPORT`. Kwoty w groszach ze znakiem,
`balance_after`, metadane clearingu (`issuing_*`, `redeeming_*` lokal i spółka), urządzenie, pracownik, zmiana,
numer rachunku POS, kwota rachunku, dopłata, kwota do fiskalizacji, `idempotency_key` (unikalny per firma).
Zapis wyłącznie przez `VoucherLedger::record()` w transakcji z `SELECT … FOR UPDATE` na voucherze. Triggery
MySQL/MariaDB blokują `UPDATE`/`DELETE` (także z phpMyAdmin). Korekty numeru rachunku — osobna tabela
`receipt_corrections`.

## Podatki i dokumenty
- MPV: brak VAT przy sprzedaży; nota księgowa (z NIP) lub potwierdzenie sprzedaży (B2C); skaner: czerwony baner
  „NIE NABIJAJ NA KASĘ” przy sprzedaży, zielony „FISKALIZUJ CAŁY RACHUNEK” przy realizacji.
- SPV: VAT przy sprzedaży — paragon z POS (numer obowiązkowy) lub faktura (Fakturownia → KSeF); przy realizacji
  fiskalizacja tylko dopłaty (pomarańczowy baner).
- PROMO: bez dokumentów, żółty baner, PIN managera.
- Zwrot (14 dni, nietknięty bon online): najpierw zwrot w bramce, potem `REFUND` + dokument korygujący.
- Wygaśnięcie (cron 00:05): `EXPIRE`, raport breakage (MPV → przychód CIT/PIT wystawcy).

## Clearing
`ClearingService`: poziom 1 — macierz spółek (NIP) i kompensata netto (podstawa not obciążeniowych, wystawianych
jednym przyciskiem w panelu `/clearing`), poziom 2 — macierz lokali (w tym Sklep Online) dla P&L / food cost.
PROMO i LEGACY w osobnych kolumnach. Raporty kasowe zmiany rozbijają sprzedaż na gotówkę/terminal × MPV/SPV.

## Skaner
Parowanie urządzenia jednorazowym kodem/QR → token urządzenia (ciasteczko httpOnly lub `X-Device-Token`), zdalne
odpięcie. PIN-y 4/6 cyfr przechowywane jako HMAC(lokal+PIN), unikalne tylko w lokalu, limit prób. Role w lokalu
(`location_staff`): WAITER / MANAGER. Eskalacja PIN-em managera (storno po 15 min, korekta rachunku, promo,
migracja w locie, zamknięcie zmiany). Zmiany kasowe (`shifts`) otwierane automatycznie. Wydruki: potwierdzenie
80 mm (PDF) z QR „Oceń w Google”, podsumowanie zmiany (druk / PDF / XLSX / CSV).

## Lojalność
Punkty i/lub pieczątki (reguły per sieć), punkty powitalne, karty fizyczne (numery do druku, aktywacja telefonem
przy kasie), katalog nagród z zasięgiem lokali, misje (wizyty, różne lokale, kwota, realizacje voucherów, ankieta —
nigdy opinie Google), konkursy (zgłoszenie / wizyty / kwota; losowanie ważone lub ranking; nagroda: punkty,
nagroda, voucher PROMO), ręczne przyznania z powodem i audytem.

## Opinie Google
Link per lokal (`google_place_id` / `google_review_url`), przycisk w PWA, zaproszenia po wizycie (push/e-mail/SMS
tylko przy zgodzie, opóźnienie, max 1 na 30 dni), QR na wydrukach, śledzenie kliknięć per lokal/kanał/zmiana,
kontakt z managerem bez blokowania opinii, synchronizacja ocen (Places API, mock lokalnie).

## Rozliczenia SaaS i KPI
`PricingCalculator`: opłata bazowa (pakiet lub suma modułów kompozytora) + użytkownicy aktywni w 30 dniach
(stawka lub progi) + dodatki − rabat; miesięczne `billing_periods`. `KpiService`: aktywne firmy, aktywni klienci,
Repeat Rate, Voucher Redemption, Booking Conversion, MRR, Churn, CAC (koszty z `platform_costs`).

## Raporty
`app/Reports`: 18 raportów dla 3 ról (SuperAdmin, Admin Sieci, Manager — ograniczony do swoich lokali), każdy:
ekran, wydruk, PDF, XLSX, CSV.

## Bezpieczeństwo
Sesje rozdzielone per host (panel / skaner / sklep), CSRF dla web, Sanctum dla API klienta, token urządzenia +
token pracownika dla API skanera, limity (`throttle:otp`, `panel-login`, `pairing`, `public-forms`, `api`),
dane dostępowe bramek i POS szyfrowane (`encrypted:array`), audyt (`audit_logs`), log wiadomości i integracji.
