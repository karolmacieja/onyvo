# Wdrożenie: SeoHost.pl + DirectAdmin

1. **Domena i DNS**: rekordy A dla `ovyly.pl` oraz **wildcard** `*.ovyly.pl` na IP serwera. W DirectAdmin dodaj
   domenę `ovyly.pl` i alias/wskaźnik `*.ovyly.pl` kierujący do tego samego katalogu. Certyfikat Let's Encrypt
   **wildcard** (walidacja DNS) lub Cloudflare przed serwerem.
2. **PHP 8.3** z rozszerzeniami: pdo_mysql, mbstring, intl, gd, zip, openssl, bcmath (zalecane gmp dla Web Push).
3. **Kod**: wgraj repozytorium (git lub SFTP) poza `public_html`; `public_html` → symlink/wskaźnik na `public/`.
   `composer install --no-dev --optimize-autoloader`.
4. **Baza**: MySQL/MariaDB InnoDB, kodowanie `utf8mb4_unicode_ci`. Uzupełnij `.env` (`DB_*`, `APP_KEY`,
   `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://ovyly.pl`, `OVYLY_ROOT_DOMAIN=ovyly.pl`,
   `OVYLY_URL_PORT=`, `OVYLY_URL_SCHEME=https`, `SESSION_SECURE_COOKIE=true`).
   `php artisan migrate --force` (tworzy triggery append-only księgi), `php artisan storage:link`,
   `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
   Konto operatora: `php artisan ovyly:superadmin operator@ovyly.pl "Operator"`.
5. **Cron (DirectAdmin → Cron Jobs)** — jedno zadanie co minutę:
   `* * * * * cd /home/USER/ovyly && php artisan schedule:run >> /dev/null 2>&1`
   (wysyłki prezentów, kampanie, automatyzacje 10:15, przypomnienia o rezerwacjach, zaproszenia do opinii, raporty e-mail
   06:20, nocne EXPIRE 00:05, synchronizacja ocen, rozliczenia 1. dnia miesiąca, kolejka `database`).
6. **E-mail**: SMTP konta `vouchery@ovyly.pl` (`MAIL_*`), SPF / DKIM / DMARC na domenie operatora. Nadawca =
   nazwa marki sieci, Reply-To = e-mail sieci.
7. **Dostawcy** (`.env`): `OVYLY_SMS_PROVIDER=smsapi` + `SMSAPI_TOKEN`, `OVYLY_INVOICING_PROVIDER=fakturownia`,
   `OVYLY_GOOGLE_PLACES_PROVIDER=google` + klucz, `php artisan ovyly:vapid` → `VAPID_*` (Web Push), Apple Wallet
   (certyfikat Pass Type ID .p12 + WWDR), Google Wallet (issuer id + klucz konta usługi). W produkcji dostawcy
   „mock” są odrzucane (chyba że `OVYLY_ALLOW_MOCKS=true`).
8. **Bramki płatnicze** konfiguruje każda sieć w panelu (Bramki płatnicze); adres powiadomień:
   `https://api.ovyly.pl/v1/webhooks/payments/{id}`.
9. **Własne domeny klientów** (dodatek): klient ustawia `CNAME klub.siec.pl → ovyly.pl` (`OVYLY_CNAME_TARGET`);
   w panelu „Domeny → Sprawdź”. Opcjonalnie automatyczny Domain Pointer przez API DirectAdmin
   (`DIRECTADMIN_URL`, `DIRECTADMIN_USER`, `DIRECTADMIN_LOGIN_KEY`, `DIRECTADMIN_DOMAIN`) — SSL wystawia DirectAdmin,
   albo Cloudflare for SaaS.
10. **phpMyAdmin**: tylko administracja i kopie zapasowe — `UPDATE`/`DELETE` na `voucher_transactions` są blokowane
    triggerami. Kopie: codzienny dump bazy + katalog `storage/app`.

Skalowanie: ten sam kod przenosi się 1:1 na VPS z DirectAdmin (php-fpm, Redis jako cache/kolejka:
`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis` + stały `queue:work`).
