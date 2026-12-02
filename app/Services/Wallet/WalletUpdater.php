<?php

namespace App\Services\Wallet;

use App\Models\CompanyMembership;
use App\Models\IntegrationLog;
use App\Models\Voucher;
use App\Models\WalletPass;
use App\Models\WalletRegistration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Keeps installed wallet cards in sync after a balance change:
 *  - Apple Wallet: bump `last_updated_at`, push an empty APNs notification to every registered device; the device then
 *    fetches the new pass from our web service (`/v1/wallet/apple/v1/...`).
 *  - Google Wallet: PATCH the loyalty / gift card object balance through the Wallet REST API (service account).
 * Never breaks the money flow: failures are logged only.
 */
final class WalletUpdater
{
    /** Schedule an update after the current DB transaction commits. */
    public function touch(string $kind, int $subjectId): void
    {
        if (! WalletPass::where('kind', $kind)->where('subject_id', $subjectId)->exists()) {
            return;
        }
        DB::afterCommit(fn () => $this->push($kind, $subjectId));
    }

    public function push(string $kind, int $subjectId): void
    {
        foreach (WalletPass::where('kind', $kind)->where('subject_id', $subjectId)->get() as $pass) {
            $pass->forceFill(['last_updated_at' => now()])->save();
            try {
                $pass->platform === 'apple' ? $this->apns($pass) : $this->google($pass);
            } catch (Throwable $e) {
                IntegrationLog::create(['company_id' => $pass->company_id, 'integration' => 'wallet', 'direction' => 'out',
                    'event' => $pass->platform.'.update', 'success' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }
    }

    private function apns(WalletPass $pass): void
    {
        if (! AppleWalletService::configured()) {
            return;
        }
        $cfg = config('ovyly.apple_wallet');
        $certs = [];
        openssl_pkcs12_read((string) file_get_contents($cfg['cert_path']), $certs, (string) $cfg['cert_password']);
        $pem = tempnam(sys_get_temp_dir(), 'apns');
        file_put_contents($pem, $certs['cert'].$certs['pkey']);
        try {
            foreach (WalletRegistration::where('wallet_pass_id', $pass->id)->get() as $reg) {
                $ch = curl_init('https://api.push.apple.com/3/device/'.$reg->push_token);
                curl_setopt_array($ch, [
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}',
                    CURLOPT_HTTPHEADER => ['apns-topic: '.$cfg['pass_type_id']], CURLOPT_SSLCERT => $pem, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                ]);
                curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($status === 410) {
                    $reg->delete();
                }
                IntegrationLog::create(['company_id' => $pass->company_id, 'integration' => 'wallet', 'direction' => 'out', 'event' => 'apple.apns', 'success' => $status === 200, 'http_status' => $status]);
            }
        } finally {
            @unlink($pem);
        }
    }

    private function google(WalletPass $pass): void
    {
        if (! GoogleWalletService::configured()) {
            return;
        }
        $issuer = config('ovyly.google_wallet.issuer_id');
        if ($pass->kind === 'loyalty') {
            $m = CompanyMembership::find($pass->subject_id);
            if (! $m) {
                return;
            }
            $url = 'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/'.$issuer.'.'.$pass->serial;
            $body = ['loyaltyPoints' => ['label' => 'Punkty', 'balance' => ['int' => (int) $m->points_balance]],
                'secondaryLoyaltyPoints' => ['label' => 'Pieczątki', 'balance' => ['int' => (int) $m->stamps_balance]]];
        } else {
            $v = Voucher::find($pass->subject_id);
            if (! $v) {
                return;
            }
            $url = 'https://walletobjects.googleapis.com/walletobjects/v1/giftCardObject/'.$issuer.'.'.$pass->serial;
            $body = ['balance' => ['micros' => (int) $v->balance * 10000, 'currencyCode' => 'PLN'], 'balanceUpdateTime' => ['date' => now()->toIso8601String()],
                'state' => $v->status->isRedeemable() ? 'ACTIVE' : 'INACTIVE'];
        }
        $res = Http::withToken(GoogleWalletService::accessToken())->timeout(15)->patch($url, $body);
        IntegrationLog::create(['company_id' => $pass->company_id, 'integration' => 'wallet', 'direction' => 'out', 'event' => 'google.patch', 'success' => $res->successful(), 'http_status' => $res->status()]);
    }
}
