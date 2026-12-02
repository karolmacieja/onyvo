<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Booking notifications (manage link, reminders) and marketing automations (birthday, reactivation, welcome). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('manage_token', 40)->nullable()->unique()->after('uuid');
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // BIRTHDAY | REACTIVATION | WELCOME
            $table->boolean('active')->default(false);
            $table->string('channel', 10)->default('email'); // email | sms | push
            $table->string('subject')->nullable();
            $table->text('body');
            $table->unsignedSmallInteger('inactive_days')->nullable(); // REACTIVATION
            $table->unsignedSmallInteger('cooldown_days')->default(90); // do not repeat for the same customer
            $table->unsignedInteger('bonus_points')->default(0);
            $table->foreignId('reward_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('voucher_template_id')->nullable()->constrained()->nullOnDelete(); // PROMO template
            $table->timestamps();
            $table->unique(['company_id', 'kind']);
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_membership_id')->constrained()->cascadeOnDelete();
            $table->string('period_key', 20); // e.g. 2026 (birthday), date of run
            $table->boolean('delivered')->default(false);
            $table->json('granted')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['automation_id', 'company_membership_id', 'period_key'], 'automation_runs_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automations');
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['manage_token', 'reminder_sent_at', 'cancelled_at']));
    }
};
