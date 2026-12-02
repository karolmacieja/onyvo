<?php

namespace App\Services\Notifications;

interface SmsSender
{
    /** @throws \RuntimeException on delivery failure */
    public function send(string $phone, string $text, ?string $senderName = null): void;
}
