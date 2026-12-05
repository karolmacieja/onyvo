<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\EmployeeBenefit;
use App\Models\LocationStaff;
use App\Models\Voucher;
use App\Reports\Location\ShiftCashReport;
use App\Reports\ReportContext;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\LoyaltyService;
use App\Services\OperationContext;
use App\Services\Pos\PosProvider;
use App\Services\Scanner\DeviceService;
use App\Services\Scanner\ShiftService;
use App\Services\Staff\EmployeeBenefits;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherRedeemer;
use App\Support\Codes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Scanner / POS API. Auth: `X-Device-Token` (paired device) + `X-Staff-Token` (from POST /scanner/session with a PIN).
 * Optional `X-Manager-Pin` escalates one call (void after 15 min, corrections, promo). `Idempotency-Key` header or
 * `idempotency_key` field makes every money operation safe to retry.
 */
class ScannerApiController extends Controller
{
    private function device(): Device
    {
        return app('scannerDevice');
    }

    public function pair(Request $r, DeviceService $svc)
    {
        $p = $svc->pair((string) $r->validate(['code' => ['required', 'string']])['code'], $r->userAgent());

        return response()->json(['device_token' => $p['token'], 'location' => ['id' => $p['device']->location_id, 'name' => $p['device']->location->name],
            'tenant_id' => $p['device']->location->company->uuid], 201);
    }

    public function session(Request $r, DeviceService $svc)
    {
        $ls = $svc->authenticatePin($this->device(), (string) $r->validate(['pin' => ['required', 'digits_between:4,6']])['pin']);
        $token = Codes::token(48);
        Cache::put('staff-token:'.Codes::hmac($token), ['ls' => $ls->id, 'device' => $this->device()->id], now()->addHours(12));
        if (Features::enabled($this->device()->location->company, 'staff')) {
            app(EmployeeBenefits::class)->recordPinLogin($ls);
        }

        return ['staff_token' => $token, 'expires_in' => 43200, 'staff' => ['name' => $ls->staffMember->name, 'role' => $ls->role]];
    }

    private function ctx(Request $r): OperationContext
    {
        $data = Cache::get('staff-token:'.Codes::hmac((string) $r->header('X-Staff-Token')));
        if (! $data || $data['device'] !== $this->device()->id) {
            throw DomainException::make('staff.unauthorized', 'Zaloguj się PIN-em (POST /scanner/session).', 401);
        }
        $ls = LocationStaff::with('staffMember')->find($data['ls']);
        if (! $ls || ! $ls->active) {
            throw DomainException::make('staff.unauthorized', 'Dostęp pracownika został zablokowany.', 401);
        }
        $loc = $this->device()->location;
        $ctx = new OperationContext($loc->company, $loc, $this->device(), $ls->staffMember, $ls, null, app(ShiftService::class)->ensureOpen($loc, $ls->staff_member_id), $r->ip());
        if ($pin = $r->header('X-Manager-Pin')) {
            $ctx = $ctx->withAuthorization(app(DeviceService::class)->authorizeManager($this->device(), $pin));
        }

        return $ctx;
    }

    public function preview(Request $r, VoucherRedeemer $redeemer)
    {
        $this->ctx($r);
        $p = $redeemer->preview($this->device()->location->company, $this->device()->location, (string) $r->validate(['code' => ['required', 'string']])['code']);
        $v = $p['voucher'];

        return ['voucher' => ['id' => $v->id, 'code' => $v->code, 'status' => $v->status->value, 'type' => $v->type->value, 'tax_mode' => $v->tax_mode->value,
            'vat_rate' => $v->vat_rate, 'balance' => (int) $v->balance, 'initial_value' => (int) $v->initial_value, 'expires_at' => $v->expires_at?->toIso8601String(),
            'scope' => $v->scope_text, 'exclusions' => $v->exclusions_text, 'campaign_note' => $v->campaign_note, 'external_pos_category_ids' => $v->external_pos_category_ids],
            'redeemable' => $p['redeemable'], 'problems' => $p['problems'], 'banner' => $p['banner'], 'requires_scope_confirmation' => $p['requires_scope_confirmation'],
            'single_use' => $p['single_use'], 'allowed_locations' => $p['allowed_locations']];
    }

