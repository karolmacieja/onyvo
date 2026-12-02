<?php

namespace App\Services\Notifications;

use App\Models\Company;
use App\Models\MessageLog;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * All outgoing e-mail/SMS. E-mails leave from the operator domain (vouchery@...) with the sender NAME of the
 * company brand and Reply-To set to the company address. Every attempt lands in `message_logs` (deliverability).
 */
final class Messenger
{
    public function __construct(private readonly SmsSender $sms) {}

    public function email(?Company $company, string $to, Mailable $mail, string $kind): bool
    {
        if ($company) {
            $mail->from(config('mail.from.address'), $company->displayName());
            if ($company->contact_email) {
                $mail->replyTo($company->contact_email, $company->displayName());
            }
        }
        try {
            Mail::to($to)->send($mail);
            $this->log($company, 'email', $to, $kind, 'SENT');

            return true;
        } catch (Throwable $e) {
            $this->log($company, 'email', $to, $kind, 'FAILED', $e->getMessage());
            report($e);

            return false;
        }
    }

    public function sms(?Company $company, string $phone, string $text, string $kind): bool
    {
        try {
            $this->sms->send($phone, $text, $company ? mb_substr($company->setting('sms_sender', 'OVYLY'), 0, 11) : null);
            $this->log($company, 'sms', $phone, $kind, 'SENT');

            return true;
        } catch (Throwable $e) {
            $this->log($company, 'sms', $phone, $kind, 'FAILED', $e->getMessage());

            return false;
        }
    }

    private function log(?Company $company, string $channel, string $to, string $kind, string $status, ?string $error = null): void
    {
        MessageLog::create([
            'company_id' => $company?->id, 'channel' => $channel, 'recipient' => $to,
            'kind' => $kind, 'status' => $status, 'error' => $error ? mb_substr($error, 0, 1000) : null,
        ]);
    }
}
