<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google reviews, audit log, outgoing message log, POS integration log and the Stage 5 extension modules
 * (Bookings, CRM segments, Marketing campaigns).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 40)->unique();
            $table->string('channel', 10); // email | sms | push | print | pwa
            $table->string('trigger', 20); // LOYALTY_SCAN | VOUCHER_REDEEM | MANUAL | PRINT
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->string('status', 20)->default('SCHEDULED'); // SCHEDULED | SENT | SKIPPED | FAILED
            $table->timestamp('scheduled_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('review_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_invitation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);
            $table->string('target', 10)->default('google'); // google | manager
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('feedback_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact')->nullable();
            $table->text('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rating_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->decimal('rating', 3, 2);
            $table->unsignedInteger('reviews_count');
            $table->date('taken_on');
            $table->unique(['location_id', 'taken_on']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 20); // panel_user | staff | device | user | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('staff_member_id')->nullable()->constrained('staff_members')->nullOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->string('reason')->nullable();
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'action', 'created_at']);
        });

        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10); // email | sms | push
            $table->string('recipient');
            $table->string('kind', 40);
            $table->string('status', 20); // SENT | FAILED | BOUNCED
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['channel', 'status', 'created_at']);
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('integration', 20); // idpos | stripe | przelewy24 | payu | tpay | google | fakturownia
            $table->string('direction', 3); // in | out
            $table->string('event');
            $table->boolean('success');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['integration', 'created_at']);
        });

        Schema::create('pos_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // mock | idpos
            $table->text('credentials')->nullable(); // encrypted
            $table->boolean('active')->default(true);
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamps();
            $table->unique(['location_id', 'provider']);
        });

        // --- Stage 5: Bookings ---
        Schema::create('booking_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // "Stolik 4", "Fotel 1", "Pokój 12", "Trener A"
            $table->string('kind', 20)->default('TABLE'); // TABLE | ROOM | STATION | SERVICE | CLASS
            $table->unsignedSmallInteger('capacity')->default(2);
            $table->unsignedSmallInteger('slot_minutes')->default(120);
            $table->json('opening_hours')->nullable(); // {"1": ["12:00","22:00"], ...} ISO weekday
            $table->unsignedBigInteger('price')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_resource_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_name');
            $table->string('guest_phone', 32)->nullable();
            $table->string('guest_email')->nullable();
            $table->unsignedSmallInteger('party_size')->default(2);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('PENDING'); // PENDING | CONFIRMED | COMPLETED | NO_SHOW | CANCELLED
            $table->text('note')->nullable();
            $table->string('source', 10)->default('pwa'); // pwa | panel | api
            $table->timestamps();
            $table->index(['booking_resource_id', 'starts_at']);
        });

        // --- Stage 5: Marketing ---
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('channel', 10); // email | sms | push
            $table->string('subject')->nullable();
            $table->text('body');
            $table->json('segment')->nullable(); // {rfm?: "champions", tag?: "VIP", inactive_days?: 60}
            $table->string('status', 20)->default('DRAFT'); // DRAFT | SCHEDULED | SENDING | SENT | CANCELLED
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('panel_users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['campaigns', 'bookings', 'booking_resources', 'pos_connections', 'integration_logs', 'message_logs',
            'audit_logs', 'rating_snapshots', 'feedback_messages', 'review_clicks', 'review_invitations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
