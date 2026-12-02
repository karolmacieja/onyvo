<?php

namespace Tests\Feature;

use App\Enums\TaxMode;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\Voucher;
use App\Models\VoucherTemplate;
use App\Models\VoucherTransaction;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use App\Services\Vouchers\FiscalHints;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherRedeemer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Single-use rest as service, and one bill paid with several vouchers. */
class BillRedemptionTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private VoucherTemplate $single100;

    private VoucherTemplate $multi100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        $base = ['company_id' => $this->company->id, 'validity_days' => 365, 'active' => true, 'type' => 'MONETARY', 'tax_mode' => 'MPV', 'face_value' => 10000];
        $this->single100 = VoucherTemplate::create($base + ['name' => 'Jednorazowy 100 zł', 'usage_mode' => 'SINGLE']);
        $this->multi100 = VoucherTemplate::create($base + ['name' => 'Wielokrotny 100 zł', 'usage_mode' => 'MULTI']);
    }

    private function sell(VoucherTemplate $t): Voucher
    {
        return app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), ['template_id' => $t->id, 'payment_method' => 'CASH',
            'recipient_email' => 'gosc@example.com', 'pos_receipt_number' => 'S/'.random_int(100, 999), 'idempotency_key' => $this->key()]);
    }

    public function test_single_use_voucher_above_the_bill_turns_the_rest_into_service(): void
    {
        $v = $this->sell($this->single100);
        $tx = app(VoucherRedeemer::class)->redeem($this->waiterCtx(), ['code' => $v->code, 'bill_total' => 4500, 'pos_receipt_number' => 'R/45', 'idempotency_key' => $this->key()]);

        $this->assertSame(-10000, (int) $tx->amount);
        $this->assertSame(5500, (int) $tx->service_amount);
        $this->assertSame(0, (int) $tx->surcharge);
        $this->assertSame(10000, (int) $tx->fiscal_amount, 'MPV: bill 45 zł + service 55 zł go on the fiscal printer');
        $this->assertSame(VoucherStatus::Redeemed, $v->fresh()->status);
    }

    public function test_multi_use_voucher_keeps_the_rest_and_never_pays_more_than_the_bill(): void
    {
        $v = $this->sell($this->multi100);
        $r = app(VoucherRedeemer::class);
        try {
            $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 6000, 'bill_total' => 4500, 'pos_receipt_number' => 'R/46', 'idempotency_key' => $this->key()]);
            $this->fail('amount above the bill accepted');
        } catch (DomainException $e) {
            $this->assertSame('voucher.amount_exceeds_bill', $e->key);
        }
        $tx = $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 4500, 'bill_total' => 4500, 'pos_receipt_number' => 'R/46', 'idempotency_key' => $this->key()]);
        $this->assertNull($tx->service_amount);
        $this->assertSame(5500, (int) $v->fresh()->balance);
    }

    public function test_spv_and_promo_rules_for_the_rest(): void
    {
        // SPV: VAT was settled at sale, so neither the voucher nor its service part is fiscalised again.
        $this->assertSame(['surcharge' => 0, 'fiscal_amount' => 0, 'service' => 5500], FiscalHints::calculate(TaxMode::Spv, 10000, 4500, true));
        // PROMO: the unused rest of a free voucher simply lapses, no service.
        $this->assertSame(['surcharge' => 0, 'fiscal_amount' => 0, 'service' => null], FiscalHints::calculate(TaxMode::Promo, 10000, 4500, true));
        // Mixed bill: MPV 100 + SPV 100 on 200 zł -> only the MPV part is fiscalised.
        $this->assertSame(['surcharge' => 0, 'fiscal_amount' => 10000, 'service' => null],
            FiscalHints::settle([['mode' => TaxMode::Mpv, 'amount' => 10000], ['mode' => TaxMode::Spv, 'amount' => 10000]], 20000));
    }

    public function test_two_vouchers_pay_one_bill_and_one_storno_cancels_both(): void
    {
        $a = $this->sell($this->multi100);
        $b = $this->sell($this->multi100);
        $r = app(VoucherRedeemer::class);
        $txs = $r->redeemMany($this->waiterCtx(), ['codes' => [$a->code, $b->code], 'bill_total' => 20000, 'pos_receipt_number' => 'R/200', 'idempotency_key' => $this->key()]);

        $this->assertCount(2, $txs);
        $this->assertSame([-10000, -10000], array_map(fn ($t) => (int) $t->amount, $txs));
        $this->assertSame($txs[0]->redemption_group, $txs[1]->redemption_group);
        $this->assertNull($txs[0]->fiscal_amount, 'bill totals only on the last row');
        $this->assertSame(0, (int) $txs[1]->surcharge);
        $this->assertSame(20000, (int) $txs[1]->fiscal_amount);
        $this->assertSame(0, (int) $a->fresh()->balance + (int) $b->fresh()->balance);

        $r->void($this->waiterCtx(), $txs[0]->id, 'pomyłka', 'void:'.$txs[0]->id);
        $this->assertSame(10000, (int) $a->fresh()->balance);
        $this->assertSame(10000, (int) $b->fresh()->balance);
        $this->assertSame(2, VoucherTransaction::where('type', 'VOID')->count());
    }

    public function test_bill_allocation_uses_vouchers_in_order_with_top_up_and_service(): void
    {
        $r = app(VoucherRedeemer::class);
        // 150 zł bill: multi 100 in full + single 100 in full -> 50 zł service.
        $m = $this->sell($this->multi100);
        $s = $this->sell($this->single100);
        $txs = $r->redeemMany($this->waiterCtx(), ['codes' => [$m->code, $s->code], 'bill_total' => 15000, 'pos_receipt_number' => 'R/150', 'idempotency_key' => $this->key()]);
        $this->assertSame(5000, (int) end($txs)->service_amount);

        // 150 zł bill: single first, then multi only for the 50 zł still due; the rest stays on the multi voucher.
        $s2 = $this->sell($this->single100);
        $m2 = $this->sell($this->multi100);
        $txs = $r->redeemMany($this->waiterCtx(), ['codes' => [$s2->code, $m2->code], 'bill_total' => 15000, 'pos_receipt_number' => 'R/151', 'idempotency_key' => $this->key()]);
        $this->assertSame([-10000, -5000], array_map(fn ($t) => (int) $t->amount, $txs));
        $this->assertNull(end($txs)->service_amount);
        $this->assertSame(5000, (int) $m2->fresh()->balance);

        // 250 zł bill with two 100 zł vouchers -> 50 zł top-up from the guest.
        $x = $this->sell($this->multi100);
        $y = $this->sell($this->multi100);
        $txs = $r->redeemMany($this->waiterCtx(), ['codes' => [$x->code, $y->code], 'bill_total' => 25000, 'pos_receipt_number' => 'R/250', 'idempotency_key' => $this->key()]);
        $this->assertSame(5000, (int) end($txs)->surcharge);
    }

    public function test_a_voucher_not_needed_for_the_bill_fails_the_whole_bill(): void
    {
        $a = $this->sell($this->single100);
        $b = $this->sell($this->multi100);
        try {
            app(VoucherRedeemer::class)->redeemMany($this->waiterCtx(), ['codes' => [$a->code, $b->code], 'bill_total' => 8000, 'pos_receipt_number' => 'R/80', 'idempotency_key' => $this->key()]);
            $this->fail('unneeded voucher accepted');
        } catch (DomainException $e) {
            $this->assertSame('bill.covered', $e->key);
        }
        $this->assertSame(10000, (int) $a->fresh()->balance, 'nothing was taken');
        $this->assertSame(0, VoucherTransaction::where('type', 'REDEEM')->count());
    }

    public function test_bill_is_idempotent(): void
    {
        $a = $this->sell($this->multi100);
        $b = $this->sell($this->multi100);
        $data = ['codes' => [$a->code, $b->code], 'bill_total' => 20000, 'pos_receipt_number' => 'R/201', 'idempotency_key' => $this->key()];
        $first = app(VoucherRedeemer::class)->redeemMany($this->waiterCtx(), $data);
        $again = app(VoucherRedeemer::class)->redeemMany($this->waiterCtx(), $data);
        $this->assertSame(array_map(fn ($t) => $t->id, $first), array_map(fn ($t) => $t->id, $again));
        $this->assertSame(2, VoucherTransaction::where('type', 'REDEEM')->count());
    }

    public function test_scanner_bill_screen_flow(): void
    {
        $a = $this->sell($this->multi100);
        $s = $this->sell($this->single100);
        $host = 'http://skaner.'.config('ovyly.root_domain');
        $pair = app(DeviceService::class)->createPairing(OperationContext::system($this->company), $this->loc1, 'Test');
        $res = $this->post($host.'/parowanie', ['code' => $pair['code']]);
        $cookie = collect($res->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('ovyly.scanner.device_cookie'))->getValue();
        $this->withUnencryptedCookie(config('ovyly.scanner.device_cookie'), $cookie);
        $this->post($host.'/pin', ['pin' => '2580'])->assertRedirect('/');

        $this->post($host.'/rachunek/dodaj', ['code' => $a->code])->assertRedirect('/rachunek');
        $this->post($host.'/rachunek/dodaj', ['code' => $s->code])->assertRedirect('/rachunek');
        $this->get($host.'/rachunek')->assertOk()->assertSee($a->code)->assertSee($s->code)->assertSee('Zrealizuj 2 vouchery');
        $res = $this->post($host.'/rachunek/realizuj', ['bill_total' => '150', 'pos_receipt_number' => 'R/777', 'idempotency_key' => $this->key()]);
        $last = VoucherTransaction::where('type', 'REDEEM')->orderByDesc('id')->first();
        $res->assertRedirect('/potwierdzenie/'.$last->id);
        $this->get($host.'/potwierdzenie/'.$last->id)->assertOk()->assertSee('2 vouchery na jednym rachunku')->assertSee('DOBIJ DO RACHUNKU SERWIS: 50,00');
        $this->get($host.'/rachunek')->assertOk()->assertSee('Rachunek jest pusty');
    }
}
