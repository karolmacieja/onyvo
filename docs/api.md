# REST API v1

Bazowy adres: `https://api.ovyly.pl/v1` (lub same-origin `https://{siec}.ovyly.pl/api/v1`). JSON; błędy:
`{"error": "klucz.bledu", "message": "Opis po polsku"}` z kodem HTTP 4xx. Kwoty w groszach.

## Kontekst sieci
`X-Tenant-ID: <uuid lub slug>` (aplikacje white-label / natywne) lub host sieci (PWA). Skaner/POS: z urządzenia.

## Publiczne / sklep
| Metoda | Ścieżka | Opis |
| --- | --- | --- |
| GET | `/config` | marka, kolory, logo, moduły (feature flags), zasady lojalności |
| GET | `/templates`, `/designs`, `/locations` | katalog voucherów, wzory, lokale (link do opinii) |
| POST | `/orders` | `{items:[{template_id, amount?, design_id?, recipient_*, dedication?, send_at?, for_me?}], buyer:{email, name?, nip?, company?, terms:true}}` → `{order, payment_url}` |
| GET | `/orders/{uuid}` | status zamówienia, vouchery po opłaceniu |
| POST | `/webhooks/payments/{gateway}` | powiadomienia bramek (podpisy weryfikowane) |

## Klient (OTP + Sanctum)
| Metoda | Ścieżka | Opis |
| --- | --- | --- |
| POST | `/auth/otp` | `{identifier: telefon lub e-mail}` |
| POST | `/auth/verify` | `{identifier, code, device_name?}` → `{token}` (Bearer) |
| GET | `/me`, `/me/wallet` | profil + uniwersalny QR; skonsolidowany portfel wszystkich sieci (wspólna OVYLY App) |
| GET | `/me/card`, `/me/token?target=P|R{id}|U{id}` | karta w sieci; dynamiczny token 60 s |
| GET | `/me/rewards`, `/me/vouchers`, `/me/missions`, `/contests` | |
| POST | `/me/vouchers/claim`, `/me/vouchers/{id}/transfer`, `/contests/{id}/join` | |
| PUT | `/me/consents` | `{email?, sms?, push?}` — tylko dla tej sieci |

## Skaner / POS
Nagłówki: `X-Device-Token` (z `/scanner/pair`), `X-Staff-Token` (z `/scanner/session`), opcjonalnie
`X-Manager-Pin` (eskalacja), `Idempotency-Key` (operacje pieniężne — ponowienie zwraca pierwotny wynik, `replayed: true`).

| Metoda | Ścieżka | Opis |
| --- | --- | --- |
| POST | `/scanner/pair` | `{code}` → `{device_token}` |
| POST | `/scanner/session` | `{pin}` → `{staff_token}` (12 h) |
| POST | `/scanner/preview` | `{code}` → saldo, problemy, baner fiskalny, zakres/wykluczenia |
| POST | `/scanner/redeem` | `{code, amount?, bill_total?, pos_receipt_number, scope_confirmed?}` |
| POST | `/scanner/redeem-many` | `{codes[], bill_total, pos_receipt_number, scope_confirmed?}` — jeden rachunek, kilka voucherów (w podanej kolejności); sumy rachunku (dopłata, serwis, fiskalizacja) w odpowiedzi i na ostatniej transakcji |
| POST | `/scanner/employee` | `{code, bill_total?}` — karta pracownicza (moduł Staff): w pracy dziś, posiłki pozostałe dziś, limit rabatów, opcjonalnie wyliczenie dla kwoty rachunku |
| POST | `/scanner/employee/apply` | `{code, bill_total, pos_receipt_number}` + `Idempotency-Key` — nalicza posiłek pracowniczy i/lub rabat; zwraca kwoty i baner dla kelnera; własnej karty nie można obsłużyć bez `X-Manager-Pin` innego managera |
| POST | `/scanner/employee/check-in` | `{code}` + PIN managera (`X-Manager-Pin` albo sesja managera) — potwierdza, że pracownik jest dziś w pracy |
| POST | `/scanner/employee/benefits/{id}/void` | `{reason}` — storno świadczenia (po 15 min `X-Manager-Pin`) |
| POST | `/scanner/transactions/{id}/void` | `{reason}` (po 15 min `X-Manager-Pin`) |
| POST | `/scanner/transactions/{id}/receipt` | `{pos_receipt_number, reason}` + `X-Manager-Pin` |
| POST | `/scanner/sell`, `/scanner/paper/activate` | sprzedaż cyfrowa, aktywacja blankietu |
| POST | `/scanner/loyalty/earn`, `/scanner/loyalty/reward` | naliczenie (karta/QR/telefon), wydanie nagrody (token 60 s) |
| POST | `/scanner/identify` | uniwersalny QR klienta (Etap 4A): członkostwo + dane ważne w lokalu |
| GET | `/scanner/shift` | podsumowanie bieżącej zmiany |
| GET/POST | `/scanner/pos/bills/{nr}`, `/scanner/pos/bills/{nr}/voucher` | integracja POS (symulator; Etap 3 iD POS odłożony), walidacja `external_pos_category_ids` |

## Aplikacje natywne (Etap 4A / 4B)
| Metoda | Ścieżka | Opis |
| --- | --- | --- |
| GET | `/discover?q=&industry=&city=` | katalog sieci obecnych we wspólnej OVYLY App |
| GET | `/companies/{slug lub uuid}` | profil sieci (deep link z QR lokalu): marka, lokale, nagrody, moduły, linki do aplikacji dedykowanej |
| GET | `/employee-cards/{token}` | karta pracownicza w aplikacji (token z linku / QR w panelu → Karty pracownicze): profil sieci, kod QR karty, w pracy dziś, posiłki pozostałe dziś, limit rabatów; 404 po wydaniu nowej karty lub unieważnieniu |
| POST | `/me/memberships` (X-Tenant-ID) | dołączenie do programu ze zgodami tylko tej sieci |
| GET | `/me/history` (X-Tenant-ID) | historia zdarzeń klienta w sieci |
| POST | `/me/push-tokens` | `{token: ExponentPushToken[...], platform, tenant_id?}` — bez `tenant_id` = wspólna aplikacja, z `tenant_id` = aplikacja dedykowana |
| POST | `/me/logout` | wyrejestrowanie tokenu push i tokenu API |

QR na stolikach: `https://{root}/c/{slug}?l={lokal}` (strona otwiera aplikację lub PWA; `/.well-known/apple-app-site-association`, `/.well-known/assetlinks.json`).

## Apple Wallet web service
`webServiceURL = https://api.ovyly.pl/v1/wallet/apple`, nagłówek `Authorization: ApplePass <token>`:
`POST/DELETE /v1/devices/{device}/registrations/{passType}/{serial}`, `GET /v1/devices/{device}/registrations/{passType}?passesUpdatedSince=`,
`GET /v1/passes/{passType}/{serial}`, `POST /v1/log`.
