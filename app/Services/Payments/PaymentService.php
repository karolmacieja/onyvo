<?php

namespace App\Services\Payments;

use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\IntegrationLog;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherTemplate;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherIssuer;
use App\Support\Codes;
use App\Support\Hosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Online shop checkout: order -> company's own gateway -> verified notification -> vouchers. */
final class PaymentService
{
    public const PROVIDERS = [
        'mock' => 'Testowa (bez płatności)',
        'stripe' => 'Stripe',
        'przelewy24' => 'Przelewy24',
        'tpay' => 'Tpay',
        'payu' => 'PayU',
    ];

    public function driver(string $provider): PaymentGatewayDriver
    {
        if ($provider === 'mock' && app()->environment('production') && ! config('app.debug')) {
            throw DomainException::make('gateway.mock_in_production', 'Bramka testowa jest niedostępna w produkcji.');
        }

        return match ($provider) {
            'mock' => new MockGateway,
            'stripe' => new StripeGateway,
            'przelewy24' => new Przelewy24Gateway,
            'tpay' => new TpayGateway,
            'payu' => new PayuGateway,
            default => throw DomainException::make('gateway.unknown', 'Nieobsługiwana bramka płatnicza.'),
        };
    }

    public function activeGateway(Company $company): ?PaymentGateway
    {
        return PaymentGateway::forCompany($company)->where('active', true)->orderByDesc('id')->first();
    }

    /**
     * @param  array<int, array{template_id:int, amount?:?int, design_id?:?int, recipient_name?:?string,
     *                          recipient_email?:?string, recipient_phone?:?string, dedication?:?string,
     *                          send_at?:?string, for_me?:bool}>  $items
     */
    public function createOrder(Company $company, ?User $user, array $items, array $buyer): Order
    {
        if (! Features::enabled($company, 'vouchers.online') || ! Features::enabled($company, 'payments')) {
            throw DomainException::make('feature.disabled', 'Sprzedaż online jest wyłączona.', 403);
        }
        $gateway = $this->activeGateway($company) ?? throw DomainException::make('gateway.missing', 'Sieć nie skonfigurowała bramki płatniczej.');
        $online = $company->onlineLocation() ?? throw DomainException::make('location.online_missing', 'Brak lokalu „Sklep Online”.');
        $email = Codes::normalizeEmail($buyer['email'] ?? null) ?? throw DomainException::make('buyer.email', 'Podaj poprawny e-mail.');
        if (! empty($buyer['nip']) && ! Codes::validNip($buyer['nip'])) {
            throw DomainException::make('nip.invalid', 'Nieprawidłowy NIP.');
        }
        if (empty($buyer['terms'])) {
            throw DomainException::make('terms.required', 'Zaakceptuj regulamin sprzedaży.');
        }
        if ($items === [] || count($items) > 20) {
            throw DomainException::make('order.items', 'Nieprawidłowa liczba voucherów w zamówieniu.');
        }
        $total = 0;
        $normalized = [];
        foreach ($items as $item) {
            $t = VoucherTemplate::forCompany($company)->whereKey($item['template_id'] ?? 0)->where('active', true)->where('sold_online', true)->first();
            if (! $t || $t->tax_mode->value === 'PROMO') {
                throw DomainException::make('template.not_found', 'Wybrany voucher jest niedostępny.');
            }
            $face = (int) ($t->face_value ?? ($item['amount'] ?? 0));
            if (! $t->acceptsAmount($face)) {
                throw DomainException::make('voucher.amount_invalid', 'Nieprawidłowa kwota vouchera.');
            }
            $price = $t->priceFor($face);
            $total += $price;
            $normalized[] = array_merge($item, ['template_id' => $t->id, 'amount' => $face, 'price' => $price]);
        }

        return Order::create([
            'company_id' => $company->id,
            'payment_gateway_id' => $gateway->id,
            'status' => 'PENDING',
            'location_id' => $online->id,
            'user_id' => $user?->id,
            'amount' => $total,
            'buyer_email' => $email,
            'buyer_name' => $buyer['name'] ?? null,
            'buyer_nip' => $buyer['nip'] ?? null,
            'buyer_company' => $buyer['company'] ?? null,
            'items' => $normalized,
            'terms_accepted' => true,
        ]);
    }

    public function startPayment(Order $order): string
    {
        $gateway = $order->gateway;
        $host = Hosts::tenant($order->company->slug);

        return $this->driver($gateway->provider)->start(
            $gateway,
            $order,
            Hosts::url($host, 'sklep/zamowienie/'.$order->uuid),
            Hosts::url(Hosts::api(), 'v1/webhooks/payments/'.$gateway->id),
        );
    }

    public function handleNotification(PaymentGateway $gateway, Request $request): ?Order
    {
        try {
            $result = $this->driver($gateway->provider)->handleNotification($gateway, $request);
            IntegrationLog::create(['company_id' => $gateway->company_id, 'integration' => $gateway->provider, 'direction' => 'in',
                'event' => 'payment.notification', 'success' => true]);
        } catch (Throwable $e) {
            IntegrationLog::create(['company_id' => $gateway->company_id, 'integration' => $gateway->provider, 'direction' => 'in',
                'event' => 'payment.notification', 'success' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }
        if (! $result) {
            return null;
        }
        [$uuid, $paid, $ref] = $result;
        $paidAmount = $result[3] ?? null;
        $order = Order::where('uuid', $uuid)->where('payment_gateway_id', $gateway->id)->first();
        if (! $order) {
            return null;
        }
        if ($paid && $paidAmount !== null && $paidAmount !== (int) $order->amount) {
            IntegrationLog::create(['company_id' => $gateway->company_id, 'integration' => $gateway->provider, 'direction' => 'in',
                'event' => 'payment.amount_mismatch', 'success' => false, 'message' => "Order {$order->uuid}: paid {$paidAmount}, expected {$order->amount}"]);

            return $this->markFailed($order);
        }

        return $paid ? $this->markPaid($order, $ref) : $this->markFailed($order);
    }

    /** Idempotent: a repeated notification never issues vouchers twice. */
    public function markPaid(Order $order, ?string $ref): Order
    {
        $order = DB::transaction(function () use ($order, $ref) {
            $o = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($o->status !== 'PAID') {
                $o->status = 'PAID';
                $o->paid_at = now();
                $o->gateway_ref = $ref ?? $o->gateway_ref;
                $o->save();
            }

            return $o;
        });
        app(VoucherIssuer::class)->fulfillOrder($order);

        return $order;
    }

    public function markFailed(Order $order): Order
    {
        if ($order->status === 'PENDING') {
            $order->status = 'FAILED';
            $order->save();
        }

        return $order;
    }

    public function refundVoucher(Voucher $voucher, int $amount): void
    {
        $order = Order::find($voucher->order_id);
        if (! $order || ! $order->gateway) {
            return;
        }
        try {
            $this->driver($order->gateway->provider)->refund($order->gateway, $order, $amount);
            IntegrationLog::create(['company_id' => $order->company_id, 'integration' => $order->gateway->provider, 'direction' => 'out', 'event' => 'refund', 'success' => true]);
        } catch (Throwable $e) {
            IntegrationLog::create(['company_id' => $order->company_id, 'integration' => $order->gateway->provider, 'direction' => 'out', 'event' => 'refund', 'success' => false, 'message' => mb_substr($e->getMessage(), 0, 500)]);
            throw DomainException::make('refund.gateway', 'Bramka płatnicza odrzuciła zwrot: '.$e->getMessage());
        }
    }
}
