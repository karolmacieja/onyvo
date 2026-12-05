# CLAUDE.md

OVYLY: multi-tenant SaaS (vouchers, loyalty, Google reviews, bookings, CRM, marketing) for networks of venues.
Product docs: `README.md`, `docs/architecture.md`, `docs/deployment.md`, `docs/api.md`, `docs/backlog-status.md`.
Keep this file and `docs/backlog-status.md` up to date when architecture, conventions or scope change.

## Stack
- PHP 8.3, Laravel 13, MySQL/MariaDB InnoDB (required: ledger triggers, `SELECT ... FOR UPDATE`).
- Blade + plain CSS (`public/css/ovyly.css`) + small vanilla JS (`public/js/*.js`). No build step (shared hosting).
- dompdf (PDF, DejaVu fonts for Polish), openspout (XLSX), chillerlan/php-qrcode, Sanctum (customer API tokens),
  minishlink/web-push.

## Commands
```bash
php artisan migrate:fresh --seed   # demo data (see README)
php artisan test                   # MariaDB database ovyly_test (phpunit.xml)
vendor/bin/pint                    # formatting
php artisan schedule:run           # cron every minute in production (see routes/console.php)
cd mobile && npm run typecheck     # native app
```

## Hosts and routing (`bootstrap/app.php`)
- `api.{root}/v1` → `routes/api.php`; `panel.{root}` → `routes/panel.php`; `skaner.{root}` → `routes/scanner.php`;
  `{root}` → `routes/marketing.php`; any other host → tenant (`ResolveTenant`: `{slug}.{root}` or ACTIVE `Domain`)
  with `routes/tenant.php` and the same API under `/api/v1`.
- Domain groups are registered before the catch-all tenant group. Reserved slugs: `config/ovyly.php`.
- Links between hosts: `App\Support\Hosts::url(Hosts::panel(), '/path')`.

## Roadmap
Stages 1, 2, 4A, 4B, 5 and the Staff add-on module implemented. Stage 3 (native iD POS integration) is POSTPONED, not dropped: the owner will come back to it.
Keep the platform POS-agnostic and build iD POS later as a `PosProvider` implementation (interface, `/v1/scanner/pos/*`
endpoints, `pos_connections`, `external_pos_category_ids` and the simulator are already in place).
Payment gateways: mock, Stripe, Przelewy24, Tpay, PayU (`app/Services/Payments`).

## Core rules
- Money is integer grosze everywhere (`App\Support\Money`). Never floats.
- Voucher balances change ONLY through `VoucherLedger::record()` (append-only `voucher_transactions`, DB triggers
  forbid UPDATE/DELETE, row lock on the voucher, idempotency key unique per company). Corrections are new rows
  (VOID, REFUND, EXPIRE, receipt corrections in `receipt_corrections`).
- Loyalty balances change only through `LoyaltyService::record()` (append-only `loyalty_transactions`).
- Global identity (`users`) vs per-company `company_memberships` (balances, consents, CRM). A company sees a
  customer only after a membership exists. Consents are per company and channel; history in `consent_logs`.
- Every interaction is also written to `customer_events` (`EventHistory::record`).
- Tenant isolation: query tenant data with `Model::forCompany($company)`; panel controllers use
  `PanelController::company()` and `location()` (managers are limited to their locations). Never find by id alone.
- Feature flags: `Features::enabled($company, 'module.sub')`. Level 1 = `entitled_modules` (SuperAdmin),
  level 2 = `disabled_features` (company admin). Use the `feature:` middleware on routes; switching off never deletes data.
- Business errors: throw `App\Exceptions\DomainException::make(key, polish message, status)`. Rendered as JSON for
  API, flash error for web.
- Operations carry an `OperationContext` (company, location, device, staff, panel user, shift, manager escalation);
  sensitive actions write `Audit::log()`.
- Scanner rules: waiter void within 15 min, then manager PIN; receipt number mandatory and validated
  (`ReceiptValidator`); waiter never asks "gift or for you" — only optional `assign_to`.
