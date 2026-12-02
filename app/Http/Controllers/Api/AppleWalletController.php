<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanyMembership;
use App\Models\Voucher;
use App\Models\WalletPass;
use App\Models\WalletRegistration;
use App\Services\Wallet\AppleWalletService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Apple Wallet web service (PassKit): devices register for updates, ask which passes changed and download the
 * latest version. Authorization header: "ApplePass <authenticationToken>" of the pass.
 */
class AppleWalletController extends Controller
{
    private function pass(Request $r, string $passType, string $serial): WalletPass
    {
        abort_unless($passType === config('oryvo.apple_wallet.pass_type_id'), 404);
        $pass = WalletPass::where('platform', 'apple')->where('serial', $serial)->firstOrFail();
        abort_unless(hash_equals($pass->auth_token, (string) preg_replace('/^ApplePass\s+/', '', (string) $r->header('Authorization'))), 401);

        return $pass;
    }

    public function register(Request $r, string $device, string $passType, string $serial)
    {
        $pass = $this->pass($r, $passType, $serial);
        $token = (string) $r->input('pushToken');
        abort_if($token === '', 400);
        $reg = WalletRegistration::updateOrCreate(['wallet_pass_id' => $pass->id, 'device_library_id' => $device], ['push_token' => $token]);

        return response('', $reg->wasRecentlyCreated ? 201 : 200);
    }

    public function unregister(Request $r, string $device, string $passType, string $serial)
    {
        $pass = $this->pass($r, $passType, $serial);
        WalletRegistration::where('wallet_pass_id', $pass->id)->where('device_library_id', $device)->delete();

        return response('', 200);
    }

    public function serials(Request $r, string $device, string $passType)
    {
        abort_unless($passType === config('oryvo.apple_wallet.pass_type_id'), 404);
        $since = $r->query('passesUpdatedSince');
        $passes = WalletPass::whereIn('id', WalletRegistration::where('device_library_id', $device)->pluck('wallet_pass_id'))
            ->when($since, fn ($q) => $q->where('last_updated_at', '>', Carbon::createFromTimestamp((int) $since)))->get();
        if ($passes->isEmpty()) {
            return response('', 204);
        }

        return ['serialNumbers' => $passes->pluck('serial')->values(), 'lastUpdated' => (string) $passes->max(fn ($p) => $p->last_updated_at?->getTimestamp() ?? 0)];
    }

    public function latest(Request $r, string $passType, string $serial, AppleWalletService $wallet)
    {
        $pass = $this->pass($r, $passType, $serial);
        $data = $pass->kind === 'loyalty'
            ? $wallet->forMembership(CompanyMembership::with('user', 'company')->findOrFail($pass->subject_id))
            : $wallet->forVoucher(Voucher::with('company')->findOrFail($pass->subject_id));

        return response($data, 200, ['Content-Type' => 'application/vnd.apple.pkpass', 'Last-Modified' => $pass->last_updated_at?->toRfc7231String()]);
    }

    public function log(Request $r)
    {
        foreach ((array) $r->input('logs', []) as $line) {
            Log::info('[apple-wallet] '.mb_substr((string) $line, 0, 500));
        }

        return response('', 200);
    }
}
