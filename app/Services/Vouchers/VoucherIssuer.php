<?php

namespace App\Services\Vouchers;

use App\Enums\TaxMode;
use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Company;
use App\Models\Location;
use App\Models\Order;
use App\Models\PaperSeries;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Models\VoucherTransaction;
use App\Services\Audit;
use App\Services\Customers\CustomerDirectory;
use App\Services\Customers\EventHistory;
use App\Services\Documents\DocumentService;
use App\Services\OperationContext;
use App\Services\Tenancy\Features;
use App\Support\Codes;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Voucher emission: stationary digital sale, paper blank activation, promo issue, online order fulfillment,
 * paper series generation. The waiter never asks "is it a gift?": the only optional step is assigning the
 * voucher to a customer account; otherwise it is a bearer voucher.
 */
final class VoucherIssuer
{
    public function __construct(
        private readonly VoucherLedger $ledger,
        private readonly CustomerDirectory $customers,
        private readonly VoucherDeliveries $deliveries,
        private readonly DocumentService $documents,
    ) {}

    /**
     * Stationary sale of a digital voucher, paid in the location (cash / card terminal).
     *
     * @param  array{template_id:int, amount?:?int, design_id?:?int, payment_method:string, recipient_email?:?string,
     *               recipient_phone?:?string, recipient_name?:?string, dedication?:?string, send_at?:?string,
     *               purchaser_email?:?string, purchaser_nip?:?string, purchaser_company?:?string,
     *               assign_to?:?string, pos_receipt_number?:?string, idempotency_key:string}  $data
     */
    public function sellStationary(OperationContext $ctx, array $data): Voucher
    {
        $this->requireFeature($ctx->company, 'vouchers.stationary');
        $location = $this->requirePhysicalLocation($ctx);
        $template = $this->template($ctx->company, (int) $data['template_id']);
        if (! $template->sold_stationary || $template->tax_mode === TaxMode::Promo) {
            throw DomainException::make('template.not_for_sale', 'Ten rodzaj vouchera nie jest sprzedawany w lokalu.');
        }
        $faceValue = $this->resolveAmount($template, $data['amount'] ?? null);
        $method = $this->paymentMethod($data['payment_method'] ?? null);
        $receipt = $template->tax_mode === TaxMode::Spv ? ReceiptValidator::assertValid($location, $data['pos_receipt_number'] ?? null) : null;
        if (empty($data['recipient_email']) && empty($data['recipient_phone'])) {
            throw DomainException::make('delivery.recipient_required', 'Podaj e-mail lub telefon, na który wyślemy voucher.');
        }
        if (! empty($data['purchaser_nip']) && ! Codes::validNip($data['purchaser_nip'])) {
            throw DomainException::make('nip.invalid', 'Nieprawidłowy NIP.');
        }

        return DB::transaction(function () use ($ctx, $data, $location, $template, $faceValue, $method, $receipt) {
            $existing = $this->voucherForKey($ctx->company, $data['idempotency_key']);
            if ($existing) {
                return $existing;
            }
            $voucher = $this->newVoucher($ctx->company, $template, [
                'channel' => Voucher::CHANNEL_STATIONARY,
                'initial_value' => $faceValue,
                'paid_amount' => $template->priceFor($faceValue),
                'issuing_location_id' => $location->id,
                'issuing_legal_entity_id' => $location->legal_entity_id,
                'voucher_design_id' => $this->design($ctx->company, $template, $data['design_id'] ?? null)?->id,
                'recipient_email' => Codes::normalizeEmail($data['recipient_email'] ?? null),
                'recipient_phone' => Codes::normalizePhone($data['recipient_phone'] ?? null),
                'recipient_name' => $data['recipient_name'] ?? null,
                'dedication' => $data['dedication'] ?? null,
                'visible_from' => $this->sendAt($data['send_at'] ?? null),
                'purchaser_email' => Codes::normalizeEmail($data['purchaser_email'] ?? null),
                'purchaser_nip' => $data['purchaser_nip'] ?? null,
            ]);
            $this->assign($ctx, $voucher, $data['assign_to'] ?? null);

            $tx = $this->ledger->record($ctx, $voucher->id, TxType::Issue, $data['idempotency_key'], fn () => [
                'amount' => $faceValue,
                'paid_amount' => $voucher->paid_amount,
                'clearing_value' => $voucher->paid_amount,
                'payment_method' => $method,
                'pos_receipt_number' => $receipt,
            ]);
            $voucher->refresh();
            $this->documents->forVoucherSale($voucher, $tx, $data['purchaser_company'] ?? null);
            $this->deliveries->scheduleInitial($voucher, $ctx);
            EventHistory::record($ctx->company, $voucher->purchaser_user_id ?? $voucher->owner_user_id, 'VOUCHER_PURCHASED', $location, $voucher, $voucher->paid_amount, ['channel' => 'STATIONARY']);
            Audit::log($ctx, 'voucher.sold', $voucher, data: ['amount' => $faceValue, 'payment' => $method]);

            return $voucher;
        });
    }

