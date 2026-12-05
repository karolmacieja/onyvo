<?php

namespace App\Http\Controllers\Scanner;

use App\Enums\TaxMode;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\EmployeeBenefit;
use App\Models\LocationStaff;
use App\Models\LoyaltyTransaction;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Models\VoucherTransaction;
use App\Reports\Location\ShiftCashReport;
use App\Reports\ReportContext;
use App\Reports\ReportExporter;
use App\Services\Customers\CustomerDirectory;
use App\Services\Loyalty\DynamicToken;
use App\Services\Loyalty\LoyaltyService;
use App\Services\OperationContext;
use App\Services\Reviews\ReviewService;
use App\Services\Scanner\DeviceService;
use App\Services\Scanner\ShiftService;
use App\Services\Staff\EmployeeBenefits;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\FiscalHints;
use App\Services\Vouchers\LegacyImporter;
use App\Services\Vouchers\VoucherDeliveries;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherRedeemer;
use App\Support\Hosts;
use App\Support\Money;
use App\Support\Pdf;
use App\Support\Qr;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Waiter scanner (skaner.{root}): device paired with a location, PIN login, preview -> redeem with fiscal banners,
 * stationary sales (no "is it a gift?" question - only an optional assignment), paper activation, promo issue,
 * loyalty earn / reward pick-up, voids, receipt corrections, shift summary and printing.
 */
class ScannerController extends Controller
{
    private function device(): Device
    {
        return app('scannerDevice');
    }

    private function staff(): LocationStaff
    {
        return app('scannerStaff');
    }

    private function ctx(Request $request, bool $escalate = false): OperationContext
    {
        $device = $this->device();
        $staff = $this->staff();
        $shift = app(ShiftService::class)->ensureOpen($device->location, $staff->staff_member_id);
        $ctx = new OperationContext($device->location->company, $device->location, $device, $staff->staffMember, $staff, null, $shift, $request->ip());
        if ($escalate && $request->filled('manager_pin')) {
            $ctx = $ctx->withAuthorization(app(DeviceService::class)->authorizeManager($device, (string) $request->input('manager_pin')));
        }

        return $ctx;
    }

    private function feature(string $f): void
    {
        abort_unless(Features::enabled($this->device()->location->company, $f), 404);
    }

    // --- employee cards ------------------------------------------------------------------------------------------