    public function redeem(Request $r, VoucherRedeemer $redeemer)
    {
        $data = $r->validate(['code' => ['required', 'string'], 'amount' => ['nullable', 'integer', 'min:1'], 'bill_total' => ['nullable', 'integer', 'min:1'],
            'pos_receipt_number' => ['required', 'string', 'max:64'], 'scope_confirmed' => ['nullable', 'boolean']]);
        $tx = $redeemer->redeem($this->ctx($r), $data + ['idempotency_key' => $this->idempotencyKey($r)]);

        return response()->json($this->txDto($tx), $tx->getAttribute('replayed') ? 200 : 201);
    }

    /** One bill paid with several vouchers (in the given order); bill totals are on the last transaction. */
    public function redeemMany(Request $r, VoucherRedeemer $redeemer)
    {
        $data = $r->validate(['codes' => ['required', 'array', 'min:1', 'max:20'], 'codes.*' => ['required', 'string'], 'bill_total' => ['required', 'integer', 'min:1'],
            'pos_receipt_number' => ['required', 'string', 'max:64'], 'scope_confirmed' => ['nullable', 'boolean']]);
        $txs = $redeemer->redeemMany($this->ctx($r), $data + ['idempotency_key' => $this->idempotencyKey($r)]);
        $last = end($txs);

        return response()->json([
            'transactions' => array_map(fn ($tx) => $this->txDto($tx), $txs),
            'bill_total' => (int) $data['bill_total'], 'surcharge' => $last->surcharge, 'service_amount' => $last->service_amount,
            'fiscal_amount' => $last->fiscal_amount, 'redemption_group' => $last->redemption_group,
        ], $last->getAttribute('replayed') ? 200 : 201);
    }

    public function void(Request $r, int $id, VoucherRedeemer $redeemer)
    {
        $tx = $redeemer->void($this->ctx($r), $id, (string) $r->validate(['reason' => ['required', 'string', 'max:250']])['reason'], 'void:'.$id);

        return $this->txDto($tx);
    }

    public function correctReceipt(Request $r, int $id, VoucherRedeemer $redeemer)
    {
        $data = $r->validate(['pos_receipt_number' => ['required', 'string'], 'reason' => ['required', 'string']]);
        $c = $redeemer->correctReceipt($this->ctx($r), $id, $data['pos_receipt_number'], $data['reason']);

        return ['old' => $c->old_number, 'new' => $c->new_number];
    }

    public function sell(Request $r, VoucherIssuer $issuer)
    {
        $data = $r->validate(['template_id' => ['required', 'integer'], 'amount' => ['nullable', 'integer'], 'design_id' => ['nullable', 'integer'],
            'payment_method' => ['required', 'in:CASH,CARD'], 'recipient_email' => ['nullable', 'email'], 'recipient_phone' => ['nullable', 'string'],
            'recipient_name' => ['nullable', 'string'], 'dedication' => ['nullable', 'string', 'max:300'], 'send_at' => ['nullable', 'date'],
            'purchaser_email' => ['nullable', 'email'], 'purchaser_nip' => ['nullable', 'string'], 'assign_to' => ['nullable', 'string'], 'pos_receipt_number' => ['nullable', 'string']]);
        $v = $issuer->sellStationary($this->ctx($r), $data + ['idempotency_key' => $this->idempotencyKey($r)]);

        return response()->json(['voucher_id' => $v->id, 'code' => $v->code, 'balance' => (int) $v->balance, 'url' => url('/v/'.$v->public_token)], 201);
    }

    public function activatePaper(Request $r, VoucherIssuer $issuer)
    {
        $data = $r->validate(['code' => ['required', 'string'], 'amount' => ['nullable', 'integer'], 'expires_at' => ['nullable', 'date'],
            'payment_method' => ['nullable', 'in:CASH,CARD'], 'purchaser_nip' => ['nullable', 'string'], 'pos_receipt_number' => ['nullable', 'string'], 'assign_to' => ['nullable', 'string']]);
        $v = $issuer->activatePaper($this->ctx($r), $data + ['idempotency_key' => $this->idempotencyKey($r)]);

        return ['voucher_id' => $v->id, 'status' => $v->status->value, 'balance' => (int) $v->balance];
    }

