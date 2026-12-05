# OVYLY App (Etap 4A) i OVYLY App Individual Enterprise (Etap 4B)

Jedna baza kodu Expo / React Native (TypeScript, expo-router) — bez forków. Wariant wybierają zmienne
kompilacji (`app.config.ts`, profile w `eas.json`):

| Wariant | Ustawienia | Zachowanie |
| --- | --- | --- |
| **OVYLY App** (wspólna, 4A) | `OVYLY_TENANT_ID` puste | portfel kart wszystkich odwiedzonych sieci (`/v1/me/wallet`), katalog miejsc (`/v1/discover`, tylko sieci z włączoną obecnością w OVYLY App), uniwersalny QR klienta, skan QR lokalu / deep link `ovyly://c/{slug}` i `https://ovyly.pl/c/{slug}` przypina widok do tej sieci, przełącznik „tylko odwiedzone / pełny katalog” |
| **Aplikacja dedykowana** (4B) | `OVYLY_TENANT_ID=<uuid sieci>`, `APP_NAME`, `IOS_BUNDLE_ID`, `ANDROID_PACKAGE`, kolory, ikony | od razu karta jednej sieci, push tylko tej sieci, publikacja na kontach deweloperskich klienta (Apple Developer + D-U-N-S, Google Play) |

Funkcje: logowanie OTP (SMS / e-mail, jedno konto OVYLY), karta lojalnościowa (stały QR), punkty i pieczątki,
nagrody z dynamicznym kodem 60 s, vouchery (przypisanie kodem, QR, „podaruj znajomemu”), misje, dołączanie do
programu z osobnymi zgodami per firma, natywne powiadomienia (Expo push → `/v1/me/push-tokens`).

Karta pracownicza (moduł Staff): Konto → Karta pracownicza (w aplikacji dedykowanej: karta sieci → Konto). Pracownik
skanuje kod „Dodaj do aplikacji” z panelu (albo wkleja link `/karta-pracownicza/{token}`; ogólny skaner też go
rozpoznaje). Aplikacja trzyma w SecureStore tylko token i kod karty (QR działa bez internetu), status dnia
(w pracy, posiłki, limit rabatów) pobiera z `GET /v1/employee-cards/{token}`; po wydaniu nowej karty stara znika.
Aplikacja dedykowana przyjmuje tylko karty swojej sieci.

## Uruchomienie

```bash
npm install
```

```bash
OVYLY_API_URL=http://<IP komputera>:8000/v1 npx expo start
```

(lokalny backend: `php artisan serve --host=0.0.0.0`; nagłówek Host `api.ovyly.localhost` — na urządzeniu użyj
adresu, który rozwiązuje się do API, np. tunelu).

## Sprawdzenia

```bash
npm run typecheck
```

```bash
npx expo export --platform android
```

## Wydania (EAS)

```bash
eas build --profile ovyly --platform all
```

```bash
eas build --profile whitelabel-bistro --platform all
```

Nowa sieć Enterprise = nowy profil w `eas.json` (nazwa, identyfikatory, kolory, ikony, `OVYLY_TENANT_ID`) +
linki do sklepów w panelu operatora (Sieci → Dedykowana aplikacja). Universal links wspólnej aplikacji:
`OVYLY_APP_IOS_APP_ID` i `OVYLY_APP_ANDROID_SHA256` w `.env` backendu (pliki `/.well-known/*` na domenie głównej).