- Redemption follows the voucher's sale rules: SINGLE is always used in full; a rest above the bill becomes
  `service_amount` added to the bill (no limit, no guest consent/notification; PROMO rests just lapse). MULTI never
  takes more than the bill; the rest stays on the balance. Several vouchers on one bill (`redeemMany`, scanner
  `/rachunek`) share `redemption_group`; bill totals live on the group's last row; storno voids the whole group.
  Fiscal maths in `FiscalHints::settle`.
- Staff add-on module (`Module::Staff`, feature `staff`): employee cards on `staff_members` (group + `card_code`
  `P-XXXX-XXXX`, QR `OVYLY:E:{code}`, secret phone link `/karta-pracownicza/{token}` on the tenant host). Rules per
  `EmployeeGroup`; "at work today" = `employee_attendance` row (SCHEDULE from the panel grid, PIN on scanner/API login,
  MANAGER check-in). `EmployeeBenefits::apply` (row lock on the employee): meal up to the allowance while meals are
  left today, then the on-duty discount on the rest; off duty the off-duty discount; the monthly limit caps discounts
  only. Append-only `employee_benefits` (DB triggers, VOID rows). Nobody serves their own card without another
  manager's PIN. Native app: `mobile/app/employee/*` + `src/employee.ts` (stores token + code, reads
  `GET /v1/employee-cards/{token}`); entry from Konto (shared app) / the company Konto tab (white-label).
- External integrations behind interfaces with mocks (SMS, invoicing, Places, POS, payment gateways); mocks are
  refused in production unless `OVYLY_ALLOW_MOCKS=true`.
- UI text is Polish; code, identifiers and comments in English.
- UI look: one design system in `public/css/ovyly.css` (Plus Jakarta Sans, Lucide icons via `<x-icon>`). Never show raw codes
  to users: use `App\Support\Labels` (statuses via `<x-status>`, voucher/loyalty tx, events, audit actions, channels).
- Guest app bottom bar (`layouts/tenant.blade.php`): max 5 items, the loyalty card (`/karta`) always in the middle; extra
  sections live in segmented tabs (`tenant/_tabs-*.blade.php`) or the `/konto` menu.
  The native app follows the same rule (`mobile/src/tabbar.tsx`: company screen tabs, shared-app `AppBar` with own QR
  in the middle).
- Marketing site and decks present the platform through all nine modules under their English names (Vouchers, Rewards,
  Reviews, Bookings, CRM, Marketing, Analytics, Payments, Integrations); tagline "Every interaction creates value.".
  Staff is shown separately as an add-on (landing card `#m-staff` under the module grid).
- Blade gotcha: a directive glued to a word (`zł@endif`) is not parsed — always put a space before `@`.

## Layout
```
app/Enums                 Module (feature flags), VoucherStatus, TaxMode, VoucherType, TxType
app/Models                Eloquent models (BelongsToCompany, AppendOnly traits)
app/Services/Vouchers     ledger, issuer, redeemer, lifecycle (refund/expire), ownership, deliveries, renderer, importer, clearing
app/Services/Staff        employee cards: benefits, attendance, schedule (module Staff)
app/Services/Loyalty      loyalty ledger, dynamic 60 s tokens, missions, contests
app/Services/...          Customers (identity, OTP), Payments (gateways), Documents (notes/invoices), Reviews,
                          Notifications, Wallet, Billing (pricing, KPI), Scanner (devices, PINs, shifts), Pos, Bookings, Crm, Marketing, Tenancy
app/Reports               report framework (3 audiences) + exporter (print/PDF/XLSX/CSV)
app/Panel/Crud            declarative CRUD resources for simple panel screens
app/Http/Controllers      Panel, Operator, Scanner, Tenant, Api, Marketing
resources/views           layouts, panel, operator, scanner, tenant, marketing, reports, vouchers (design), documents, mail
mobile/                   Expo / React Native app: shared OVYLY App (4A) + white-label builds (4B) via app.config.ts env / eas.json
tests/Feature             engine, loyalty, shop/import, API, smoke (all pages); tests/Support/Fixtures.php
```
