# Status backlogu (arkusz „Plan wdrożenia i macierz funkcji”)

Legenda: ⏸️ odłożone na później · (etapy: 1 ✅, 2 ✅, 3 ⏸️ odłożony, 4A ✅, 4B ✅, 5 ✅): ✅ zrobione i przetestowane · 🟡 zrobione, wymaga konfiguracji/umowy zewnętrznej lub poza kodem tego repo · ⛔ poza zakresem repozytorium

| ID | Funkcja | Status | Gdzie |
| --- | --- | --- | --- |
| F-01 | Panel Operatora (multi-tenant) | ✅ | `/operator` — sieci, pakiety, dodatki, rozliczenia, monitoring, KPI |
| F-02 | Panel per sieć, role Właściciel / Manager | ✅ | `panel.*`, `PanelUser` (OWNER/ADMIN/MANAGER + lokale) |
| F-03 | Firma → Spółki (NIP) → Lokale + Sklep Online | ✅ | `legal_entities`, `locations.is_virtual` |
| F-04 | API-First, separacja users / memberships (RODO) | ✅ | `routes/api.php`, `company_memberships`, `consent_logs` |
| F-05 | Parowanie urządzeń, PIN-y per lokal, `location_staff`, audyt | ✅ | `DeviceService`, skaner |
| F-06 | Sklep WWW z własną bramką sieci, wysyłka w dniu prezentu | ✅ (Stripe, Przelewy24, Tpay, PayU, bramka testowa) | `PaymentService`, `/sklep` |
| F-07 | Vouchery papierowe (GENERATED → ACTIVE, in blanco) | ✅ | serie, `/blankiet` w skanerze |
| F-08 | Sprzedaż stacjonarna cyfrowa, podgląd QR, „zmień e-mail” (15 min / manager) | ✅ | skaner `/sprzedaz` |
| F-09 | Typy voucherów, banery zakresu/wykluczeń, checkbox, `external_pos_category_ids` | ✅ | szablony, skaner |
| F-10 | Zasięg lokali, tryb wielokrotny / jednorazowy | ✅ | |
| F-11 | Append-only ledger, idempotencja, FOR UPDATE, stany | ✅ | `VoucherLedger`, triggery DB |
| F-12 | MPV / SPV / PROMO + dokumenty | ✅ 🟡 Fakturownia/KSeF wymaga konta | `DocumentService` |
| F-13 | Dwupoziomowy clearing + noty obciążeniowe | ✅ | `/clearing`, raporty |
| F-14 | Raport kasowy zamknięcia zmiany | ✅ | `ShiftCashReport`, skaner `/zmiana` |
| F-15 | Skaner: podgląd/realizacja, banery fiskalne, nr POS, kalkulator, storno, korekty | ✅ jednorazowy wart więcej niż rachunek: reszta jako serwis dobijany do rachunku (bez limitu, bez zgody gościa; nie dla PROMO); kilka voucherów na jeden rachunek (grupa, wspólne storno) | `VoucherRedeemer::redeemMany`, skaner `/rachunek`, `/v1/scanner/redeem-many` |
| F-16 | PWA per sieć (manifest, SW, Web Push, instrukcja iOS) | ✅ 🟡 VAPID w `.env` | tenant host |
| F-17 | Apple Wallet / Google Wallet | ✅ generowanie .pkpass i linków JWT, web service Apple (rejestracja urządzeń, lista zmian, pobieranie nowej wersji), automatyczna aktualizacja salda po każdej operacji (APNs / PATCH Google); karty Google w barwach sieci (logo/ikona, kolor, link do aplikacji), zmiana brandingu aktualizuje klasy w Google 🟡 wymaga certyfikatu Apple i konta Google Wallet | `app/Services/Wallet`, `/v1/wallet/apple/v1/*` |
| F-18 | Karty fizyczne i cyfrowe, punkty/pieczątki | ✅ | `LoyaltyService`, `/karty` |
| F-19 | Katalog nagród z wyborem lokali | ✅ | |
| F-20 | Stały QR + dynamiczny token 60 s | ✅ | `DynamicToken` |
| F-21 | Integracja iD POS | ⏸️ Etap 3 odłożony na później (powrót po zbudowaniu całego systemu). Gotowe pod niego: interfejs `PosProvider`, endpointy `/v1/scanner/pos/*`, tabela `pos_connections`, mapowanie `external_pos_category_ids`, symulator. Do dopisania: adapter iD POS + opcja w panelu „Integracje” | |
| F-22 | Wspólna aplikacja natywna | ✅ kod `mobile/` (Expo/React Native): deep link z QR lokalu, przełącznik widoku tylko-sieć / katalog, izolacja zgód 🟡 publikacja w sklepach wymaga kont deweloperskich operatora | `mobile/`, `/v1/discover`, `/c/{slug}` |
| F-23 | Uniwersalny QR + portfel kart | ✅ | `mobile/app/qr.tsx`, `wallet.tsx`, `/scanner/identify` |
| F-24 | Aplikacje white-label Enterprise | ✅ ten sam kod, warianty przez `app.config.ts` + profile `eas.json`, push tylko danej sieci, linki sklepów w panelu operatora 🟡 build/publikacja przez EAS na kontach klienta | `mobile/`, operator → Sieci |
| F-25 | Hosting SeoHost / DirectAdmin, wildcard, domeny | ✅ 🟡 konfiguracja serwera wg `docs/deployment.md` | |
| F-26 | Import legacy (tryb A/B, dry-run, cofanie, migracja w locie) | ✅ | `LegacyImporter`, `/import`, skaner `/migracja` |
| F-27 | Raporty 3 poziomów + eksporty | ✅ 18 raportów (ekran/druk/PDF/XLSX/CSV) + cykliczna wysyłka e-mailem (dzień/tydzień/miesiąc, dodatkowy odbiorca np. biuro rachunkowe) | `app/Reports`, `ReportMailer` |
| F-28 | Własne domeny klientów + raporty lojalności | ✅ 🟡 DNS/DirectAdmin | `/domeny`, `DomainService` |
| F-29 | Wydruki i pliki: potwierdzenia, podsumowania | ✅ | potwierdzenie 80 mm PDF, raporty |
| F-30 | Wydruki w lojalności | ✅ | potwierdzenie naliczenia (druk), raporty |
| F-31 | Misje | ✅ | `MissionEngine` |
| F-32 | Konkursy | ✅ | `ContestService`, `/konkursy` |
| F-33 | Ręczne przypisywanie nagród (powód + audyt) | ✅ | `/klienci` |
| F-34 | Opinie Google (zaproszenia, QR, kliknięcia, synchronizacja, bez gatingu) | ✅ 🟡 klucz Places API | `ReviewService` |
| F-35 | Opcjonalne przypisanie vouchera (bez pytania o prezent), Claim, Transfer | ✅ | |
| F-36 | Pakiety, kompozytor, Feature Flags 2-poziomowe | ✅ | `Features`, `/moduly`, `/operator/sieci` |
| F-37 | Wycena: baza + użytkownicy (+ progi, rabaty, dodatki) | ✅ | `PricingCalculator`, `/abonament` |
| F-38 | Kreator wzorów (czcionki, grafiki, układ, podgląd, PDF, sezonowość) | ✅ | `/wzory` |
| F-47 | Wspólna historia zdarzeń, jedna tożsamość | ✅ | `customer_events` |
| F-48 | Przełącznik obecności we wspólnej OVYLY App | ✅ (portfel, katalog, routing powiadomień) | ustawienia sieci, `/me/wallet`, `/discover` |
| F-49 | Rezerwacje | ✅ zasoby i sloty, panel, PWA, potwierdzenia SMS/e-mail/push, przypomnienia, auto-potwierdzanie, odwołanie przez gościa z linku | `BookingService`, `BookingNotifier` |
| F-50 | CRM 360°, RFM, tagi VIP, historia zgód | ✅ | `/klienci`, `Segments` |
| F-51 | Marketing z poszanowaniem zgód per firma/kanał | ✅ kampanie + automatyzacje (powitanie, urodziny z prezentem, reaktywacja nieaktywnych gości) z karencją | `CampaignService`, `AutomationService`, `/kampanie`, `/automatyzacje` |
| F-52 | Ekosystem integracji (inne POS, PMS, kalendarze) | 🟡 punkty rozszerzeń: `PosProvider`, `InvoicingProvider`, `PlacesProvider`, `SmsSender`, sterowniki bramek | |
| F-53 | Dashboard 8 KPI | ✅ | `KpiService`, `/operator`, pulpit sieci |
| F-54 | Moduł Staff (dodatek): karty pracownicze | ✅ grupy świadczeń (posiłek w dniu pracy do kwoty × N dziennie, rabat w pracy / poza pracą, miesięczny limit rabatów, lokale), karta QR + link na telefon, grafik pracy + obecność z logowania PIN-em i potwierdzenia managera, naliczanie i storno w skanerze i API, zakaz obsługi własnej karty, raport „Świadczenia pracownicze”, karta w aplikacji natywnej (dodawanie kodem z panelu lub linkiem, QR offline, status dnia) | `EmployeeBenefits`, `/pracownicy`, `/pracownicy/grafik`, `/zasoby/grupy-pracownicze`, skaner `/pracownik`, `/v1/scanner/employee*` |
