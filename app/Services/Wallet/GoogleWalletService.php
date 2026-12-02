<?php

namespace App\Services\Wallet;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\IntegrationLog;
use App\Models\Voucher;
use App\Models\WalletPass;
use App\Support\Hosts;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Google Wallet "Save to Google Wallet" links: a JWT signed (RS256) with the operator's service account, containing
 * loyalty / gift card objects. Classes are per company (<issuer>.<company-slug>-loyalty / -gift) and carry the
 * company's branding: name, logo (icon, else logo, else the OVYLY icon), colour and a link to its guest app.
 * Google creates a class from the first JWT only, so branding changes are pushed with `syncClasses()`.
 */
final class GoogleWalletService
{
    private const API = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    public static function configured(): bool
    {
        $c = config('ovyly.google_wallet');

        return ! empty($c['issuer_id']) && ! empty($c['key_path']) && is_file((string) $c['key_path']);
    }

    public function membershipLink(CompanyMembership $m): string
    {
        $company = $m->company;
        $pass = $this->record($m->company_id, $m->user_id, 'loyalty', $m->id);

        return $this->link(['loyaltyObjects' => [array_filter([
            'id' => $this->issuer().'.'.$pass->serial,
            'classId' => $this->classId($company, 'loyalty'),
            'state' => 'ACTIVE',
            'accountId' => $m->user->card_token,
            'accountName' => $m->user->displayName(),
            'loyaltyPoints' => ['label' => 'Punkty', 'balance' => ['int' => (int) $m->points_balance]],
            'secondaryLoyaltyPoints' => ['label' => 'Pieczątki', 'balance' => ['int' => (int) $m->stamps_balance]],
            'barcode' => ['type' => 'QR_CODE', 'value' => 'OVYLY:C:'.$m->user->card_token],
            'locations' => $this->locations($company) ?: null,
        ])], 'loyaltyClasses' => [$this->loyaltyClass($company)]]);
    }

    public function voucherLink(Voucher $v): string
    {
        $company = $v->company;
        $pass = $this->record($v->company_id, $v->owner_user_id, 'voucher', $v->id);

        return $this->link(['giftCardObjects' => [array_filter([
            'id' => $this->issuer().'.'.$pass->serial, 'classId' => $this->classId($company, 'gift'), 'state' => 'ACTIVE',
            'cardNumber' => $v->code, 'balance' => ['micros' => (int) $v->balance * 10000, 'currencyCode' => 'PLN'],
            'balanceUpdateTime' => ['date' => now()->toIso8601String()],
            'barcode' => ['type' => 'QR_CODE', 'value' => 'OVYLY:V:'.$v->code_normalized, 'alternateText' => $v->code],
            'validTimeInterval' => $v->expires_at ? ['end' => ['date' => $v->expires_at->toIso8601String()]] : null,
            'locations' => $this->locations($company) ?: null,
        ])], 'giftCardClasses' => [$this->giftCardClass($company)]]);
    }

    /** Loyalty class with the company's branding (also used to update an existing class). */
    public function loyaltyClass(Company $company): array
    {
        return [
            'id' => $this->classId($company, 'loyalty'),
            'issuerName' => $company->displayName(),
            'programName' => $company->setting('loyalty.program_name') ?: 'Program lojalnościowy',
            'reviewStatus' => 'UNDER_REVIEW',
            'hexBackgroundColor' => $this->color($company),
            'programLogo' => $this->image($this->logoUrl($company), $company->displayName()),
            'linksModuleData' => $this->links($company),
            'countryCode' => 'PL',
        ];
    }

    public function giftCardClass(Company $company): array
    {
        return [
            'id' => $this->classId($company, 'gift'),
            'issuerName' => $company->displayName(),
            'merchantName' => $company->displayName(),
            'reviewStatus' => 'UNDER_REVIEW',
            'hexBackgroundColor' => $this->color($company),
            'programLogo' => $this->image($this->logoUrl($company), $company->displayName()),
            'linksModuleData' => $this->links($company),
            'allowMultipleUsersPerObject' => true,
            'countryCode' => 'PL',
        ];
    }