    /**
     * Activate a printed blank (GENERATED -> ACTIVE) at the moment it is sold at the counter.
     *
     * @param  array{code:string, amount?:?int, expires_at?:?string, payment_method:string, purchaser_nip?:?string,
     *               pos_receipt_number?:?string, assign_to?:?string, idempotency_key:string}  $data
     */
    public function activatePaper(OperationContext $ctx, array $data): Voucher
    {
        $this->requireFeature($ctx->company, 'vouchers.paper');
        $location = $this->requirePhysicalLocation($ctx);
        $voucher = Voucher::forCompany($ctx->company)->where('code_normalized', Voucher::normalizeCode($data['code']))->first();
        if (! $voucher) {
            throw DomainException::make('voucher.not_found', 'Nie znaleziono blankietu o tym kodzie.', 404);
        }
        if ($voucher->status !== VoucherStatus::Generated) {
            $replay = $this->voucherForKey($ctx->company, $data['idempotency_key']);
            if ($replay && $replay->id === $voucher->id) {
                return $replay;
            }
            throw DomainException::make('voucher.not_blank', 'Ten kod nie jest nieaktywnym blankietem (status: '.$voucher->status->label().').');
        }
        $faceValue = $voucher->initial_value > 0 ? (int) $voucher->initial_value : (int) ($data['amount'] ?? 0);
        if ($faceValue <= 0 && $voucher->tax_mode !== TaxMode::Promo) {
            throw DomainException::make('voucher.amount_required', 'Podaj kwotę blankietu in blanco.');
        }
        if ($voucher->template && $voucher->initial_value == 0 && ! $voucher->template->acceptsAmount($faceValue)) {
            throw DomainException::make('voucher.amount_invalid', 'Kwota spoza dozwolonego zakresu dla tego blankietu.');
        }
        $method = $voucher->tax_mode === TaxMode::Promo ? 'NONE' : $this->paymentMethod($data['payment_method'] ?? null);
        if ($voucher->tax_mode === TaxMode::Promo && ! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Aktywacja bonu konkursowego wymaga PIN-u managera.', 403);
        }
        $receipt = $voucher->tax_mode === TaxMode::Spv ? ReceiptValidator::assertValid($location, $data['pos_receipt_number'] ?? null) : null;
        $expires = ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay()
            : now()->addDays($voucher->template?->validity_days ?? 365)->endOfDay();

        return DB::transaction(function () use ($ctx, $data, $voucher, $location, $faceValue, $method, $receipt, $expires) {
            $paid = $voucher->tax_mode === TaxMode::Promo ? 0 : ($voucher->template?->priceFor($faceValue) ?? $faceValue);
            $voucher->forceFill([
                'initial_value' => $faceValue,
                'paid_amount' => $paid,
                'issuing_location_id' => $location->id,
                'issuing_legal_entity_id' => $location->legal_entity_id,
                'expires_at' => $expires,
                'purchaser_nip' => $data['purchaser_nip'] ?? null,
            ])->save();
            $this->assign($ctx, $voucher, $data['assign_to'] ?? null);
            $tx = $this->ledger->record($ctx, $voucher->id, TxType::Issue, $data['idempotency_key'], fn () => [
                'amount' => $faceValue,
                'paid_amount' => $paid,
                'clearing_value' => $voucher->tax_mode === TaxMode::Promo ? 0 : $paid,
                'payment_method' => $method,
                'pos_receipt_number' => $receipt,
                'status' => VoucherStatus::Active,
            ]);
            $voucher->refresh();
            $this->documents->forVoucherSale($voucher, $tx);
            Audit::log($ctx, 'voucher.paper_activated', $voucher, data: ['amount' => $faceValue]);

            return $voucher;
        });
    }

