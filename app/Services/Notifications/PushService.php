<?php

namespace App\Services\Notifications;

use App\Models\Company;
use App\Models\MessageLog;
use App\Models\NativePushToken;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Web Push to a customer's PWA installations of ONE company (subscriptions are per company origin). */
final class PushService
{
    public function subscribe(int $userId, Company $company, array $sub): PushSubscription
    {
        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', (string) $sub['endpoint'])],
            ['user_id' => $userId, 'company_id' => $company->id, 'endpoint' => $sub['endpoint'],
                'p256dh' => $sub['keys']['p256dh'] ?? '', 'auth' => $sub['keys']['auth'] ?? ''],
        );
    }

    public function hasSubscription(int $userId, Company $company): bool
    {
        return PushSubscription::where('user_id', $userId)->where('company_id', $company->id)->exists()
            || $this->nativeTokens($userId, $company)->exists();
    }

    /**
     * Native tokens that may receive this company's messages: its own white-label app, or the shared ORYVO App
     * when the company is present there.
     */
    public function nativeTokens(int $userId, Company $company)
    {
        return NativePushToken::where('user_id', $userId)->where(function ($q) use ($company) {
            $q->where('company_id', $company->id);
            if ($company->in_oryvo_app) {
                $q->orWhereNull('company_id');
            }
        });
    }

    public function registerNative(int $userId, ?Company $company, string $token, string $platform): NativePushToken
    {
        return NativePushToken::updateOrCreate(['token' => $token], ['user_id' => $userId, 'company_id' => $company?->id, 'platform' => $platform, 'last_used_at' => now()]);
    }

    /** Web Push (PWA) + native push (Expo: shared ORYVO App and white-label apps). */
    public function send(int $userId, Company $company, string $title, string $body, string $url, string $kind): int
    {
        return $this->sendWeb($userId, $company, $title, $body, $url, $kind) + $this->sendNative($userId, $company, $title, $body, $url, $kind);
    }

    private function sendNative(int $userId, Company $company, string $title, string $body, string $url, string $kind): int
    {
        $tokens = $this->nativeTokens($userId, $company)->get();
        if ($tokens->isEmpty()) {
            return 0;
        }
        $messages = $tokens->map(fn ($t) => ['to' => $t->token, 'title' => $title, 'body' => $body, 'sound' => 'default',
            'data' => ['url' => $url, 'tenant_id' => $company->uuid, 'kind' => $kind]])->values()->all();
        $http = Http::acceptJson()->timeout(15);
        if ($token = config('oryvo.expo_access_token')) {
            $http = $http->withToken($token);
        }
        $sent = 0;
        try {
            $res = $http->post('https://exp.host/--/api/v2/push/send', $messages);
            foreach ((array) $res->json('data', []) as $i => $ticket) {
                $ok = ($ticket['status'] ?? '') === 'ok';
                $sent += $ok ? 1 : 0;
                if (($ticket['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($tokens[$i])) {
                    $tokens[$i]->delete();
                }
                MessageLog::create(['company_id' => $company->id, 'channel' => 'push', 'recipient' => 'native:'.$userId, 'kind' => $kind,
                    'status' => $ok ? 'SENT' : 'FAILED', 'error' => $ok ? null : mb_substr((string) ($ticket['message'] ?? 'error'), 0, 500)]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $sent;
    }

    private function sendWeb(int $userId, Company $company, string $title, string $body, string $url, string $kind): int
    {
        $subs = PushSubscription::where('user_id', $userId)->where('company_id', $company->id)->get();
        if ($subs->isEmpty()) {
            return 0;
        }
        if (! config('oryvo.vapid.public') || ! config('oryvo.vapid.private')) {
            foreach ($subs as $s) {
                MessageLog::create(['company_id' => $company->id, 'channel' => 'push', 'recipient' => 'user:'.$userId, 'kind' => $kind, 'status' => 'SENT', 'error' => 'mock (no VAPID keys)']);
            }

            return $subs->count();
        }
        $push = new WebPush(['VAPID' => [
            'subject' => config('oryvo.vapid.subject'),
            'publicKey' => config('oryvo.vapid.public'),
            'privateKey' => config('oryvo.vapid.private'),
        ]]);
        $payload = json_encode(['title' => $title, 'body' => $body, 'url' => $url]);
        foreach ($subs as $s) {
            $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'publicKey' => $s->p256dh, 'authToken' => $s->auth]), $payload);
        }
        $sent = 0;
        try {
            foreach ($push->flush() as $report) {
                $ok = $report->isSuccess();
                $sent += $ok ? 1 : 0;
                if ($report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                }
                MessageLog::create(['company_id' => $company->id, 'channel' => 'push', 'recipient' => 'user:'.$userId, 'kind' => $kind,
                    'status' => $ok ? 'SENT' : 'FAILED', 'error' => $ok ? null : mb_substr($report->getReason(), 0, 500)]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $sent;
    }
}
