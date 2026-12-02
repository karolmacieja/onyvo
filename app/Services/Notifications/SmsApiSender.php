<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** SMSAPI.pl REST adapter. */
final class SmsApiSender implements SmsSender
{
    public function send(string $phone, string $text, ?string $senderName = null): void
    {
        $res = Http::withToken((string) config('oryvo.smsapi.token'))
            ->asForm()->timeout(15)
            ->post('https://api.smsapi.pl/sms.do', [
                'to' => ltrim($phone, '+'),
                'message' => $text,
                'from' => $senderName ?: config('oryvo.smsapi.sender'),
                'format' => 'json',
                'encoding' => 'utf-8',
            ]);
        if (! $res->successful() || $res->json('error')) {
            throw new RuntimeException('SMSAPI: '.($res->json('message') ?? $res->status()));
        }
    }
}
