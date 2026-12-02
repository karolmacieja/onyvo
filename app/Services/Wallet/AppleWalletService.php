<?php

namespace App\Services\Wallet;

use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Voucher;
use App\Models\WalletPass;
use App\Support\Hosts;
use App\Support\Money;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet (.pkpass): storeCard for loyalty, coupon for vouchers. Signed with the operator's Pass Type ID
 * certificate (PKCS#12) + Apple WWDR certificate. Locations with coordinates trigger lock-screen hints nearby.
 * Updates: passes register with the web service (api host /v1/wallet/apple/...), a balance change bumps
 * last_updated_at and (with APNs configured) pushes an update.
 */
final class AppleWalletService
{
    public static function configured(): bool
    {
        $c = config('oryvo.apple_wallet');

        return ! empty($c['pass_type_id']) && ! empty($c['cert_path']) && is_file((string) $c['cert_path']) && ! empty($c['wwdr_path']);
    }

    public function forMembership(CompanyMembership $m): string
    {
        $company = $m->company;
        $pass = $this->record($company, $m->user_id, 'loyalty', $m->id);
        $fields = [
            'formatVersion' => 1,
            'storeCard' => [
                'headerFields' => [['key' => 'points', 'label' => 'PUNKTY', 'value' => (int) $m->points_balance]],
                'primaryFields' => [['key' => 'name', 'label' => $company->displayName(), 'value' => $m->user->displayName()]],
                'secondaryFields' => [['key' => 'stamps', 'label' => 'Pieczątki', 'value' => (int) $m->stamps_balance]],
                'backFields' => [['key' => 'info', 'label' => 'Program', 'value' => 'Pokaż kod przy kasie, aby zbierać punkty. '.Hosts::url(Hosts::tenant($company->slug))]],
            ],
            'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => 'ORYVO:C:'.$m->user->card_token, 'messageEncoding' => 'iso-8859-1']],
        ];

        return $this->build($company, $pass, $fields, 'Karta '.$company->displayName());
    }

    public function forVoucher(Voucher $v): string
    {
        $company = $v->company;
        $pass = $this->record($company, $v->owner_user_id, 'voucher', $v->id);
        $fields = [
            'formatVersion' => 1,
            'coupon' => [
                'primaryFields' => [['key' => 'balance', 'label' => 'SALDO', 'value' => Money::format((int) $v->balance)]],
                'secondaryFields' => [['key' => 'code', 'label' => 'Kod', 'value' => $v->code]],
                'auxiliaryFields' => $v->expires_at ? [['key' => 'exp', 'label' => 'Ważny do', 'value' => $v->expires_at->format('d.m.Y')]] : [],
            ],
            'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => 'ORYVO:V:'.$v->code_normalized, 'messageEncoding' => 'iso-8859-1']],
            'expirationDate' => $v->expires_at?->toIso8601String(),
        ];

        return $this->build($company, $pass, array_filter($fields), 'Voucher '.$company->displayName());
    }

    private function record(Company $company, ?int $userId, string $kind, int $subjectId): WalletPass
    {
        return WalletPass::firstOrCreate(
            ['company_id' => $company->id, 'platform' => 'apple', 'kind' => $kind, 'subject_id' => $subjectId],
            ['user_id' => $userId, 'serial' => (string) Str::uuid(), 'auth_token' => Str::random(40), 'last_updated_at' => now()],
        );
    }

    private function build(Company $company, WalletPass $pass, array $fields, string $description): string
    {
        if (! self::configured()) {
            throw new RuntimeException('Apple Wallet is not configured.');
        }
        $cfg = config('oryvo.apple_wallet');
        $locations = $company->locations()->whereNotNull('lat')->whereNotNull('lng')->limit(10)->get()
            ->map(fn ($l) => ['latitude' => (float) $l->lat, 'longitude' => (float) $l->lng, 'relevantText' => 'Jesteś blisko '.$l->name.' — pokaż kartę przy kasie.'])->all();
        $json = array_merge([
            'passTypeIdentifier' => $cfg['pass_type_id'], 'teamIdentifier' => $cfg['team_id'], 'serialNumber' => $pass->serial,
            'organizationName' => $company->displayName(), 'description' => $description, 'logoText' => $company->displayName(),
            'foregroundColor' => 'rgb(255,255,255)', 'backgroundColor' => $this->rgb($company->brand('primary_color', '#14232B')),
            'labelColor' => $this->rgb($company->brand('accent_color', '#45D6AF')),
            'webServiceURL' => Hosts::url(Hosts::api(), 'v1/wallet/apple'), 'authenticationToken' => $pass->auth_token,
            'locations' => $locations,
        ], $fields);

        $dir = storage_path('app/tmp/pass-'.Str::random(12));
        @mkdir($dir, 0775, true);
        $files = ['pass.json' => json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        $icon = $company->brand('icon_path') ? storage_path('app/public/'.$company->brand('icon_path')) : public_path('icons/oryvo-192.png');
        foreach (['icon.png', 'icon@2x.png', 'logo.png'] as $name) {
            $files[$name] = is_file($icon) ? (string) file_get_contents($icon) : '';
        }
        $manifest = [];
        foreach ($files as $name => $content) {
            file_put_contents($dir.'/'.$name, $content);
            $manifest[$name] = sha1($content);
        }
        file_put_contents($dir.'/manifest.json', json_encode($manifest));
        $certs = [];
        if (! openssl_pkcs12_read((string) file_get_contents($cfg['cert_path']), $certs, (string) $cfg['cert_password'])) {
            throw new RuntimeException('Cannot read the Pass Type ID certificate.');
        }
        $signed = $dir.'/signature.pem';
        openssl_pkcs7_sign($dir.'/manifest.json', $signed, $certs['cert'], $certs['pkey'], [], PKCS7_BINARY | PKCS7_DETACHED, $cfg['wwdr_path']);
        $pem = (string) file_get_contents($signed);
        $der = base64_decode(trim(preg_replace('/.*?Content-Transfer-Encoding: base64\s+|\s*------.*/s', '', $pem)));
        file_put_contents($dir.'/signature', $der);

        $zipPath = $dir.'.pkpass';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (array_merge(array_keys($files), ['manifest.json', 'signature']) as $name) {
            $zip->addFile($dir.'/'.$name, $name);
        }
        $zip->close();
        $data = (string) file_get_contents($zipPath);
        array_map('unlink', glob($dir.'/*') ?: []);
        @rmdir($dir);
        @unlink($zipPath);

        return $data;
    }

    private function rgb(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return "rgb({$r},{$g},{$b})";
    }
}
