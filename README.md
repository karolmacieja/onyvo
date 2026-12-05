# OVYLY — Customer Experience & Business Platform

*Every interaction creates value.*

Multi-tenant SaaS dla sieci lokali (gastronomia, hotele, beauty, fitness, usługi): vouchery i karty podarunkowe,
program lojalnościowy z PWA i Apple/Google Wallet, opinie Google, rezerwacje, CRM, kampanie, raporty i
dwupoziomowy clearing. Zbudowany według specyfikacji „OVYLY — Specyfikacja platformy” i arkusza
„Plan wdrożenia i macierz funkcji”.

- Właściciel systemu: KAEM GROUP KAROL MACIEJA · Autor: Code and Reach Studio
- Stos: PHP 8.3 + Laravel 13, MySQL/MariaDB (InnoDB), Blade + czysty JS (bez kroku budowania), dompdf, openspout,
  php-qrcode, Sanctum, web-push — działa na hostingu współdzielonym SeoHost.pl / DirectAdmin.

## Hosty

| Host | Rola |
| --- | --- |
| `ovyly.pl` | strona ofertowa B2B, cennik, formularz demo |
| `panel.ovyly.pl` | Panel Operatora (SuperAdmin) + OVYLY Business (Admin Sieci, Manager Lokalu) |
| `skaner.ovyly.pl` | skaner kelnerski (parowanie urządzenia + PIN) |
| `api.ovyly.pl/v1` | REST API OVYLY Core (PWA, skaner, POS, aplikacje natywne, white-label) |
| `{siec}.ovyly.pl`, własne domeny | sklep z voucherami + aplikacja PWA gości danej sieci (`/api/v1` same-origin) |

## Szybki start (lokalnie)

```bash
composer install
```

```bash
cp .env.example .env && php artisan key:generate
```

Utwórz bazę MySQL/MariaDB `ovyly` (użytkownik/hasło w `.env`), następnie:

```bash
php artisan migrate --seed
```

```bash
php artisan storage:link && php artisan serve --host=0.0.0.0 --port=8000
```

Otwórz `http://ovyly.localhost:8000`, `http://panel.ovyly.localhost:8000`, `http://skaner.ovyly.localhost:8000`,
`http://bistro.ovyly.localhost:8000` (Chrome/Firefox rozwiązują `*.localhost` same).

Konta demo (hasło `Haslo12345!`): `operator@ovyly.pl` (SuperAdmin), `owner@bistro.demo` (właściciel),
`manager@bistro.demo` (manager Bistro Centrum), `owner@kawiarnia.demo`. PIN-y w skanerze (Bistro Centrum):
kelner `2580`, manager `7391`. Karty pracownicze demo (moduł Staff): Jan Kelner (grupa Sala) i Marek Kucharz
(grupa Kuchnia, w grafiku na dni robocze tego tygodnia) — kody w panelu → Karty pracownicze. Kod parowania urządzenia generuje panel → Urządzenia. Kod OTP w trybie lokalnym
jest pokazywany na ekranie logowania aplikacji gościa. Bramka płatnicza demo jest testowa (przycisk „Zapłać”).

## Testy

Testy działają na MySQL/MariaDB (baza `ovyly_test`, triggery księgi, blokady wierszy):

```bash
php artisan test
```

## Dokumentacja

- `docs/architecture.md` — architektura, model danych, księga, clearing, bezpieczeństwo
- `docs/deployment.md` — wdrożenie na SeoHost.pl / DirectAdmin (wildcard DNS/SSL, cron, domeny klientów)
- `docs/api.md` — REST API v1
- `docs/backlog-status.md` — status funkcji F-01…F-53 z arkusza wdrożenia
- `mobile/README.md` — aplikacja natywna OVYLY App (4A) i aplikacje dedykowane (4B)
- `CLAUDE.md` — konwencje dla dalszego rozwoju
