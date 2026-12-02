<?php

namespace App\Services\Wallet;

use App\Models\CompanyMembership;
use App\Models\Voucher;
use App\Models\WalletPass;
use App\Support\Money;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Google Wallet "Save to Google Wallet" links: a JWT signed (RS256) with the operator's service account, containing
 * loyalty / gift card objects created on the fly. Classes are named <issuer>.<company-slug>-loyalty / -gift.
 */
final class GoogleWalletService
{
    public static function configured(): bool
    {
        $c = config('oryvo.google_wallet');

        return ! empty($c['issuer_id']) && ! empty($c['key_path']) && is_file((string) $c['key_path']);
    }

    public function membershipLink(CompanyMembership $m): string
    {
        $company = $m->company;
        $issuer = config('oryvo.google_wallet.issuer_id');
        $pass = $this->record($m->company_id, $m->user_id, 'loyalty', $m->id);

        return $this->link(['loyaltyObjects' => [[
            'id' => $issuer.'.'.$pass->serial,
            'classId' => $issuer.'.'.$company->slug.'-loyalty',
            'state' => 'ACTIVE',
            'accountId' => $m->user->card_token,
            'accountName' => $m->user->displayName(),
            'loyaltyPoints' => ['label' => 'Punkty', 'balance' => ['int' => (int) $m->points_balance]],
            'secondaryLoyaltyPoints' => ['label' => 'Pieczątki', 'balance' => ['int' => (int) $m->stamps_balance]],
            'barcode' => ['type' => 'QR_CODE', 'value' => 'ORYVO:C:'.$m->user->card_token],
            'locations' => $company->locations()->whereNotNull('lat')->limit(10)->get()->map(fn ($l) => ['latitude' => (float) $l->lat, 'longitude' => (float) $l->lng])->all(),
        ]]], [['loyaltyClasses' => [[
            'id' => $issuer.'.'.$company->slug.'-loyalty', 'issuerName' => $company->displayName(), 'programName' => $company->setting('loyalty.program_name', 'Program lojalnościowy'),
            'reviewStatus' => 'UNDER_REVIEW', 'hexBackgroundColor' => $company->brand('primary_color', '#14232B'),
            'programLogo' => ['sourceUri' => ['uri' => url('/icons/oryvo-512.png')]],
        ]]]]);
    }

    public function voucherLink(Voucher $v): string
    {
        $company = $v->company;
        $issuer = config('oryvo.google_wallet.issuer_id');
        $pass = $this->record($v->company_id, $v->owner_user_id, 'voucher', $v->id);

        return $this->link(['giftCardObjects' => [[
            'id' => $issuer.'.'.$pass->serial, 'classId' => $issuer.'.'.$company->slug.'-gift', 'state' => 'ACTIVE',
            'cardNumber' => $v->code, 'balance' => ['micros' => (int) $v->balance * 10000, 'currencyCode' => 'PLN'],
            'balanceUpdateTime' => ['date' => now()->toIso8601String()],
            'barcode' => ['type' => 'QR_CODE', 'value' => 'ORYVO:V:'.$v->code_normalized, 'alternateText' => $v->code],
            'validTimeInterval' => $v->expires_at ? ['end' => ['date' => $v->expires_at->toIso8601String()]] : null,
        ]]], [['giftCardClasses' => [[
            'id' => $issuer.'.'.$company->slug.'-gift', 'issuerName' => $company->displayName(), 'merchantName' => $company->displayName(),
            'reviewStatus' => 'UNDER_REVIEW', 'hexBackgroundColor' => $company->brand('primary_color', '#14232B'),
        ]]]]);
    }

    private function record(int $companyId, ?int $userId, string $kind, int $subjectId): WalletPass
    {
        return WalletPass::firstOrCreate(['company_id' => $companyId, 'platform' => 'google', 'kind' => $kind, 'subject_id' => $subjectId],
            ['user_id' => $userId, 'serial' => str_replace('-', '', (string) Str::uuid()), 'auth_token' => Str::random(40), 'last_updated_at' => now()]);
    }

    private function link(array $objects, array $classes): string
    {
        if (! self::configured()) {
            throw new RuntimeException('Google Wallet is not configured.');
        }
        $key = json_decode((string) file_get_contents(config('oryvo.google_wallet.key_path')), true);
        $payload = array_merge($objects, ...$classes);
        $claims = ['iss' => $key['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(), 'origins' => [], 'payload' => $payload];
        $b64 = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $segments = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if (! openssl_sign($segments, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Cannot sign the Google Wallet JWT.');
        }

        return 'https://pay.google.com/gp/v/save/'.$segments.'.'.$b64($sig);
    }

    public static function moneyLabel(int $grosze): string
    {
        return Money::format($grosze);
    }
}
