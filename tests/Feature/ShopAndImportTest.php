<?php

namespace Tests\Feature;

use App\Enums\VoucherStatus;
use App\Exceptions\DomainException;
use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Payments\PaymentService;
use App\Services\Tenancy\Features;
use App\Services\Vouchers\LegacyImporter;
use App\Services\Vouchers\VoucherDeliveries;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherLifecycle;
use App\Services\Vouchers\VoucherOwnership;
use App\Services\Vouchers\VoucherRedeemer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ShopAndImportTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        PaymentGateway::create(['company_id' => $this->company->id, 'legal_entity_id' => $this->entityA->id, 'provider' => 'mock', 'credentials' => []]);
    }

    private function order(array $item = []): Order
    {
        return app(PaymentService::class)->createOrder($this->company, null, [array_merge(['template_id' => $this->openMpv->id, 'amount' => 15000, 'dedication' => 'Dla Ciebie'], $item)],
            ['email' => 'kupujacy@example.com', 'terms' => true]);
    }

    public function test_online_order_paid_once_issues_vouchers_from_online_location(): void
    {
        $order = $this->order();
        $this->assertSame(15000, (int) $order->amount);
        $svc = app(PaymentService::class);
        $req = Request::create('/', 'POST', ['order' => $order->uuid, 'result' => 'paid']);
        $svc->handleNotification($order->gateway, $req);
        $svc->handleNotification($order->gateway, $req); // duplicate notification
        $vouchers = Voucher::where('order_id', $order->id)->get();
        $this->assertCount(1, $vouchers);
        $v = $vouchers->first();
        $this->assertSame($this->online->id, $v->issuing_location_id);
        $this->assertSame('ONLINE', $v->channel);
        $this->assertSame('kupujacy@example.com', $v->recipient_email);
        $this->assertDatabaseHas('accounting_documents', ['voucher_id' => $v->id, 'type' => 'CONFIRMATION']);
    }

    public function test_scheduled_gift_is_hidden_until_send_date(): void
    {
        $order = $this->order(['send_at' => now()->addDays(3)->toDateTimeString(), 'recipient_email' => 'obdarowana@example.com']);
        app(PaymentService::class)->markPaid($order, 'x');
        $v = Voucher::where('order_id', $order->id)->first();
        $this->assertDatabaseHas('voucher_deliveries', ['voucher_id' => $v->id, 'status' => 'SCHEDULED']);
        $this->assertFalse(app(VoucherRedeemer::class)->preview($this->company, $this->loc1, $v->code)['redeemable']);
        $this->travel(4)->days();
        app(VoucherDeliveries::class)->sendDue();
        $this->assertDatabaseHas('voucher_deliveries', ['voucher_id' => $v->id, 'status' => 'SENT']);
    }

    public function test_refund_only_for_untouched_vouchers(): void
    {
        $order = $this->order();
        app(PaymentService::class)->markPaid($order, 'x');
        $v = Voucher::where('order_id', $order->id)->first();
        app(VoucherRedeemer::class)->redeem($this->waiterCtx(), ['code' => $v->code, 'amount' => 100, 'pos_receipt_number' => 'A/9', 'idempotency_key' => $this->key()]);
        try {
            app(VoucherLifecycle::class)->refund($this->ownerCtx(), $v->fresh(), 'odstąpienie');
            $this->fail('refund of used voucher');
        } catch (DomainException $e) {
            $this->assertSame('refund.used', $e->key);
        }
        $order2 = $this->order();
        app(PaymentService::class)->markPaid($order2, 'y');
        $w = Voucher::where('order_id', $order2->id)->first();
        app(VoucherLifecycle::class)->refund($this->ownerCtx(), $w, 'odstąpienie');
        $this->assertSame(VoucherStatus::Cancelled, $w->fresh()->status);
        $this->assertDatabaseHas('accounting_documents', ['voucher_id' => $w->id, 'type' => 'CORRECTION']);
    }

    public function test_claim_and_transfer(): void
    {
        $order = $this->order();
        app(PaymentService::class)->markPaid($order, 'x');
        $v = Voucher::where('order_id', $order->id)->first();
        $anna = User::create(['phone' => '+48600000001']);
        $piotr = User::create(['phone' => '+48600000002']);
        app(VoucherOwnership::class)->claim($this->company, $anna, $v->code);
        try {
            app(VoucherOwnership::class)->claim($this->company, $piotr, $v->code);
            $this->fail('owned voucher claimed by someone else');
        } catch (DomainException $e) {
            $this->assertSame('voucher.already_owned', $e->key);
        }
        app(VoucherOwnership::class)->transfer($this->company, $anna, $v->fresh(), '600000002');
        $this->assertSame($piotr->id, $v->fresh()->owner_user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'TRANSFER_OWNER']);
    }

    public function test_pending_owner_attached_on_first_login(): void
    {
        $v = app(VoucherIssuer::class)->sellStationary($this->waiterCtx(), [
            'template_id' => $this->mpv->id, 'payment_method' => 'CASH', 'recipient_email' => 'x@example.com', 'assign_to' => '+48 600 999 111', 'idempotency_key' => $this->key()]);
        $this->assertSame('+48600999111', $v->pending_owner_phone);
        $u = User::create(['phone' => '+48600999111']);
        $this->assertSame(1, app(VoucherOwnership::class)->attachPending($u));
        $this->assertSame($u->id, $v->fresh()->owner_user_id);
    }

    public function test_legacy_import_dry_run_commit_and_rollback(): void
    {
        $importer = app(LegacyImporter::class);
        $rows = [
            ['code' => 'ab-12 345', 'tax_type' => 'MPV', 'initial_value' => '200', 'remaining_value' => '150,50', 'expires_at' => now()->addYear()->format('d.m.Y'), 'location_code' => 'LOK-01'],
            ['code' => 'AB12345', 'tax_type' => 'MPV', 'initial_value' => '100', 'remaining_value' => '100', 'expires_at' => now()->addYear()->toDateString()],
            ['code' => 'XY-1', 'tax_type' => 'SPV', 'initial_value' => '100', 'remaining_value' => '100', 'expires_at' => now()->addYear()->toDateString()],
        ];
        $batch = $importer->dryRun($this->ownerCtx(), ImportBatch::IN_CIRCULATION, $rows, 'x.csv');
        $this->assertCount(2, $batch->errors, 'duplicate after normalization + SPV without VAT');
        try {
            $importer->commit($this->ownerCtx(), $batch);
            $this->fail('batch with errors committed');
        } catch (DomainException $e) {
            $this->assertSame('import.errors', $e->key);
        }
        $good = $importer->dryRun($this->ownerCtx(), ImportBatch::IN_CIRCULATION, [$rows[0]], 'ok.csv');
        $importer->commit($this->ownerCtx(), $good);
        $v = Voucher::where('code_normalized', 'AB12345')->first();
        $this->assertSame(15050, (int) $v->balance);
        $this->assertSame(VoucherStatus::PartiallyUsed, $v->status);
        $tx = $v->transactions()->first();
        $this->assertSame('MIGRATE_IMPORT', $tx->type->value);
        $this->assertTrue($tx->is_legacy);
        $this->assertSame(0, (int) $tx->paid_amount, 'legacy import never enters today\'s cash report');
        $importer->rollback($this->ownerCtx(), $good->fresh());
        $this->assertSame(VoucherStatus::Cancelled, $v->fresh()->status);
    }

    public function test_blank_pool_import_then_activation(): void
    {
        $importer = app(LegacyImporter::class);
        $batch = $importer->dryRun($this->ownerCtx(), ImportBatch::BLANK_POOL, [['code' => 'OLD-0001', 'tax_type' => 'MPV', 'initial_value' => '']], 'b.csv');
        $importer->commit($this->ownerCtx(), $batch);
        $v = Voucher::where('code_normalized', 'OLD0001')->first();
        $this->assertSame(VoucherStatus::Generated, $v->status);
        $a = app(VoucherIssuer::class)->activatePaper($this->waiterCtx(), ['code' => 'old 0001', 'amount' => 5000, 'payment_method' => 'CASH', 'idempotency_key' => $this->key()]);
        $this->assertSame(5000, (int) $a->balance);
        $this->expectException(DomainException::class);
        $importer->rollback($this->ownerCtx(), $batch->fresh());
    }

    public function test_on_the_fly_migration_requires_manager(): void
    {
        $data = ['code' => 'PAPIER-77', 'tax_type' => 'MPV', 'initial_value' => '100', 'remaining_value' => '100', 'expires_at' => now()->addMonth()->toDateString(), 'note' => 'stary bloczek'];
        try {
            app(LegacyImporter::class)->migrateOnTheFly($this->waiterCtx(), $data);
            $this->fail('waiter migrated');
        } catch (DomainException $e) {
            $this->assertSame('auth.manager_required', $e->key);
        }
        $v = app(LegacyImporter::class)->migrateOnTheFly($this->managerCtx(), $data);
        $this->assertTrue($v->is_legacy);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.on_the_fly']);
    }

    public function test_feature_flag_blocks_paper_but_keeps_history(): void
    {
        Features::setEnabled($this->company, 'vouchers.paper', false);
        $this->expectException(DomainException::class);
        app(VoucherIssuer::class)->generatePaperSeries($this->ownerCtx(), $this->mpv, 1, null, 'x');
    }
}
