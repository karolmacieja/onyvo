<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff module: employee cards with benefit rules per group.
 *  - employee_groups: discount off duty / on duty, daily staff meal allowance, monthly discount limit, locations.
 *  - staff_members gain a group and a card (QR code + secret link token).
 *  - employee_attendance: who works on a given day (panel schedule, scanner PIN login, manager check-in).
 *  - employee_benefits: append-only register of meals and discounts (VOID rows reverse them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedTinyInteger('off_duty_discount_percent')->default(0);
            $table->unsignedTinyInteger('on_duty_discount_percent')->default(0);
            $table->bigInteger('meal_allowance')->default(0); // grosze per meal, 0 = no staff meals
            $table->unsignedTinyInteger('meals_per_day')->default(1);
            $table->bigInteger('monthly_discount_limit')->nullable(); // grosze, null = no limit
            $table->string('location_scope', 20)->default('ALL_LOCATIONS');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_group_locations', function (Blueprint $table) {
            $table->foreignId('employee_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['employee_group_id', 'location_id']);
        });

        Schema::table('staff_members', function (Blueprint $table) {
            $table->foreignId('employee_group_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->string('card_code', 20)->nullable()->after('phone');
            $table->string('card_token', 48)->nullable()->unique()->after('card_code');
            $table->timestamp('card_issued_at')->nullable()->after('card_token');
            $table->unique(['company_id', 'card_code']);
        });

        Schema::create('employee_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->string('source', 12); // SCHEDULE | PIN | MANAGER
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users')->nullOnDelete();
            $table->foreignId('authorized_by_staff_id')->nullable()->constrained('staff_members')->nullOnDelete();
            $table->timestamps();
            $table->unique(['staff_member_id', 'work_date', 'source']);
            $table->index(['company_id', 'work_date']);
        });

        Schema::create('employee_benefits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('staff_member_id')->constrained('staff_members'); // card holder
            $table->foreignId('employee_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained();
            $table->foreignId('device_id')->nullable()->constrained();
            $table->foreignId('served_by_staff_id')->nullable()->constrained('staff_members');
            $table->foreignId('panel_user_id')->nullable()->constrained('panel_users');
            $table->foreignId('shift_id')->nullable()->constrained('shifts');
            $table->string('type', 10); // MEAL | DISCOUNT | VOID
            $table->boolean('on_duty')->default(false);
            $table->string('duty_source', 12)->nullable();
            $table->bigInteger('bill_total');
            $table->bigInteger('meal_amount')->default(0); // part of the bill covered as a staff meal
            $table->bigInteger('discount_amount')->default(0); // employee discount on the rest
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->bigInteger('payable'); // what the employee pays
            $table->string('pos_receipt_number', 64)->nullable();
            $table->foreignId('related_benefit_id')->nullable()->constrained('employee_benefits');
            $table->string('note', 250)->nullable();
            $table->string('idempotency_key', 80);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['staff_member_id', 'created_at']);
            $table->index(['company_id', 'created_at']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('CREATE TRIGGER employee_benefits_no_update BEFORE UPDATE ON employee_benefits FOR EACH ROW SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'employee_benefits is append-only\'');
            DB::unprepared('CREATE TRIGGER employee_benefits_no_delete BEFORE DELETE ON employee_benefits FOR EACH ROW SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'employee_benefits is append-only\'');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS employee_benefits_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS employee_benefits_no_delete');
        }
        Schema::dropIfExists('employee_benefits');
        Schema::dropIfExists('employee_attendance');
        Schema::table('staff_members', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'card_code']);
            $table->dropConstrainedForeignId('employee_group_id');
            $table->dropColumn(['card_code', 'card_token', 'card_issued_at']);
        });
        Schema::dropIfExists('employee_group_locations');
        Schema::dropIfExists('employee_groups');
    }
};
