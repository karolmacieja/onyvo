# ORYVO — Customer Experience & Business Platform

*Every interaction creates value.*

Multi-tenant SaaS dla sieci lokali (gastronomia, hotele, beauty, fitness, usługi): vouchery i karty podarunkowe,
program lojalnościowy z PWA i Apple/Google Wallet, opinie Google, rezerwacje, CRM, kampanie, raporty i
dwupoziomowy clearing. Zbudowany według specyfikacji „ORYVO — Specyfikacja platformy” i arkusza
„Plan wdrożenia i macierz funkcji”.

- Właściciel systemu: KAEM GROUP KAROL MACIEJA · Autor: Code and Reach Studio
- Stos: PHP 8.3 + Laravel 13, MySQL/MariaDB (InnoDB), Blade + czysty JS (bez kroku budowania), dompdf, openspout,
  php-qrcode, Sanctum, web-push — działa na hostingu współdzielonym SeoHost.pl / DirectAdmin.

## Hosty

| Host | Rola |
| --- | --- |
| `oryvo.pl` | strona ofertowa B2B, cennik, formularz demo |
| `panel.oryvo.pl` | Panel Operatora (SuperAdmin) + ORYVO Business (Admin Sieci, Manager Lokalu) |
| `skaner.oryvo.pl` | skaner kelnerski (parowanie urządzenia + PIN) |
| `api.oryvo.pl/v1` | REST API ORYVO Core (PWA, skaner, POS, aplikacje natywne, white-label) |
| `{siec}.oryvo.pl`, własne domeny | sklep z voucherami + aplikacja PWA gości danej sieci (`/api/v1` same-origin) |

## Szybki start (lokalnie)

```bash
composer install
```

```bash
cp .env.example .env && php artisan key:generate
```

Utwórz bazę MySQL/MariaDB `oryvo` (użytkownik/hasło w `.env`), następnie:

```bash
php artisan migrate --seed
```

```bash
php artisan storage:link && php artisan serve --host=0.0.0.0 --port=8000
```

Otwórz `http://oryvo.localhost:8000`, `http://panel.oryvo.localhost:8000`, `http://skaner.oryvo.localhost:8000`,
`http://bistro.oryvo.localhost:8000` (Chrome/Firefox rozwiązują `*.localhost` same).

Konta demo (hasło `Haslo12345!`): `operator@oryvo.pl` (SuperAdmin), `owner@bistro.demo` (właściciel),
`manager@bistro.demo` (manager Bistro Centrum), `owner@kawiarnia.demo`. PIN-y w skanerze (Bistro Centrum):
kelner `2580`, manager `7391`. Kod parowania urządzenia generuje panel → Urządzenia. Kod OTP w trybie lokalnym
jest pokazywany na ekranie logowania aplikacji gościa. Bramka płatnicza demo jest testowa (przycisk „Zapłać”).

## Testy

Testy działają na MySQL/MariaDB (baza `oryvo_test`, triggery księgi, blokady wierszy):

```bash
php artisan test
```

## Dokumentacja

- `docs/architecture.md` — architektura, model danych, księga, clearing, bezpieczeństwo
- `docs/deployment.md` — wdrożenie na SeoHost.pl / DirectAdmin (wildcard DNS/SSL, cron, domeny klientów)
- `docs/api.md` — REST API v1
- `docs/backlog-status.md` — status funkcji F-01…F-53 z arkusza wdrożenia
- `mobile/README.md` — aplikacja natywna ORYVO App (4A) i aplikacje dedykowane (4B)
- `CLAUDE.md` — konwencje dla dalszego rozwoju
