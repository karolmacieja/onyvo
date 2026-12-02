<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers per company (memberships with isolated consents), the shared event history, loyalty ledger,
 * rewards catalog, missions, contests, physical cards, Web Push and wallet passes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('ACTIVE'); // ACTIVE | BLOCKED | LEFT
            $table->bigInteger('points_balance')->default(0);
            $table->integer('stamps_balance')->default(0);
            $table->unsignedBigInteger('lifetime_points')->default(0);
            $table->unsignedInteger('visits_count')->default(0);
            $table->foreignId('first_location_id')->nullable()->constrained('locations');
            $table->timestamp('last_visit_at')->nullable();
            // Consents granted to THIS company only (RODO isolation).
            $table->boolean('consent_marketing_email')->default(false);
            $table->boolean('consent_marketing_sms')->default(false);
            $table->boolean('consent_marketing_push')->default(false);
            $table->boolean('consent_terms')->default(false);
            $table->json('tags')->nullable(); // CRM tags (VIP...)
            $table->text('crm_note')->nullable();
            $table->date('birthday')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'company_id']);
        });

        Schema::create('consent_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_membership_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20); // email | sms | push | terms
            $table->boolean('granted');
            $table->string('source', 30); // pwa | scanner | panel | api | shop
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('customer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations');
            // MEMBERSHIP_JOINED | VOUCHER_PURCHASED | VOUCHER_REDEEMED | VOUCHER_CLAIMED | VOUCHER_TRANSFERRED |
            // LOYALTY_EARNED | REWARD_REDEEMED | REWARD_GRANTED | MISSION_COMPLETED | CONTEST_JOINED | BOOKING_* | VISIT
            $table->string('type', 40);
            $table->nullableMorphs('subject');
            $table->bigInteger('amount')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->index(['company_id', 'type', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });

        Schema::create('loyalty_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40); // printed QR/barcode of a physical plastic card
            $table->foreignId('company_membership_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('UNASSIGNED'); // UNASSIGNED | ACTIVE | BLOCKED
            $table->timestamps();
            $table->unique(['company_id', 'number']);
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('cost_points')->nullable();
            $table->unsignedInteger('cost_stamps')->nullable();
            $table->string('location_scope', 20)->default('ALL_LOCATIONS');
            $table->unsignedInteger('stock')->nullable();
            $table->unsignedSmallInteger('valid_days')->default(30); // after claiming
            $table->boolean('active')->default(true);
            $table->string('image_path')->nullable();
            $table->timestamps();
        });

        Schema::create('reward_locations', function (Blueprint $table) {
            $table->foreignId('reward_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['reward_id', 'location_id']);
        });

        Schema::create('user_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reward_id')->constrained();
            $table->string('status', 20)->default('AVAILABLE'); // AVAILABLE | USED | EXPIRED | CANCELLED
            $table->string('source', 20); // POINTS | STAMPS | MANUAL | MISSION | CONTEST
            $table->foreignId('only_location_id')->nullable()->constrained('locations'); // manual grant limited to one point
            $table->string('reason')->nullable();
            $table->foreignId('granted_by_panel_user_id')->nullable()->constrained('panel_users');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('used_location_id')->nullable()->constrained('locations');
            $table->foreignId('used_staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('used_device_id')->nullable()->constrained('devices');
            $table->timestamps();
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('company_membership_id')->constrained();
            // EARN | SPEND | MANUAL | MISSION_BONUS | CONTEST_PRIZE | WELCOME | VOID | EXPIRE
            $table->string('type', 20);
            $table->bigInteger('points')->default(0);
            $table->integer('stamps')->default(0);
            $table->bigInteger('bill_amount')->nullable();
            $table->string('pos_receipt_number', 64)->nullable();
            $table->foreignId('user_reward_id')->nullable()->constrained();
            $table->foreignId('related_transaction_id')->nullable()->constrained('loyalty_transactions');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->foreignId('device_id')->nullable()->constrained('devices');
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->string('reason')->nullable();
            $table->string('idempotency_key', 100);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('missions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            // VISITS (X visits) | DISTINCT_LOCATIONS | SPEND (amount in grosze) | VOUCHER_REDEMPTIONS | SURVEY
            $table->string('kind', 30);
            $table->unsignedBigInteger('target');
            $table->string('period', 10)->default('MONTH'); // MONTH | ALL_TIME | CAMPAIGN
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('reward_points')->default(0);
            $table->foreignId('reward_id')->nullable()->constrained();
            $table->boolean('repeatable')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mission_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_membership_id')->constrained()->cascadeOnDelete();
            $table->string('period_key', 10); // YYYY-MM or "all"
            $table->unsignedBigInteger('progress')->default(0);
            $table->json('seen_locations')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['mission_id', 'company_membership_id', 'period_key'], 'mission_progress_unique');
        });

        Schema::create('contests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('rules')->nullable();
            $table->string('mode', 10); // DRAW | RANKING
            $table->string('entry_rule', 20)->default('OPT_IN'); // OPT_IN (join in PWA) | VISITS (each visit = entry) | SPEND
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('winners_count')->default(1);
            $table->string('prize_kind', 10); // REWARD | VOUCHER | POINTS
            $table->foreignId('prize_reward_id')->nullable()->constrained('rewards');
            $table->foreignId('prize_voucher_template_id')->nullable()->constrained('voucher_templates');
            $table->unsignedInteger('prize_points')->nullable();
            $table->string('status', 20)->default('ACTIVE'); // DRAFT | ACTIVE | FINISHED
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('contest_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_membership_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('score')->default(0);
            $table->unsignedInteger('tickets')->default(1);
            $table->boolean('is_winner')->default(false);
            $table->unsignedSmallInteger('rank')->nullable();
            $table->json('prize')->nullable();
            $table->timestamps();
            $table->unique(['contest_id', 'company_membership_id'], 'contest_entries_unique');
        });

        Schema::create('used_tokens', function (Blueprint $table) {
            $table->string('jti', 64)->primary(); // one-time dynamic QR tokens
            $table->timestamp('expires_at')->index();
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->string('endpoint_hash', 64)->unique();
            $table->string('p256dh');
            $table->string('auth');
            $table->timestamps();
        });

        Schema::create('wallet_passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('platform', 10); // apple | google
            $table->string('kind', 10); // loyalty | voucher
            $table->unsignedBigInteger('subject_id'); // membership id or voucher id
            $table->string('serial', 64)->unique();
            $table->string('auth_token', 64); // Apple web service auth
            $table->string('push_token')->nullable();
            $table->string('device_library_id')->nullable();
            $table->timestamp('last_updated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['wallet_passes', 'push_subscriptions', 'used_tokens', 'contest_entries', 'contests',
            'mission_progress', 'missions', 'loyalty_transactions', 'user_rewards', 'reward_locations', 'rewards',
            'loyalty_cards', 'customer_events', 'consent_logs', 'company_memberships'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