    /**
     * Push the current branding to classes that already exist at Google (after a logo / colour / name change).
     * Missing classes (no card saved yet) are skipped: the next "Save" link creates them. Failures are logged only.
     */
    public function syncClasses(Company $company): void
    {
        if (! self::configured() || ! WalletPass::where('company_id', $company->id)->where('platform', 'google')->exists()) {
            return;
        }
        foreach (['loyaltyClass' => $this->loyaltyClass($company), 'giftCardClass' => $this->giftCardClass($company)] as $type => $class) {
            try {
                $res = Http::withToken(self::accessToken())->timeout(15)->patch(self::API.$type.'/'.$class['id'], $class);
                if ($res->status() === 404) {
                    continue;
                }
                IntegrationLog::create(['company_id' => $company->id, 'integration' => 'wallet', 'direction' => 'out',
                    'event' => 'google.class', 'success' => $res->successful(), 'http_status' => $res->status()]);
            } catch (Throwable $e) {
                IntegrationLog::create(['company_id' => $company->id, 'integration' => 'wallet', 'direction' => 'out',
                    'event' => 'google.class', 'success' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }
    }

    /** Public HTTPS URL of the image Google shows on the card: company icon, else logo, else the OVYLY icon. */
    public function logoUrl(Company $company): string
    {
        $path = $company->brand('icon_path') ?: $company->brand('logo_path');

        return $path
            ? Hosts::url(Hosts::tenant($company->slug), 'storage/'.$path)
            : Hosts::url(Hosts::root(), 'icons/ovyly-512.png');
    }

    /** OAuth2 access token for the Wallet REST API from the service account key (JWT bearer grant). */
    public static function accessToken(): string
    {
        return Cache::remember('google-wallet-token', 3000, function () {
            $key = self::key();
            $now = now()->getTimestamp();
            $jwt = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.self::b64(json_encode(['iss' => $key['client_email'],
                'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
            openssl_sign($jwt, $sig, $key['private_key'], OPENSSL_ALGO_SHA256);
            $res = Http::asForm()->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt.'.'.self::b64($sig)]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('Google Wallet token request failed ('.$res->status().').');
            }

            return (string) $res->json('access_token');
        });
    }

    public static function moneyLabel(int $grosze): string
    {
        return Money::format($grosze);
    }

    private function record(int $companyId, ?int $userId, string $kind, int $subjectId): WalletPass
    {
        return WalletPass::firstOrCreate(['company_id' => $companyId, 'platform' => 'google', 'kind' => $kind, 'subject_id' => $subjectId],
            ['user_id' => $userId, 'serial' => str_replace('-', '', (string) Str::uuid()), 'auth_token' => Str::random(40), 'last_updated_at' => now()]);
    }

    private function link(array $payload): string
    {
        if (! self::configured()) {
            throw new RuntimeException('Google Wallet is not configured.');
        }
        $key = self::key();
        $claims = ['iss' => $key['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(), 'origins' => [], 'payload' => $payload];
        $segments = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (! openssl_sign($segments, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Cannot sign the Google Wallet JWT.');
        }

        return 'https://pay.google.com/gp/v/save/'.$segments.'.'.self::b64($sig);
    }

    private function issuer(): string
    {
        return (string) config('ovyly.google_wallet.issuer_id');
    }

    /** Class ids allow only [A-Za-z0-9._-]. */
    private function classId(Company $company, string $kind): string
    {
        return $this->issuer().'.'.preg_replace('/[^A-Za-z0-9_-]/', '-', $company->slug).'-'.$kind;
    }

    private function color(Company $company): string
    {
        $hex = (string) $company->brand('primary_color', '#14232B');

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) ? $hex : '#14232B';
    }

    private function image(string $url, string $description): array
    {
        return ['sourceUri' => ['uri' => $url], 'contentDescription' => ['defaultValue' => ['language' => 'pl', 'value' => $description]]];
    }

    private function links(Company $company): array
    {
        return ['uris' => [['uri' => Hosts::url(Hosts::tenant($company->slug)), 'description' => 'Aplikacja '.$company->displayName(), 'id' => 'app']]];
    }

    private function locations(Company $company): array
    {
        return $company->locations()->whereNotNull('lat')->whereNotNull('lng')->limit(10)->get()
            ->map(fn ($l) => ['latitude' => (float) $l->lat, 'longitude' => (float) $l->lng])->all();
    }

    private static function key(): array
    {
        $key = json_decode((string) file_get_contents((string) config('ovyly.google_wallet.key_path')), true);
        if (! is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('Invalid Google Wallet service account key.');
        }

        return $key;
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
