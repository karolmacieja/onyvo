<?php

namespace Tests\Feature;

use App\Enums\TxType;
use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\AccountingDocument;
use App\Models\LocationStaff;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Loyalty\DynamicToken;
use App\Services\Vouchers\ClearingService;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherLifecycle;
use App\Services\Vouchers\VoucherRedeemer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures;
use Tests\TestCase;

class VoucherEngineTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
    }

    private function sell(array $extra = [])
    {
        return app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), array_merge([
            'template_id' => $this->mpv->id,
            'payment_method' => 'CASH',
            'recipient_email' => 'anna@example.com',
            'idempotency_key' => $this->key(),
        ], $extra));
    }

    public function test_stationary_mpv_sale_creates_active_voucher_issue_entry_and_confirmation(): void
    {
        $v = $this->sell();
        $this->assertSame(VoucherStatus::Active, $v->status);
        $this->assertSame(20000, (int) $v->balance);
        $this->assertSame($this->loc1->id, $v->issuing_location_id);
        $this->assertNull($v->owner_user_id, 'bearer voucher by default');
        $tx = $v->transactions()->first();
        $this->assertSame(TxType::Issue, $tx->type);
        $this->assertSame('CASH', $tx->payment_method);
        $this->assertSame(20000, (int) $tx->paid_amount);
        $this->assertNotNull($tx->shift_id);
        $this->assertDatabaseHas('accounting_documents', ['voucher_id' => $v->id, 'type' => AccountingDocument::CONFIRMATION]);
        $this->assertDatabaseHas('voucher_deliveries', ['voucher_id' => $v->id, 'channel' => 'email', 'status' => 'SENT']);
    }

    public function test_sale_is_idempotent(): void
    {
        $key = $this->key();
        $a = $this->sell(['idempotency_key' => $key]);
        $b = $this->sell(['idempotency_key' => $key]);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, VoucherTransaction::count());
    }

    public function test_mpv_with_nip_gets_accounting_note(): void
    {
        $v = $this->sell(['purchaser_nip' => '5260250274', 'purchaser_company' => 'Firma X']);
        $doc = AccountingDocument::where('voucher_id', $v->id)->first();
        $this->assertSame(AccountingDocument::NOTE, $doc->type);
        $this->assertMatchesRegularExpression('#^NK/1/\d{2}/\d{4}$#', $doc->number);
    }

    public function test_spv_sale_requires_receipt_number(): void
    {
        $this->expectException(DomainException::class);
        app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), [
            'template_id' => $this->spv->id, 'payment_method' => 'CARD', 'recipient_email' => 'a@b.pl', 'pos_receipt_number' => '0000', 'idempotency_key' => $this->key(),
        ]);
    }

    public function test_partial_redemption_then_full_and_status_machine(): void
    {
        $v = $this->sell();
        $r = app(VoucherRedeemer::class);
        $tx = $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 5000, 'bill_total' => 7000, 'pos_receipt_number' => 'A/123', 'idempotency_key' => $this->key()]);
        $this->assertSame(-5000, (int) $tx->amount);
        $this->assertSame(7000, (int) $tx->fiscal_amount, 'MPV: fiscalise the whole bill');
        $this->assertSame(2000, (int) $tx->surcharge);
        $this->assertSame(VoucherStatus::PartiallyUsed, $v->fresh()->status);

        $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 15000, 'pos_receipt_number' => 'A/124', 'idempotency_key' => $this->key()]);
        $this->assertSame(VoucherStatus::Redeemed, $v->fresh()->status);
        $this->assertSame(0, (int) $v->fresh()->balance);

        $this->expectException(DomainException::class);
        $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 100, 'pos_receipt_number' => 'A/125', 'idempotency_key' => $this->key()]);
    }

    public function test_redeem_rejects_overdraft_and_dummy_receipts(): void
    {
        $v = $this->sell();
        $r = app(VoucherRedeemer::class);
        foreach (['0000', '1111', '1234', 'test'] as $bad) {
            try {
                $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 100, 'pos_receipt_number' => $bad, 'idempotency_key' => $this->key()]);
                $this->fail("receipt {$bad} accepted");
            } catch (DomainException $e) {
                $this->assertSame('receipt.invalid', $e->key);
            }
        }
        try {
            $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 20001, 'pos_receipt_number' => 'A/1', 'idempotency_key' => $this->key()]);
            $this->fail('overdraft accepted');
        } catch (DomainException $e) {
            $this->assertSame('voucher.insufficient_balance', $e->key);
        }
        $this->assertSame(20000, (int) $v->fresh()->balance);
    }

    public function test_spv_single_use_consumes_full_value_and_fiscalises_only_surcharge(): void
    {
        $v = app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), [
            'template_id' => $this->spv->id, 'payment_method' => 'CARD', 'recipient_phone' => '600100200', 'pos_receipt_number' => 'PAR/77', 'idempotency_key' => $this->key(),
        ]);
        $r = app(VoucherRedeemer::class);
        try {
            $r->redeem($this->waiterCtx(), ['code' => $v->code, 'bill_total' => 35000, 'pos_receipt_number' => 'R/9', 'idempotency_key' => $this->key()]);
            $this->fail('scope confirmation not required');
        } catch (DomainException $e) {
            $this->assertSame('voucher.scope_unconfirmed', $e->key);
        }
        $tx = $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 1, 'bill_total' => 35000, 'pos_receipt_number' => 'R/9', 'scope_confirmed' => true, 'idempotency_key' => $this->key()]);
        $this->assertSame(-30000, (int) $tx->amount);
        $this->assertSame(5000, (int) $tx->fiscal_amount);
        $this->assertSame(VoucherStatus::Redeemed, $v->fresh()->status);
    }

    public function test_void_window_for_waiter_and_manager_override(): void
    {
        $v = $this->sell();
        $r = app(VoucherRedeemer::class);
        $tx = $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 5000, 'pos_receipt_number' => 'A/1', 'idempotency_key' => $this->key()]);

        $this->travel(16)->minutes();
        try {
            $r->void($this->waiterCtx(), $tx->id, 'pomyłka stolika', $this->key());
            $this->fail('waiter void after 15 min allowed');
        } catch (DomainException $e) {
            $this->assertSame('auth.manager_required', $e->key);
        }
        $void = $r->void($this->waiterCtx()->withAuthorization($this->managerRole), $tx->id, 'pomyłka stolika', $this->key());
        $this->assertSame(5000, (int) $void->amount);
        $this->assertSame(VoucherStatus::Active, $v->fresh()->status);
        $this->assertSame(20000, (int) $v->fresh()->balance);

        $this->expectException(DomainException::class);
        $r->void($this->managerCtx(), $tx->id, 'drugi raz', $this->key());
    }

    public function test_receipt_correction_keeps_ledger_and_is_audited(): void
    {
        $v = $this->sell();
        $r = app(VoucherRedeemer::class);
        $tx = $r->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 5000, 'pos_receipt_number' => 'A/1OO', 'idempotency_key' => $this->key()]);
        try {
            $r->correctReceipt($this->waiterCtx(), $tx->id, 'A/100', 'literówka');
            $this->fail('waiter corrected receipt');
        } catch (DomainException $e) {
            $this->assertSame('auth.manager_required', $e->key);
        }
        $r->correctReceipt($this->managerCtx(), $tx->id, 'A/100', 'literówka');
        $this->assertSame('A/100', $tx->fresh()->load('corrections')->currentReceiptNumber());
        $this->assertSame('A/1OO', $tx->fresh()->pos_receipt_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'voucher.receipt_corrected']);
    }

    public function test_ledger_is_append_only_in_database(): void
    {
        $v = $this->sell();
        $this->expectException(QueryException::class);
        DB::table('voucher_transactions')->where('voucher_id', $v->id)->update(['amount' => 1]);
    }

    public function test_paper_blank_cannot_be_redeemed_before_activation(): void
    {
        $series = app(VoucherIssuer::class)->generatePaperSeries($this->ownerCtx(), $this->openMpv, 3, null, 'Druk 2026');
        $blank = $series->vouchers()->first();
        $this->assertSame(VoucherStatus::Generated, $blank->status);
        $p = app(VoucherRedeemer::class)->preview($this->company, $this->loc1, $blank->code);
        $this->assertFalse($p['redeemable']);

        $active = app(VoucherIssuer::class)->activatePaper($this->waiterCtx(), ['code' => $blank->code, 'amount' => 15000, 'payment_method' => 'CARD', 'idempotency_key' => $this->key()]);
        $this->assertSame(VoucherStatus::Active, $active->status);
        $this->assertSame(15000, (int) $active->balance);
        $this->assertSame($this->loc1->id, $active->issuing_location_id);
    }

    public function test_promo_requires_manager_and_has_zero_clearing(): void
    {
        try {
            app(VoucherIssuer::class)->issuePromo($this->waiterCtx(), ['template_id' => $this->promo->id, 'campaign_name' => 'Instagram', 'idempotency_key' => $this->key()]);
            $this->fail('waiter issued promo');
        } catch (DomainException $e) {
            $this->assertSame('auth.manager_required', $e->key);
        }
        $v = app(VoucherIssuer::class)->issuePromo($this->managerCtx(), ['template_id' => $this->promo->id, 'campaign_name' => 'Instagram', 'idempotency_key' => $this->key()]);
        $this->assertSame(0, (int) $v->paid_amount);
        $tx = app(VoucherRedeemer::class)->redeem($this->waiterCtx($this->loc2, LocationStaff::where('location_id', $this->loc2->id)->first()),
            ['code' => $v->code, 'pos_receipt_number' => 'X/55', 'scope_confirmed' => true, 'idempotency_key' => $this->key()]);
        $this->assertTrue($tx->is_promo);
        $this->assertSame(0, (int) $tx->clearing_value);
        $this->assertDatabaseMissing('accounting_documents', ['voucher_id' => $v->id]);
    }

    public function test_two_level_clearing(): void
    {
        // Sold in Lokal 1 (entity A), redeemed in Lokal 2 (entity B): A owes B.
        $v = $this->sell();
        $loc2Waiter = LocationStaff::where('location_id', $this->loc2->id)->first();
        app(VoucherRedeemer::class)->redeem($this->waiterCtx($this->loc2, $loc2Waiter), ['code' => $v->code, 'amount' => 12000, 'pos_receipt_number' => 'B/1', 'idempotency_key' => $this->key()]);
        // Another one sold & redeemed in Lokal 1: internal to entity A, no compensation.
        $w = $this->sell();
        app(VoucherRedeemer::class)->redeem($this->waiterCtx(), ['code' => $w->code, 'amount' => 3000, 'pos_receipt_number' => 'A/2', 'idempotency_key' => $this->key()]);

        $c = app(ClearingService::class);
        $m = $c->legalEntityMatrix($this->company, now()->subDay(), now()->addDay());
        $this->assertCount(1, $m['net']);
        $this->assertSame($this->entityA->id, $m['net'][0]['payer_id']);
        $this->assertSame($this->entityB->id, $m['net'][0]['payee_id']);
        $this->assertSame(12000, $m['net'][0]['amount']);

        $bal = $c->locationBalance($this->company, $this->loc1, now()->subDay(), now()->addDay());
        $this->assertSame(12000, $bal['sold_here_redeemed_elsewhere']);
        $this->assertSame(3000, $bal['sold_here_redeemed_here']);
    }

    public function test_expiry_moves_balance_to_breakage(): void
    {
        $v = $this->sell();
        $this->travel(400)->days();
        $this->assertSame(1, app(VoucherLifecycle::class)->expireDue());
        $v->refresh();
        $this->assertSame(VoucherStatus::Expired, $v->status);
        $this->assertSame(0, (int) $v->balance);
        $this->assertSame(-20000, (int) $v->transactions()->where('type', 'EXPIRE')->value('amount'));
    }

    public function test_selected_locations_scope(): void
    {
        $this->mpv->update(['location_scope' => 'SELECTED_LOCATIONS']);
        $this->mpv->locations()->sync([$this->loc1->id]);
        $v = $this->sell();
        $p = app(VoucherRedeemer::class)->preview($this->company, $this->loc2, $v->code);
        $this->assertFalse($p['redeemable']);
        $this->assertTrue(app(VoucherRedeemer::class)->preview($this->company, $this->loc1, $v->code)['redeemable']);
    }

    public function test_vouchers_are_isolated_between_companies(): void
    {
        $v = $this->sell();
        $first = $this->company;
        $this->makeTenant('kawiarnia');
        $this->expectException(DomainException::class);
        app(VoucherRedeemer::class)->preview($this->company, $this->loc1, $v->code);
        $this->assertNotSame($first->id, $this->company->id);
    }

    public function test_legacy_oryvo_qr_prefix_is_still_accepted(): void
    {
        $v = $this->sell();
        $this->assertSame($v->code_normalized, Voucher::normalizeCode('ORYVO:V:'.$v->code_normalized));
        $this->assertTrue(app(VoucherRedeemer::class)->preview($this->company, $this->loc1, 'OVYLY:V:'.$v->code_normalized)['redeemable']);
        $this->assertTrue(DynamicToken::looksLikeToken('ORYVO:T:abc.def'));
    }
}