    public function earn(Request $r, LoyaltyService $loyalty)
    {
        $data = $r->validate(['identifier' => ['required', 'string'], 'bill_amount' => ['required', 'integer', 'min:1'], 'pos_receipt_number' => ['nullable', 'string']]);
        $tx = $loyalty->earn($this->ctx($r), $data['identifier'], $data['bill_amount'], $data['pos_receipt_number'] ?? null, $this->idempotencyKey($r));
        $m = $tx->membership()->first();

        return ['points' => $tx->points, 'stamps' => $tx->stamps, 'balance' => ['points' => (int) $m->points_balance, 'stamps' => (int) $m->stamps_balance]];
    }

    public function redeemReward(Request $r, LoyaltyService $loyalty)
    {
        $ur = $loyalty->redeemWithToken($this->ctx($r), (string) $r->validate(['token' => ['required', 'string']])['token'], $this->idempotencyKey($r));

        return ['reward' => $ur->reward->name, 'status' => $ur->status];
    }

    /**
     * Stage 4A universal customer QR: identifies the customer, creates the membership on the first visit and
     * returns only what is valid in THIS location.
     */
    public function identify(Request $r, CustomerDirectory $customers, LoyaltyService $loyalty)
    {
        $ctx = $this->ctx($r);
        $user = $loyalty->identify($ctx->company, (string) $r->validate(['identifier' => ['required', 'string']])['identifier']);
        $m = $customers->ensureMembership($user, $ctx->company, $ctx->location, 'universal_qr');
        $loc = $ctx->location;

        return [
            'customer' => ['name' => $user->name, 'member_since' => $m->created_at->toDateString()],
            'points' => (int) $m->points_balance, 'stamps' => (int) $m->stamps_balance,
            'vouchers' => Voucher::forCompany($ctx->company)->where('owner_user_id', $user->id)->whereIn('status', ['ACTIVE', 'PARTIALLY_USED'])->get()
                ->filter(fn ($v) => $v->isValidAt($loc) && ! $v->isExpired())->map(fn ($v) => ['code' => $v->code, 'balance' => (int) $v->balance])->values(),
            'rewards' => $m->rewards()->where('status', 'AVAILABLE')->with('reward.locations')->get()->filter(fn ($ur) => $ur->isUsableAt($loc))
                ->map(fn ($ur) => ['id' => $ur->id, 'name' => $ur->reward->name])->values(),
        ];
    }

    public function shiftSummary(Request $r)
    {
        $ctx = $this->ctx($r);
        $res = (new ShiftCashReport)->build(new ReportContext($ctx->company, $ctx->shift->opened_at, now(), [$ctx->location->id], $ctx->location->id, $ctx->shift->id));

        return ['shift_id' => $ctx->shift->id, 'opened_at' => $ctx->shift->opened_at->toIso8601String(), 'summary' => $res->summary, 'sections' => $res->sections];
    }

    /** Stage 3 (iD POS integration): read an open bill and apply a voucher as a payment form on it. */
    public function posBill(Request $r, string $number, PosProvider $pos)
    {
        $this->ctx($r);
        abort_unless(Features::enabled($this->device()->location->company, 'integrations'), 404);

        return $pos->openBill($this->device()->location, $number) ?? abort(404, 'Rachunek nie istnieje.');
    }

    public function posApplyVoucher(Request $r, string $number, PosProvider $pos, VoucherRedeemer $redeemer)
    {
        $ctx = $this->ctx($r);
        abort_unless(Features::enabled($ctx->company, 'integrations'), 404);
        $data = $r->validate(['code' => ['required', 'string'], 'amount' => ['nullable', 'integer', 'min:1'], 'scope_confirmed' => ['nullable', 'boolean']]);
        $bill = $pos->openBill($ctx->location, $number) ?? abort(404, 'Rachunek nie istnieje.');
        $voucher = $redeemer->find($ctx->company, $data['code']);
        if (! empty($voucher->external_pos_category_ids)) {
            $allowed = collect($bill['items'])->whereIn('category_id', $voucher->external_pos_category_ids)->sum('amount');
            $data['amount'] = min((int) ($data['amount'] ?? $allowed), $allowed);
            $data['scope_confirmed'] = true;
        }
        $amount = (int) ($data['amount'] ?? min((int) $voucher->balance, $bill['total']));
        $tx = $redeemer->redeem($ctx, ['code' => $data['code'], 'amount' => $amount, 'bill_total' => $bill['total'], 'pos_receipt_number' => $number,
            'scope_confirmed' => (bool) ($data['scope_confirmed'] ?? false), 'idempotency_key' => $this->idempotencyKey($r)]);
        $pos->applyVoucherPayment($ctx->location, $number, -$tx->amount, $voucher->tax_mode->value, $voucher->code);

        return $this->txDto($tx);
    }

