<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Log;

/** Local/test SMS: stored in memory (tests) and written to the log. */
final class MockSmsSender implements SmsSender
{
    /** @var array<int, array{phone:string, text:string}> */
    public static array $sent = [];

    public function send(string $phone, string $text, ?string $senderName = null): void
    {
        if (str_contains($phone, '000000000')) {
            throw new \RuntimeException('Mock SMS failure');
        }
        self::$sent[] = ['phone' => $phone, 'text' => $text];
        Log::info('[mock-sms] '.$phone.': '.$text);
    }
}