    /**
     * Free promotional / contest voucher (paid_amount = 0). Manager or admin only.
     *
     * @param  array{template_id:int, campaign_name:string, recipient_email?:?string, recipient_phone?:?string,
     *               recipient_name?:?string, dedication?:?string, design_id?:?int, assign_to?:?string,
     *               user_id?:?int, idempotency_key:string}  $data
     */
    public function issuePromo(OperationContext $ctx, array $data): Voucher
    {
        $this->requireFeature($ctx->company, 'vouchers.promo');
        if (! $ctx->isManager()) {
            throw DomainException::make('auth.manager_required', 'Wydanie konkursowe wymaga uprawnień managera.', 403);
        }
        $template = $this->template($ctx->company, (int) $data['template_id']);
        if ($template->tax_mode !== TaxMode::Promo) {
            throw DomainException::make('template.not_promo', 'Wybierz szablon konkursowy / promocyjny.');
        }
        if (trim((string) ($data['campaign_name'] ?? '')) === '') {
            throw DomainException::make('promo.campaign_required', 'Podaj nazwę kampanii marketingowej.');
        }
        $location = $ctx->location ?? $ctx->company->onlineLocation();

        return DB::transaction(function () use ($ctx, $data, $template, $location) {
            if ($existing = $this->voucherForKey($ctx->company, $data['idempotency_key'])) {
                return $existing;
            }
            $value = (int) ($template->face_value ?? 0);
            $voucher = $this->newVoucher($ctx->company, $template, [
                'channel' => Voucher::CHANNEL_PROMO,
                'initial_value' => $value,
                'paid_amount' => 0,
                'clearing_value' => $template->clearing_value,
                'campaign_name' => $data['campaign_name'],
                'issuing_location_id' => $location?->id,
                'issuing_legal_entity_id' => $location?->legal_entity_id,
                'voucher_design_id' => $this->design($ctx->company, $template, $data['design_id'] ?? null)?->id,
                'recipient_email' => Codes::normalizeEmail($data['recipient_email'] ?? null),
                'recipient_phone' => Codes::normalizePhone($data['recipient_phone'] ?? null),
                'recipient_name' => $data['recipient_name'] ?? null,
                'dedication' => $data['dedication'] ?? null,
            ]);
            if (! empty($data['user_id'])) {
                $voucher->owner_user_id = (int) $data['user_id'];
                $voucher->save();
            } else {
                $this->assign($ctx, $voucher, $data['assign_to'] ?? null);
            }
            $this->ledger->record($ctx, $voucher->id, TxType::Issue, $data['idempotency_key'], fn () => [
                'amount' => $value,
                'paid_amount' => 0,
                'clearing_value' => 0,
                'payment_method' => 'NONE',
                'note' => 'Kampania: '.$data['campaign_name'],
            ]);
            $voucher->refresh();
            if ($voucher->recipient_email || $voucher->recipient_phone) {
                $this->deliveries->scheduleInitial($voucher, $ctx);
            }
            Audit::log($ctx, 'voucher.promo_issued', $voucher, $data['campaign_name']);

            return $voucher;
        });
    }