    // --- employee cards (module "staff") ------------------------------------------------------------------------

    private function staffModule(): void
    {
        if (! Features::enabled($this->device()->location->company, 'staff')) {
            throw DomainException::make('feature.disabled', 'Moduł kart pracowniczych jest wyłączony.', 403);
        }
    }

    public function employee(Request $r, EmployeeBenefits $benefits)
    {
        $this->staffModule();
        $ctx = $this->ctx($r);
        $e = $benefits->findByCard($ctx->company, (string) $r->validate(['code' => ['required', 'string', 'max:100']])['code']);
        $s = $benefits->status($e, $ctx->location);
        $bill = $r->integer('bill_total');

        return [
            'employee' => ['id' => $e->id, 'name' => $e->name, 'card_code' => $e->card_code, 'group' => $s['group']?->name, 'rules' => $s['group']?->summary()],
            'on_duty' => $s['duty'] !== null, 'duty_source' => $s['duty']?->source, 'meals_left_today' => $s['meals_left'],
            'discount_used_month' => $s['discount_used'], 'discount_left_month' => $s['discount_left'],
            'eligible' => $s['problems'] === [], 'problems' => $s['problems'],
            'quote' => $bill > 0 && $s['group'] && ! $s['problems'] ? EmployeeBenefits::split($s['group'], $s['duty'] !== null, $s['meals_left'], $s['discount_left'], $bill) : null,
        ];
    }

    public function employeeApply(Request $r, EmployeeBenefits $benefits)
    {
        $this->staffModule();
        $data = $r->validate(['code' => ['required', 'string', 'max:100'], 'bill_total' => ['required', 'integer', 'min:1'], 'pos_receipt_number' => ['required', 'string', 'max:64']]);
        $b = $benefits->apply($this->ctx($r), $data + ['idempotency_key' => $this->idempotencyKey($r)]);

        return response()->json($this->benefitDto($b) + ['banner' => EmployeeBenefits::banner($this->device()->location->company, $b->only(['meal_amount', 'discount_amount', 'discount_percent', 'payable']))],
            $b->getAttribute('replayed') ? 200 : 201);
    }

    public function employeeCheckIn(Request $r, EmployeeBenefits $benefits)
    {
        $this->staffModule();
        $ctx = $this->ctx($r);
        $a = $benefits->checkIn($ctx, $benefits->findByCard($ctx->company, (string) $r->validate(['code' => ['required', 'string', 'max:100']])['code']));

        return ['on_duty' => true, 'work_date' => $a->work_date->toDateString(), 'source' => $a->source];
    }

    public function employeeVoid(Request $r, int $id, EmployeeBenefits $benefits)
    {
        $this->staffModule();
        $b = $benefits->void($this->ctx($r), $id, (string) $r->validate(['reason' => ['required', 'string', 'max:250']])['reason'], 'void:'.$id);

        return $this->benefitDto($b);
    }

    private function benefitDto(EmployeeBenefit $b): array
    {
        return ['benefit_id' => $b->id, 'type' => $b->type, 'on_duty' => $b->on_duty, 'bill_total' => (int) $b->bill_total, 'meal_amount' => (int) $b->meal_amount,
            'discount_amount' => (int) $b->discount_amount, 'discount_percent' => (int) $b->discount_percent, 'payable' => (int) $b->payable,
            'pos_receipt_number' => $b->pos_receipt_number, 'replayed' => (bool) $b->getAttribute('replayed'), 'created_at' => $b->created_at?->toIso8601String()];
    }

    private function txDto($tx): array
    {
        return ['transaction_id' => $tx->id, 'type' => $tx->type->value, 'amount' => (int) $tx->amount, 'balance_after' => (int) $tx->balance_after,
            'surcharge' => $tx->surcharge, 'service_amount' => $tx->service_amount, 'fiscal_amount' => $tx->fiscal_amount,
            'redemption_group' => $tx->redemption_group, 'replayed' => (bool) $tx->getAttribute('replayed')];
    }
}
