<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher module: product templates, graphic designs, vouchers, the append-only ledger, online orders,
 * payment gateways, accounting documents, legacy imports and paper series.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('type', 30); // MONETARY | MONETARY_RESTRICTED | ITEM_PACKAGE
            $table->string('tax_mode', 10); // MPV | SPV | PROMO
            $table->unsignedTinyInteger('vat_rate')->nullable(); // SPV only: 5 | 8 | 23
            $table->unsignedBigInteger('face_value')->nullable(); // null = amount chosen at sale (in blanco)
            $table->json('amount_options')->nullable(); // online nominal options
            $table->unsignedBigInteger('min_amount')->nullable();
            $table->unsignedBigInteger('max_amount')->nullable();
            $table->unsignedBigInteger('price')->nullable(); // price paid (null = face value; PROMO = 0)
            $table->unsignedBigInteger('clearing_value')->nullable(); // PROMO: optional internal value
            $table->unsignedSmallInteger('validity_days')->default(365);
            $table->string('location_scope', 20)->default('ALL_LOCATIONS'); // ALL_LOCATIONS | SELECTED_LOCATIONS
            $table->string('usage_mode', 10)->default('MULTI'); // MULTI (until depleted) | SINGLE (no change)
            $table->text('scope_text')->nullable(); // "Zakres dozwolony" (e.g. TYLKO danie główne + deser)
            $table->text('exclusions_text')->nullable(); // "Wykluczenia" (e.g. BEZ alkoholu)
            $table->text('campaign_note')->nullable();
            $table->json('external_pos_category_ids')->nullable();
            $table->boolean('sold_online')->default(true);
            $table->boolean('sold_stationary')->default(true);
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('default_design_id')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('voucher_template_locations', function (Blueprint $table) {
            $table->foreignId('voucher_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['voucher_template_id', 'location_id']);
        });

        Schema::create('design_fonts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('family');
            $table->string('path');
            $table->string('format', 10); // ttf | otf | woff2
            $table->timestamps();
        });

        Schema::create('voucher_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category', 30)->default('classic'); // classic | birthday | christmas | valentine | b2b | contest
            $table->json('config'); // fonts, colors, background, logo, element positions/visibility, footer
            $table->string('background_path')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->string('season_from', 5)->nullable(); // MM-DD
            $table->string('season_to', 5)->nullable();
            $table->json('template_ids')->nullable(); // limited to these voucher templates (null = all)
            $table->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 20); // IN_CIRCULATION (A) | BLANK_POOL (B)
            $table->string('filename')->nullable();
            $table->string('status', 20); // DRY_RUN | COMMITTED | ROLLED_BACK
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->json('errors')->nullable();
            $table->json('payload')->nullable(); // normalized rows kept between dry-run and commit
            $table->foreignId('created_by')->nullable()->constrained('panel_users');
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();
        });

        Schema::create('paper_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voucher_template_id')->constrained();
            $table->string('name');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('face_value')->nullable(); // null = in blanco
            $table->foreignId('created_by')->nullable()->constrained('panel_users');
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voucher_template_id')->nullable()->constrained();
            $table->foreignId('voucher_design_id')->nullable()->constrained();
            $table->string('code', 64); // as printed
            $table->string('code_normalized', 64); // uppercase, no spaces/dashes
            $table->string('status', 20); // GENERATED | ACTIVE | PARTIALLY_USED | REDEEMED | EXPIRED | CANCELLED
            $table->string('type', 30);
            $table->string('tax_mode', 10);
            $table->unsignedTinyInteger('vat_rate')->nullable();
            $table->string('usage_mode', 10);
            $table->string('channel', 20); // ONLINE | STATIONARY | PAPER | LEGACY | PROMO
            $table->unsignedBigInteger('initial_value')->default(0);
            $table->unsignedBigInteger('balance')->default(0); // cache of the ledger, written under row lock
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->unsignedBigInteger('clearing_value')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->string('legacy_tax_type', 10)->nullable();
            $table->foreignId('issuing_location_id')->nullable()->constrained('locations');
            $table->foreignId('issuing_legal_entity_id')->nullable()->constrained('legal_entities');
            $table->string('location_scope', 20)->default('ALL_LOCATIONS');
            $table->text('scope_text')->nullable();
            $table->text('exclusions_text')->nullable();
            $table->text('campaign_note')->nullable();
            $table->string('campaign_name')->nullable();
            $table->json('external_pos_category_ids')->nullable();
            $table->foreignId('purchaser_user_id')->nullable()->constrained('users');
            $table->foreignId('owner_user_id')->nullable()->constrained('users');
            $table->string('pending_owner_phone', 32)->nullable(); // assigned to a not-yet-registered phone
            $table->string('pending_owner_email')->nullable();
            $table->string('purchaser_email')->nullable();
            $table->string('purchaser_nip', 20)->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone', 32)->nullable();
            $table->text('dedication')->nullable();
            $table->timestamp('visible_from')->nullable(); // scheduled delivery date
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches');
            $table->foreignId('paper_series_id')->nullable()->constrained('paper_series');
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('public_token', 48)->unique(); // URL token for the digital voucher / PDF
            $table->timestamps();
            $table->unique(['company_id', 'code_normalized']);
            $table->index(['company_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('voucher_locations', function (Blueprint $table) {
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['voucher_id', 'location_id']);
        });

        Schema::create('voucher_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('voucher_id')->constrained();
            $table->string('type', 20); // ISSUE | REDEEM | VOID | REFUND | EXPIRE | MIGRATE_IMPORT
            $table->bigInteger('amount'); // signed balance delta, grosze
            $table->unsignedBigInteger('balance_after');
            $table->string('tax_mode', 10);
            $table->string('channel', 20)->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->boolean('is_promo')->default(false);
            $table->bigInteger('clearing_value')->default(0); // value used in financial clearing (0 for PROMO)
            $table->bigInteger('paid_amount')->default(0); // money received (ISSUE) or returned (REFUND, negative)
            $table->string('payment_method', 10)->nullable(); // CASH | CARD | ONLINE | NONE
            $table->string('idempotency_key', 100);
            $table->foreignId('related_transaction_id')->nullable()->constrained('voucher_transactions');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities');
            $table->foreignId('issuing_location_id')->nullable()->constrained('locations');
            $table->foreignId('issuing_legal_entity_id')->nullable()->constrained('legal_entities');
            $table->foreignId('redeeming_location_id')->nullable()->constrained('locations');
            $table->foreignId('redeeming_legal_entity_id')->nullable()->constrained('legal_entities');
            $table->foreignId('device_id')->nullable()->constrained('devices');
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->string('pos_receipt_number', 64)->nullable();
            $table->bigInteger('bill_total')->nullable();
            $table->bigInteger('surcharge')->nullable(); // guest top-up above the voucher amount
            $table->bigInteger('fiscal_amount')->nullable(); // amount to register on the fiscal printer
            $table->boolean('scope_confirmed')->default(false); // waiter confirmed bill vs voucher scope
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'type', 'created_at']);
            $table->index(['location_id', 'created_at']);
            $table->index(['voucher_id', 'id']);
        });

        Schema::create('receipt_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('voucher_transaction_id')->constrained();
            $table->string('old_number', 64)->nullable();
            $table->string('new_number', 64);
            $table->string('reason');
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained();
            $table->string('provider', 20); // mock | stripe | przelewy24 | payu | tpay
            $table->text('credentials')->nullable(); // encrypted JSON
            $table->boolean('sandbox')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_gateway_id')->nullable()->constrained();
            $table->foreignId('location_id')->constrained(); // virtual online shop location
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('status', 20)->default('PENDING'); // PENDING | PAID | FAILED | CANCELLED | REFUNDED
            $table->unsignedBigInteger('amount');
            $table->string('buyer_email');
            $table->string('buyer_name')->nullable();
            $table->string('buyer_nip', 20)->nullable();
            $table->string('buyer_company')->nullable();
            $table->json('items'); // [{template_id, amount, design_id, recipient..., dedication, send_at}]
            $table->string('gateway_ref')->nullable()->index();
            $table->json('gateway_payload')->nullable();
            $table->boolean('terms_accepted')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained();
            $table->string('type', 20);
            $table->string('period', 7); // YYYY-MM
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['legal_entity_id', 'type', 'period']);
        });

        Schema::create('accounting_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('legal_entity_id')->constrained();
            // NOTE (nota księgowa MPV B2B) | CONFIRMATION (B2C MPV) | INVOICE (SPV) | CORRECTION | INTERCOMPANY_NOTE
            $table->string('type', 20);
            $table->string('number', 40);
            $table->foreignId('voucher_id')->nullable()->constrained();
            $table->foreignId('order_id')->nullable()->constrained();
            $table->foreignId('voucher_transaction_id')->nullable()->constrained();
            $table->foreignId('related_document_id')->nullable()->constrained('accounting_documents');
            $table->string('buyer_name')->nullable();
            $table->string('buyer_nip', 20)->nullable();
            $table->string('buyer_email')->nullable();
            $table->bigInteger('gross_amount');
            $table->unsignedTinyInteger('vat_rate')->nullable();
            $table->bigInteger('vat_amount')->default(0);
            $table->string('external_provider', 20)->nullable(); // fakturownia | wfirma | ifirma
            $table->string('external_id')->nullable();
            $table->string('ksef_status', 20)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['legal_entity_id', 'number']);
        });

        Schema::create('voucher_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('voucher_id')->constrained();
            $table->string('channel', 10); // email | sms
            $table->string('recipient');
            $table->string('status', 20)->default('SCHEDULED'); // SCHEDULED | SENT | FAILED | CANCELLED
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users');
            $table->boolean('is_resend')->default(false);
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        // Append-only enforcement at the database level (MySQL/MariaDB). phpMyAdmin users can't UPDATE/DELETE it either.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER voucher_transactions_no_update BEFORE UPDATE ON voucher_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'voucher_transactions is append-only'");
            DB::unprepared("CREATE TRIGGER voucher_transactions_no_delete BEFORE DELETE ON voucher_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'voucher_transactions is append-only'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS voucher_transactions_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS voucher_transactions_no_delete');
        }
        foreach (['voucher_deliveries', 'accounting_documents', 'document_sequences', 'orders', 'payment_gateways',
            'receipt_corrections', 'voucher_transactions', 'voucher_locations', 'vouchers', 'paper_series',
            'import_batches', 'voucher_designs', 'design_fonts', 'voucher_template_locations', 'voucher_templates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
