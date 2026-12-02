<?php

namespace App\Services\Vouchers;

use App\Exceptions\DomainException;
use App\Mail\BrandedMail;
use App\Models\Voucher;
use App\Models\VoucherDelivery;
use App\Services\Audit;
use App\Services\Notifications\Messenger;
use App\Services\OperationContext;
use App\Support\Codes;
use App\Support\Hosts;
use App\Support\Money;
use App\Support\Qr;
use Carbon\Carbon;

/** E-mail/SMS delivery of digital vouchers (immediately or on the chosen date) and "change address & resend". */
final class VoucherDeliveries
{
    public function __construct(private readonly Messenger $messenger, private readonly VoucherRenderer $renderer) {}

    public function scheduleInitial(Voucher $voucher, OperationContext $ctx): void
    {
        $at = $voucher->visible_from && $voucher->visible_from->isFuture() ? $voucher->visible_from : now();
        foreach (['email' => $voucher->recipient_email, 'sms' => $voucher->recipient_phone] as $channel => $to) {
            if (! $to) {
                continue;
            }
            $d = VoucherDelivery::create([
                'company_id' => $voucher->company_id,
                'voucher_id' => $voucher->id,
                'channel' => $channel,
                'recipient' => $to,
                'scheduled_at' => $at,
                'staff_member_id' => $ctx->staff?->id,
                'panel_user_id' => $ctx->panelUser?->id,
            ]);
            if (! $at->isFuture()) {
                $this->deliver($d);
            }
        }
        // Purchaser gets a confirmation when the voucher goes to someone else / later.
        if ($voucher->purchaser_email && $voucher->purchaser_email !== $voucher->recipient_email) {
            $this->messenger->email($voucher->company, $voucher->purchaser_email, new BrandedMail(
                $voucher->company,
                'Potwierdzenie zakupu vouchera — '.$voucher->company->displayName(),
                'Dziękujemy za zakup vouchera',
                [
                    'Wartość: '.Money::format((int) $voucher->initial_value),
                    'Kod (końcówka): '.$voucher->maskedCode(),
                    $voucher->visible_from ? 'Wysyłka do obdarowanego: '.$voucher->visible_from->format('d.m.Y H:i') : 'Voucher został wysłany do odbiorcy.',
                ],
            ), 'voucher_purchase_confirmation');
        }
    }

    /** Scheduler: deliveries whose time has come. */
    public function sendDue(): int
    {
        $n = 0;
        VoucherDelivery::query()->where('status', 'SCHEDULED')->where('scheduled_at', '<=', now())->where('attempts', '<', 5)
            ->with('voucher.company')->chunkById(100, function ($items) use (&$n) {
                foreach ($items as $d) {
                    $this->deliver($d);
                    $n++;
                }
            });

        return $n;
    }

    public function deliver(VoucherDelivery $d): bool
    {
        $voucher = $d->voucher;
        $company = $voucher->company;
        $url = Hosts::url(Hosts::tenant($company->slug), 'v/'.$voucher->public_token);
        $d->attempts++;
        if ($d->channel === 'email') {
            $ok = $this->messenger->email($company, $d->recipient, new BrandedMail(
                $company,
                'Twój voucher — '.$company->displayName(),
                $voucher->recipient_name ? 'Voucher dla: '.$voucher->recipient_name : 'Otrzymujesz voucher',
                array_filter([
                    $voucher->dedication ? '„'.$voucher->dedication.'”' : null,
                    'Wartość: '.($voucher->type->value === 'ITEM_PACKAGE' ? ($voucher->template?->name ?? 'pakiet') : Money::format((int) $voucher->initial_value)),
                    'Kod: '.$voucher->code,
                    $voucher->expires_at ? 'Ważny do: '.$voucher->expires_at->format('d.m.Y') : null,
                    'Pokaż kod QR obsłudze przy płatności. Voucher możesz też dodać do swojego konta w aplikacji.',
                ]),
                $url,
                'Otwórz voucher',
                [['name' => 'voucher-'.$voucher->code_normalized.'.pdf', 'data' => $this->renderer->pdf($voucher)]],
                Qr::svg('OVYLY:V:'.$voucher->code_normalized),
            ), 'voucher');
        } else {
            $ok = $this->messenger->sms($company, $d->recipient,
                $company->displayName().': otrzymujesz voucher '.Money::format((int) $voucher->initial_value).'. Kod: '.$voucher->code.'. '.$url,
                'voucher');
        }
        $d->status = $ok ? 'SENT' : ($d->attempts >= 5 ? 'FAILED' : 'SCHEDULED');
        $d->sent_at = $ok ? now() : null;
        $d->error = $ok ? null : 'delivery failed';
        if (! $ok) {
            $d->scheduled_at = now()->addMinutes(5 * $d->attempts);
        }
        $d->save();

        return $ok;
    }

    public function sendNow(Voucher $voucher, string $channel, string $to, ?OperationContext $ctx = null, bool $resend = false): VoucherDelivery
    {
        $d = VoucherDelivery::create([
            'company_id' => $voucher->company_id, 'voucher_id' => $voucher->id, 'channel' => $channel,
            'recipient' => $to, 'scheduled_at' => now(), 'is_resend' => $resend,
            'staff_member_id' => $ctx?->staff?->id, 'panel_user_id' => $ctx?->panelUser?->id,
        ]);
        $this->deliver($d);

        return $d->refresh();
    }

    /**
     * "Zmień e-mail i wyślij ponownie": waiter within 15 minutes of the sale, manager without a time limit,
     * only while the voucher has no transactions other than its issue.
     */
    public function changeAndResend(OperationContext $ctx, Voucher $voucher, ?string $email, ?string $phone): VoucherDelivery
    {
        if ($voucher->company_id !== $ctx->company->id) {
            abort(404);
        }
        if (! $voucher->status->isRedeemable() || $voucher->transactions()->where('type', '!=', 'ISSUE')->exists()) {
            throw DomainException::make('resend.used', 'Voucher był już używany — zmiana adresu niedostępna.');
        }
        $issuedAt = $voucher->transactions()->where('type', 'ISSUE')->value('created_at');
        $window = (int) config('ovyly.vouchers.waiter_resend_minutes', 15);
        if (! $ctx->isManager() && $issuedAt && Carbon::parse($issuedAt)->lt(now()->subMinutes($window))) {
            throw DomainException::make('auth.manager_required', "Po {$window} minutach zmiana adresu wymaga managera.", 403);
        }
        $email = Codes::normalizeEmail($email);
        $phone = Codes::normalizePhone($phone);
        if (! $email && ! $phone) {
            throw DomainException::make('delivery.recipient_required', 'Podaj poprawny e-mail lub numer telefonu.');
        }
        $old = ['email' => $voucher->recipient_email, 'phone' => $voucher->recipient_phone];
        $voucher->deliveries()->where('status', 'SCHEDULED')->update(['status' => 'CANCELLED']);
        $voucher->recipient_email = $email ?? $voucher->recipient_email;
        $voucher->recipient_phone = $phone ?? $voucher->recipient_phone;
        $voucher->save();
        Audit::log($ctx, 'voucher.resent', $voucher, null, ['old' => $old, 'new' => ['email' => $email, 'phone' => $phone]]);

        return $this->sendNow($voucher, $email ? 'email' : 'sms', $email ?? $phone, $ctx, true);
    }
}