    /** Create vouchers for a paid online order (idempotent per order). */
    public function fulfillOrder(Order $order): array
    {
        $company = $order->company;
        $ctx = new OperationContext($company, $order->location);
        $vouchers = [];
        foreach ($order->items as $i => $item) {
            $key = 'order:'.$order->id.':'.$i;
            if ($existing = $this->voucherForKey($company, $key)) {
                $vouchers[] = $existing;

                continue;
            }
            $vouchers[] = DB::transaction(function () use ($ctx, $order, $item, $key, $company) {
                $template = $this->template($company, (int) $item['template_id']);
                $face = (int) $item['amount'];
                $voucher = $this->newVoucher($company, $template, [
                    'channel' => Voucher::CHANNEL_ONLINE,
                    'initial_value' => $face,
                    'paid_amount' => (int) $item['price'],
                    'issuing_location_id' => $order->location_id,
                    'issuing_legal_entity_id' => $order->location->legal_entity_id,
                    'voucher_design_id' => $this->design($company, $template, $item['design_id'] ?? null)?->id,
                    'recipient_email' => Codes::normalizeEmail($item['recipient_email'] ?? null) ?? $order->buyer_email,
                    'recipient_phone' => Codes::normalizePhone($item['recipient_phone'] ?? null),
                    'recipient_name' => $item['recipient_name'] ?? null,
                    'dedication' => $item['dedication'] ?? null,
                    'visible_from' => $this->sendAt($item['send_at'] ?? null),
                    'purchaser_email' => $order->buyer_email,
                    'purchaser_nip' => $order->buyer_nip,
                    'purchaser_user_id' => $order->user_id,
                    'order_id' => $order->id,
                ]);
                if ($order->user_id && ! empty($item['for_me'])) {
                    $voucher->owner_user_id = $order->user_id;
                    $voucher->save();
                }
                $tx = $this->ledger->record($ctx, $voucher->id, TxType::Issue, $key, fn () => [
                    'amount' => $face,
                    'paid_amount' => $voucher->paid_amount,
                    'clearing_value' => $voucher->paid_amount,
                    'payment_method' => 'ONLINE',
                ]);
                $voucher->refresh();
                $this->documents->forVoucherSale($voucher, $tx, $order->buyer_company);
                $this->deliveries->scheduleInitial($voucher, $ctx);
                EventHistory::record($company, $order->user_id, 'VOUCHER_PURCHASED', $order->location, $voucher, $voucher->paid_amount, ['channel' => 'ONLINE']);

                return $voucher;
            });
        }

        return $vouchers;
    }

    /** Generate a series of printable codes in the locked GENERATED state. */
    public function generatePaperSeries(OperationContext $ctx, VoucherTemplate $template, int $quantity, ?int $faceValue, string $name): PaperSeries
    {
        $this->requireFeature($ctx->company, 'vouchers.paper');
        if ($quantity < 1 || $quantity > 5000) {
            throw DomainException::make('series.quantity', 'Seria może mieć od 1 do 5000 kodów.');
        }
        if ($template->company_id !== $ctx->company->id) {
            abort(404);
        }

        return DB::transaction(function () use ($ctx, $template, $quantity, $faceValue, $name) {
            $value = $faceValue ?? $template->face_value;
            $series = PaperSeries::create([
                'company_id' => $ctx->company->id,
                'voucher_template_id' => $template->id,
                'name' => $name,
                'quantity' => $quantity,
                'face_value' => $value,
                'created_by' => $ctx->panelUser?->id,
            ]);
            for ($i = 0; $i < $quantity; $i++) {
                $this->newVoucher($ctx->company, $template, [
                    'status' => VoucherStatus::Generated,
                    'channel' => $template->tax_mode === TaxMode::Promo ? Voucher::CHANNEL_PROMO : Voucher::CHANNEL_PAPER,
                    'initial_value' => (int) ($value ?? 0),
                    'paper_series_id' => $series->id,
                    'expires_at' => null,
                ]);
            }
            Audit::log($ctx, 'voucher.paper_series_generated', $series, data: ['quantity' => $quantity, 'face_value' => $value]);

            return $series;
        });
    }

    // ---------------------------------------------------------------------------------------------------------

    public function newVoucher(Company $company, ?VoucherTemplate $template, array $attrs): Voucher
    {
        $code = $attrs['code'] ?? $this->uniqueCode($company);
        unset($attrs['code']);
        $voucher = Voucher::create(array_merge([
            'company_id' => $company->id,
            'voucher_template_id' => $template?->id,
            'code' => Codes::pretty($code),
            'code_normalized' => Voucher::normalizeCode($code),
            'status' => VoucherStatus::Generated,
            'type' => $template?->type ?? 'MONETARY',
            'tax_mode' => $template?->tax_mode ?? TaxMode::Mpv,
            'vat_rate' => $template?->vat_rate,
            'usage_mode' => $template?->usage_mode ?? 'MULTI',
            'balance' => 0,
            'location_scope' => $template?->location_scope ?? 'ALL_LOCATIONS',
            'scope_text' => $template?->scope_text,
            'exclusions_text' => $template?->exclusions_text,
            'campaign_note' => $template?->campaign_note,
            'external_pos_category_ids' => $template?->external_pos_category_ids,
            'expires_at' => now()->addDays($template?->validity_days ?? 365)->endOfDay(),
            'public_token' => Str::random(40),
        ], $attrs));
        if ($template && $template->location_scope === 'SELECTED_LOCATIONS') {
            $voucher->locations()->sync($template->locations()->pluck('locations.id'));
        }

        return $voucher;
    }