    public function employee(Request $request, EmployeeBenefits $benefits)
    {
        $this->feature('staff');
        $employee = $benefits->findByCard($this->device()->location->company, (string) $request->query('karta', ''));
        $status = $benefits->status($employee, $this->device()->location);
        $group = $status['group'];

        return view('scanner.employee', $status + [
            'self' => $employee->id === $this->staff()->staff_member_id,
            'rules' => $group ? ['allowance' => (int) $group->meal_allowance, 'meals_left' => $status['meals_left'], 'on' => (int) $group->on_duty_discount_percent,
                'off' => (int) $group->off_duty_discount_percent, 'left' => $status['discount_left'], 'duty' => $status['duty'] !== null] : null,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function employeeCheckIn(Request $request, EmployeeBenefits $benefits)
    {
        $this->feature('staff');
        $code = (string) $request->validate(['code' => ['required', 'string']])['code'];
        $ctx = $this->ctx($request, true);
        $benefits->checkIn($ctx, $benefits->findByCard($ctx->company, $code));

        return redirect('/pracownik?karta='.urlencode($code))->with('ok', 'Obecność w pracy potwierdzona na dziś.');
    }

    public function employeeApply(Request $request, EmployeeBenefits $benefits)
    {
        $this->feature('staff');
        $data = $request->validate(['code' => ['required', 'string'], 'bill_total' => ['required', 'string'], 'pos_receipt_number' => ['required', 'string', 'max:64'],
            'idempotency_key' => ['required', 'string', 'max:80'], 'manager_pin' => ['nullable', 'string']]);
        $b = $benefits->apply($this->ctx($request, true), ['code' => $data['code'], 'bill_total' => Money::parse($data['bill_total']),
            'pos_receipt_number' => $data['pos_receipt_number'], 'idempotency_key' => $data['idempotency_key']]);

        return redirect('/pracownik/potwierdzenie/'.$b->id);
    }

    public function employeeConfirmation(int $id)
    {
        $this->feature('staff');
        $b = EmployeeBenefit::forCompany($this->device()->location->company)->with(['employee', 'group', 'servedBy'])->findOrFail($id);

        return view('scanner.employee-confirmation', ['b' => $b, 'banner' => EmployeeBenefits::banner($this->device()->location->company, $b->only(['meal_amount', 'discount_amount', 'discount_percent', 'payable'])),
            'voided' => $b->voided()]);
    }

    public function employeeVoid(Request $request, int $id, EmployeeBenefits $benefits)
    {
        $this->feature('staff');
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'];
        $benefits->void($this->ctx($request, true), $id, $reason, 'void:'.$id);

        return redirect('/pracownik/potwierdzenie/'.$id)->with('ok', 'Świadczenie anulowane. Cofnij rabat / posiłek także w POS.');
    }

    // --- pairing & PIN ----------------------------------------------------------------------------------------

    public function pairForm(Request $request)
    {
        return view('scanner.pair', ['code' => $request->query('kod')]);
    }

    public function pair(Request $request, DeviceService $svc)
    {
        $r = $svc->pair((string) $request->validate(['code' => ['required', 'string', 'max:20']])['code'], $request->userAgent());

        return redirect('/pin')->withCookie(cookie(config('ovyly.scanner.device_cookie'), $r['token'], 60 * 24 * 365 * 2, '/', null, $request->isSecure(), true, false, 'Lax'))
            ->with('ok', 'Urządzenie sparowane z lokalem '.$r['device']->location->name.'.');
    }

    public function pinForm()
    {
        return view('scanner.pin');
    }

    public function pin(Request $request, DeviceService $svc)
    {
        $ls = $svc->authenticatePin($this->device(), (string) $request->validate(['pin' => ['required', 'digits_between:4,6']])['pin']);
        $request->session()->regenerate();
        $request->session()->put(['scanner_staff_id' => $ls->id, 'scanner_staff_seen' => time()]);
        if (Features::enabled($this->device()->location->company, 'staff')) {
            app(EmployeeBenefits::class)->recordPinLogin($ls);
        }

        return redirect('/');
    }

    public function logout(Request $request)
    {
        $request->session()->forget(['scanner_staff_id', 'scanner_staff_seen']);

        return redirect('/pin');
    }

    // --- menu & scan --------------------------------------------------------------------------------------------

    public function home()
    {
        $company = $this->device()->location->company;

        return view('scanner.home', ['f' => fn ($x) => Features::enabled($company, $x),
            'shift' => app(ShiftService::class)->current($this->device()->location)]);
    }

    public function scan()
    {
        return view('scanner.scan');
    }

    /** Step 1: dispatch any scanned value (voucher code, customer card, dynamic token). */
    public function preview(Request $request, VoucherRedeemer $redeemer, CustomerDirectory $customers)
    {
        $value = trim((string) $request->validate(['code' => ['required', 'string', 'max:200']])['code']);
        $company = $this->device()->location->company;
        $location = $this->device()->location;

        if (EmployeeBenefits::looksLikeCard($value)) {
            $this->feature('staff');

            return redirect('/pracownik?karta='.urlencode(EmployeeBenefits::normalize($value)));
        }
        if (DynamicToken::looksLikeToken($value)) {
            $this->feature('rewards');

            return view('scanner.reward', ['token' => $value]);
        }
        $isCard = str_starts_with(strtoupper($value), 'OVYLY:C:') || str_starts_with(strtoupper($value), 'ORYVO:C:') || preg_match('/^\+?\d{9,12}$/', preg_replace('/\s/', '', $value));
        if (! $isCard) {
            try {
                $p = $redeemer->preview($company, $location, $value);

                return view('scanner.voucher', $p + ['location' => $location]);
            } catch (DomainException $e) {
                if ($e->key !== 'voucher.not_found') {
                    throw $e;
                }
            }
        }
        if (Features::enabled($company, 'rewards')) {
            try {
                $user = $customers->resolveIdentifier($company, $value);
            } catch (DomainException $e) {
                if ($e->key !== 'card.unassigned') {
                    throw $e;
                }

                return view('scanner.customer', ['identifier' => $value, 'user' => null, 'membership' => null, 'rewards' => collect(), 'bind' => true]);
            }
            if ($user) {
                $m = $user->membershipFor($company);

                return view('scanner.customer', ['identifier' => $value, 'user' => $user, 'membership' => $m,
                    'rewards' => $m ? $m->rewards()->where('status', 'AVAILABLE')->with('reward.locations')->get() : collect()]);
            }
            if ($isCard) {
                return view('scanner.customer', ['identifier' => $value, 'user' => null, 'membership' => null, 'rewards' => collect()]);
            }
        }
        if (Features::enabled($company, 'vouchers.legacy') && $this->staff()->isManager()) {
            return redirect('/migracja?kod='.urlencode($value))->with('info', 'Kodu nie ma w systemie. Jeśli to autentyczny stary voucher, możesz go zmigrować (PIN managera).');
        }

        throw DomainException::make('voucher.not_found', 'Nie znaleziono vouchera ani klienta dla tego kodu.', 404);
    }

    /** Step 2: redemption. */
    public function redeem(Request $request, VoucherRedeemer $redeemer)
    {
        $this->feature('vouchers');
        $data = $request->validate(['code' => ['required', 'string'], 'amount' => ['nullable', 'string'], 'bill_total' => ['nullable', 'string'],
            'pos_receipt_number' => ['required', 'string', 'max:64'], 'scope_confirmed' => ['nullable', 'boolean'], 'idempotency_key' => ['required', 'string']]);
        $tx = $redeemer->redeem($this->ctx($request), [
            'code' => $data['code'], 'amount' => Money::parse($data['amount'] ?? null), 'bill_total' => Money::parse($data['bill_total'] ?? null),
            'pos_receipt_number' => $data['pos_receipt_number'], 'scope_confirmed' => (bool) ($data['scope_confirmed'] ?? false),
            'idempotency_key' => $data['idempotency_key'],
        ]);

        return redirect('/potwierdzenie/'.$tx->id)->with('ok', 'Zrealizowano '.Money::format(-$tx->amount).'.');
    }

    /** One bill paid with several vouchers: the codes collected so far live in this device's session. */
    public function bill(Request $request, VoucherRedeemer $redeemer)
    {
        $this->feature('vouchers');
        $location = $this->device()->location;
        $items = [];
        foreach ($this->billCodes($request) as $code) {
            try {
                $items[] = $redeemer->preview($location->company, $location, $code);
            } catch (DomainException) {
                // A voucher that vanished (cancelled meanwhile) simply drops off the list.
            }
        }

        return view('scanner.bill', ['items' => $items, 'idempotencyKey' => (string) Str::uuid()]);
    }

    public function billAdd(Request $request, VoucherRedeemer $redeemer)
    {
        $this->feature('vouchers');
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:200']])['code'];
        $location = $this->device()->location;
        $p = $redeemer->preview($location->company, $location, $code);
        if (! $p['redeemable']) {
            return redirect('/rachunek')->with('error', $p['voucher']->code.': '.implode(' ', $p['problems']));
        }
        $codes = $this->billCodes($request);
        $norm = Voucher::normalizeCode($p['voucher']->code);
        if (! in_array($norm, $codes, true)) {
            $codes[] = $norm;
        }
        $request->session()->put('bill.codes', array_slice($codes, 0, 20));

        return redirect('/rachunek')->with('ok', 'Dodano voucher '.$p['voucher']->code.'.');
    }

    public function billRemove(Request $request)
    {
        $code = Voucher::normalizeCode((string) $request->validate(['code' => ['required', 'string']])['code']);
        $request->session()->put('bill.codes', array_values(array_diff($this->billCodes($request), [$code])));

        return redirect('/rachunek');
    }

    public function billClear(Request $request)
    {
        $request->session()->forget('bill.codes');

        return redirect('/skanuj');
    }

    public function billRedeem(Request $request, VoucherRedeemer $redeemer)
    {
        $this->feature('vouchers');
        $data = $request->validate(['bill_total' => ['required', 'string'], 'pos_receipt_number' => ['required', 'string', 'max:64'],
            'scope_confirmed' => ['nullable', 'boolean'], 'idempotency_key' => ['required', 'string']]);
        $txs = $redeemer->redeemMany($this->ctx($request), [
            'codes' => $this->billCodes($request), 'bill_total' => (int) Money::parse($data['bill_total']),
            'pos_receipt_number' => $data['pos_receipt_number'], 'scope_confirmed' => (bool) ($data['scope_confirmed'] ?? false),
            'idempotency_key' => $data['idempotency_key'],
        ]);
        $request->session()->forget('bill.codes');
        $last = end($txs);

        return redirect('/potwierdzenie/'.$last->id)->with('ok', 'Zrealizowano '.count($txs).' voucher(y) na jednym rachunku.');
    }

    /** @return list<string> */
    private function billCodes(Request $request): array
    {
        return array_values((array) $request->session()->get('bill.codes', []));
    }

    public function confirmation(int $id)
    {
        $tx = $this->tx($id);

        $group = app(VoucherRedeemer::class)->groupOf($tx);
        $tx = $group->last();

        return view('scanner.confirmation', ['tx' => $tx, 'group' => $group, 'voucher' => $tx->voucher, 'banner' => FiscalHints::forRedemption($tx->voucher, $tx->voucher->company),
            'reviewQr' => $this->reviewQr()]);
    }

    public function confirmationPdf(int $id)
    {
        $group = app(VoucherRedeemer::class)->groupOf($this->tx($id));
        $tx = $group->last();
        $html = view('scanner.receipt', ['tx' => $tx, 'group' => $group, 'voucher' => $tx->voucher, 'company' => $tx->voucher->company, 'location' => $this->device()->location,
            'reviewQr' => $this->reviewQr(true), 'forPdf' => true])->render();

        return response(Pdf::render($html, [Pdf::mm(80), Pdf::mm(160)]), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="potwierdzenie-'.$tx->id.'.pdf"']);
    }

    public function void(Request $request, int $id, VoucherRedeemer $redeemer)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:250']]);
        $this->tx($id);
        $redeemer->void($this->ctx($request, true), $id, $data['reason'], 'void:'.$id);

        return redirect('/historia')->with('ok', 'Storno wykonane — środki wróciły na voucher.');
    }

    public function correctReceipt(Request $request, int $id, VoucherRedeemer $redeemer)
    {
        $data = $request->validate(['pos_receipt_number' => ['required', 'string', 'max:64'], 'reason' => ['required', 'string', 'max:250'], 'manager_pin' => ['required', 'string']]);
        $this->tx($id);
        $redeemer->correctReceipt($this->ctx($request, true), $id, $data['pos_receipt_number'], $data['reason']);

        return back()->with('ok', 'Numer rachunku skorygowany (zapis w dzienniku audytu).');
    }

    // --- sales -----------------------------------------------------------------------------------------------------

    public function sellForm()
    {
        $this->feature('vouchers.stationary');
        $company = $this->device()->location->company;
        $templates = VoucherTemplate::forCompany($company)->where('active', true)->where('sold_stationary', true)->where('tax_mode', '!=', 'PROMO')
            ->get()->filter(fn ($t) => $t->location_scope === 'ALL_LOCATIONS' || $t->locations()->whereKey($this->device()->location_id)->exists());
        $designs = VoucherDesign::forCompany($company)->get()->filter(fn ($d) => $d->isAvailableOn(now()));

        return view('scanner.sell', ['templates' => $templates, 'designs' => $designs,
            'banners' => ['MPV' => FiscalHints::forSale(TaxMode::Mpv, null), 'SPV' => fn ($rate) => FiscalHints::forSale(TaxMode::Spv, $rate)]]);
    }

    public function sell(Request $request, VoucherIssuer $issuer)
    {
        $this->feature('vouchers.stationary');
        $data = $request->validate([
            'template_id' => ['required', 'integer'], 'amount' => ['nullable', 'string'], 'design_id' => ['nullable', 'integer'],
            'payment_method' => ['required', 'in:CASH,CARD'], 'recipient_email' => ['nullable', 'email'], 'recipient_phone' => ['nullable', 'string', 'max:20'],
            'recipient_name' => ['nullable', 'string', 'max:120'], 'dedication' => ['nullable', 'string', 'max:300'], 'send_at' => ['nullable', 'date'],
            'purchaser_email' => ['nullable', 'email'], 'purchaser_nip' => ['nullable', 'string', 'max:20'], 'purchaser_company' => ['nullable', 'string', 'max:160'],
            'assign_to' => ['nullable', 'string', 'max:120'], 'pos_receipt_number' => ['nullable', 'string', 'max:64'], 'idempotency_key' => ['required', 'string'],
        ]);
        $data['amount'] = Money::parse($data['amount'] ?? null);
        $voucher = $issuer->sellStationary($this->ctx($request), $data);

        return redirect('/sprzedaz/'.$voucher->id);
    }

    public function sold(int $id)
    {
        $voucher = Voucher::forCompany($this->device()->location->company)->findOrFail($id);
        $url = Hosts::url(Hosts::tenant($voucher->company->slug), 'v/'.$voucher->public_token);

        return view('scanner.sold', ['voucher' => $voucher, 'url' => $url, 'qr' => Qr::svg($url),
            'banner' => FiscalHints::forSale($voucher->tax_mode, $voucher->vat_rate)]);
    }

    public function resend(Request $request, int $id, VoucherDeliveries $deliveries)
    {
        $voucher = Voucher::forCompany($this->device()->location->company)->findOrFail($id);
        $data = $request->validate(['email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:20']]);
        $deliveries->changeAndResend($this->ctx($request, true), $voucher, $data['email'] ?? null, $data['phone'] ?? null);

        return back()->with('ok', 'Wysłano ponownie.');
    }

    public function paperForm(Request $request)
    {
        $this->feature('vouchers.paper');

        return view('scanner.paper', ['code' => $request->query('kod')]);
    }

    public function activatePaper(Request $request, VoucherIssuer $issuer)
    {
        $this->feature('vouchers.paper');
        $data = $request->validate(['code' => ['required', 'string'], 'amount' => ['nullable', 'string'], 'expires_at' => ['nullable', 'date', 'after:today'],
            'payment_method' => ['nullable', 'in:CASH,CARD'], 'purchaser_nip' => ['nullable', 'string'], 'pos_receipt_number' => ['nullable', 'string'],
            'assign_to' => ['nullable', 'string', 'max:120'], 'idempotency_key' => ['required', 'string']]);
        $data['amount'] = Money::parse($data['amount'] ?? null);
        $voucher = $issuer->activatePaper($this->ctx($request, true), $data);

        return redirect('/')->with('ok', 'Blankiet '.$voucher->code.' aktywowany: '.Money::format((int) $voucher->balance).'. '.FiscalHints::forSale($voucher->tax_mode, $voucher->vat_rate)['title']);
    }

    public function promoForm()
    {
        $this->feature('vouchers.promo');
        $company = $this->device()->location->company;

        return view('scanner.promo', ['templates' => VoucherTemplate::forCompany($company)->where('tax_mode', 'PROMO')->where('active', true)->get(),
            'banner' => FiscalHints::forSale(TaxMode::Promo, null)]);
    }

    public function issuePromo(Request $request, VoucherIssuer $issuer)
    {
        $this->feature('vouchers.promo');
        $data = $request->validate(['template_id' => ['required', 'integer'], 'campaign_name' => ['required', 'string', 'max:120'],
            'recipient_email' => ['nullable', 'email'], 'recipient_phone' => ['nullable', 'string', 'max:20'], 'recipient_name' => ['nullable', 'string', 'max:120'],
            'assign_to' => ['nullable', 'string', 'max:120'], 'manager_pin' => ['nullable', 'string'], 'idempotency_key' => ['required', 'string']]);
        $voucher = $issuer->issuePromo($this->ctx($request, true), $data);

        return redirect('/sprzedaz/'.$voucher->id)->with('ok', 'Wydano voucher konkursowy.');
    }

    public function migrateForm(Request $request)
    {
        $this->feature('vouchers.legacy');

        return view('scanner.migrate', ['code' => $request->query('kod')]);
    }

    public function migrate(Request $request, LegacyImporter $importer)
    {
        $this->feature('vouchers.legacy');
        $data = $request->validate(['code' => ['required', 'string', 'max:64'], 'tax_type' => ['required', 'in:MPV,SPV,PROMO'], 'initial_value' => ['required', 'string'],
            'remaining_value' => ['required', 'string'], 'expires_at' => ['required', 'date', 'after:today'], 'note' => ['required', 'string', 'max:250'], 'manager_pin' => ['nullable', 'string']]);
        $voucher = $importer->migrateOnTheFly($this->ctx($request, true), $data);

        return redirect('/skanuj?kod='.urlencode($voucher->code))->with('ok', 'Voucher zmigrowany (LEGACY). Możesz go teraz zrealizować.');
    }

    // --- loyalty ------------------------------------------------------------------------------------------------

    public function earn(Request $request, LoyaltyService $loyalty)
    {
        $this->feature('rewards');
        $data = $request->validate(['identifier' => ['required', 'string'], 'bill_amount' => ['required', 'string'], 'pos_receipt_number' => ['nullable', 'string', 'max:64'],
            'bind_phone' => ['nullable', 'string', 'max:120'], 'idempotency_key' => ['required', 'string']]);
        $tx = $loyalty->earn($this->ctx($request), $data['identifier'], (int) Money::parse($data['bill_amount']), $data['pos_receipt_number'] ?? null, $data['idempotency_key'], $data['bind_phone'] ?? null);

        return redirect('/lojalnosc/potwierdzenie/'.$tx->id)->with('ok', 'Naliczono: '.$tx->points.' pkt, '.$tx->stamps.' piecz.');
    }

    public function redeemReward(Request $request, LoyaltyService $loyalty)
    {
        $this->feature('rewards');
        $data = $request->validate(['token' => ['required', 'string'], 'idempotency_key' => ['required', 'string']]);
        $ur = $loyalty->redeemWithToken($this->ctx($request), $data['token'], $data['idempotency_key']);

        return redirect('/')->with('ok', 'Wydano nagrodę: '.$ur->reward->name.'.');
    }

    public function loyaltyConfirmation(int $id)
    {
        $tx = LoyaltyTransaction::where('company_id', $this->device()->company_id)->where('location_id', $this->device()->location_id)->with('membership.user')->findOrFail($id);

        return view('scanner.loyalty-confirmation', ['tx' => $tx, 'reviewQr' => $this->reviewQr()]);
    }

    public function voidLoyalty(Request $request, int $id, LoyaltyService $loyalty)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:250']]);
        LoyaltyTransaction::where('company_id', $this->device()->company_id)->where('location_id', $this->device()->location_id)->findOrFail($id);
        $loyalty->void($this->ctx($request, true), $id, $data['reason']);

        return redirect('/historia')->with('ok', 'Naliczenie anulowane.');
    }

    // --- history & shift ------------------------------------------------------------------------------------------

    public function history()
    {
        $shift = app(ShiftService::class)->current($this->device()->location);
        $loc = $this->device()->location_id;
        $since = $shift?->opened_at ?? now()->startOfDay();

        return view('scanner.history', [
            'voucherTx' => VoucherTransaction::where('location_id', $loc)->where('created_at', '>=', $since)->with('voucher', 'staffMember', 'corrections')->latest('id')->limit(100)->get(),
            'loyaltyTx' => LoyaltyTransaction::where('location_id', $loc)->where('created_at', '>=', $since)->with('membership.user', 'staffMember')->latest('id')->limit(100)->get(),
            'voidedIds' => VoucherTransaction::where('location_id', $loc)->where('type', 'VOID')->where('created_at', '>=', $since)->pluck('related_transaction_id')->all(),
        ]);
    }

    public function shift(Request $request, ReportExporter $exporter)
    {
        $location = $this->device()->location;
        $shift = app(ShiftService::class)->ensureOpen($location, $this->staff()->staff_member_id);
        $ctx = new ReportContext($location->company, $shift->opened_at, now(), [$location->id], $location->id, $shift->id);
        $result = (new ShiftCashReport)->build($ctx);
        $title = 'Podsumowanie zmiany — '.$location->name;
        $meta = ['company' => $location->company->name, 'from' => $shift->opened_at, 'to' => now(), 'location' => $location->name, 'generated_by' => $this->staff()->staffMember->name];

        return match ($request->query('format')) {
            'csv' => $exporter->csv($title, $result),
            'xlsx' => $exporter->xlsx($title, $result),
            'pdf' => $exporter->pdf($title, $result, $meta),
            'print' => view('reports.print', ['title' => $title, 'result' => $result, 'meta' => $meta, 'forPdf' => false]),
            default => view('scanner.shift', ['shift' => $shift, 'result' => $result, 'title' => $title]),
        };
    }

    public function closeShift(Request $request, ShiftService $shifts)
    {
        $data = $request->validate(['declared_cash' => ['nullable', 'string'], 'note' => ['nullable', 'string', 'max:500'], 'manager_pin' => ['nullable', 'string']]);
        $shift = $shifts->current($this->device()->location) ?? abort(404);
        $shifts->close($this->ctx($request, true), $shift, Money::parse($data['declared_cash'] ?? null), $data['note'] ?? null);

        return redirect('/')->with('ok', 'Zmiana zamknięta. Kolejna operacja otworzy nową zmianę.');
    }

    private function tx(int $id): VoucherTransaction
    {
        return VoucherTransaction::where('company_id', $this->device()->company_id)->where('location_id', $this->device()->location_id)
            ->with('voucher.company', 'corrections', 'staffMember')->findOrFail($id);
    }

    private function reviewQr(bool $png = false): ?string
    {
        $device = $this->device();
        $company = $device->location->company;
        if (! $device->location->googleReviewUrl() || ! Features::enabled($company, 'reviews')) {
            return null;
        }
        $inv = app(ReviewService::class)->printInvitation(new OperationContext($company, $device->location, $device, $this->staff()->staffMember));
        $url = Hosts::url(Hosts::tenant($company->slug), 'opinia/'.$inv->token);

        return $png ? Qr::pngDataUri($url) : Qr::svg($url);
    }
}
