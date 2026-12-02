<?php

namespace App\Services\Notifications;

use App\Models\Company;
use App\Models\MessageLog;
use App\Models\PushSubscription;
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
        return PushSubscription::where('user_id', $userId)->where('company_id', $company->id)->exists();
    }

    public function send(int $userId, Company $company, string $title, string $body, string $url, string $kind): int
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