    public function uniqueCode(Company $company): string
    {
        do {
            $code = Codes::voucher();
        } while (Voucher::where('company_id', $company->id)->where('code_normalized', $code)->exists());

        return $code;
    }

    private function assign(OperationContext $ctx, Voucher $voucher, ?string $assignTo): void
    {
        if ($assignTo === null || trim($assignTo) === '') {
            return; // bearer voucher (default)
        }
        $user = $this->customers->resolveIdentifier($ctx->company, $assignTo);
        if ($user) {
            $voucher->owner_user_id = $user->id;
            $voucher->purchaser_user_id ??= $user->id;
            $this->customers->ensureMembership($user, $ctx->company, $ctx->location, 'voucher_sale');
        } else {
            $phone = Codes::normalizePhone($assignTo);
            $email = Codes::normalizeEmail($assignTo);
            if (! $phone && ! $email) {
                throw DomainException::make('customer.not_found', 'Nie rozpoznano klienta (numer telefonu, e-mail lub kod karty).');
            }
            // Not registered yet: the voucher waits for the first login with this phone / e-mail.
            $voucher->pending_owner_phone = $phone;
            $voucher->pending_owner_email = $email;
        }
        $voucher->save();
    }

    private function template(Company $company, int $id): VoucherTemplate
    {
        $t = VoucherTemplate::forCompany($company)->whereKey($id)->first();
        if (! $t || ! $t->active) {
            throw DomainException::make('template.not_found', 'Nieznany lub nieaktywny rodzaj vouchera.', 404);
        }

        return $t;
    }

    private function design(Company $company, VoucherTemplate $template, ?int $designId): ?VoucherDesign
    {
        if ($designId) {
            $d = VoucherDesign::forCompany($company)->whereKey($designId)->first();
            if ($d && $d->isAvailableOn(now(), $template->id)) {
                return $d;
            }
            throw DomainException::make('design.unavailable', 'Wybrany wzór graficzny jest niedostępny.');
        }
        if ($template->default_design_id) {
            return VoucherDesign::find($template->default_design_id);
        }

        return VoucherDesign::forCompany($company)->where('is_default', true)->where('active', true)->first();
    }

    private function resolveAmount(VoucherTemplate $template, ?int $amount): int
    {
        $value = $template->face_value ?? $amount;
        if ($value === null || ! $template->acceptsAmount((int) $value)) {
            $range = $template->min_amount || $template->max_amount
                ? ' ('.Money::format($template->min_amount ?? 1).' – '.Money::format($template->max_amount).')' : '';
            throw DomainException::make('voucher.amount_invalid', 'Nieprawidłowa kwota vouchera'.$range.'.');
        }

        return (int) $value;
    }

    private function paymentMethod(?string $method): string
    {
        $method = strtoupper((string) $method);
        if (! in_array($method, ['CASH', 'CARD'], true)) {
            throw DomainException::make('payment.method_required', 'Wybierz formę płatności: gotówka lub terminal.');
        }

        return $method;
    }

    private function sendAt(?string $value): ?CarbonInterface
    {
        if (! $value) {
            return null;
        }
        $at = Carbon::parse($value, config('app.timezone'));

        return $at->isFuture() ? $at : null;
    }

    private function requirePhysicalLocation(OperationContext $ctx): Location
    {
        if (! $ctx->location || $ctx->location->is_virtual) {
            throw DomainException::make('location.required', 'Operacja wymaga fizycznego lokalu (sparowanego urządzenia).');
        }

        return $ctx->location;
    }

    private function requireFeature(Company $company, string $feature): void
    {
        if (! Features::enabled($company, $feature)) {
            throw DomainException::make('feature.disabled', 'Ta funkcja jest wyłączona w pakiecie sieci.', 403);
        }
    }

    private function voucherForKey(Company $company, string $key): ?Voucher
    {
        $tx = VoucherTransaction::where('company_id', $company->id)->where('idempotency_key', $key)->first();

        return $tx?->voucher;
    }

    public static function assertOwner(User $user, Voucher $voucher): void
    {
        if ($voucher->owner_user_id !== $user->id) {
            abort(404);
        }
    }
}
