<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Floor staff: waiters/managers with per-location PINs, paired devices (tablets/phones), cash shifts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_user_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panel_user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->unique(['panel_user_id', 'location_id']);
        });

        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('location_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20); // WAITER | MANAGER
            // Deterministic keyed hash (HMAC-SHA256 of location + PIN): unique per location, PINs may repeat elsewhere.
            $table->string('pin_hash', 64);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['location_id', 'pin_hash']);
            $table->unique(['location_id', 'staff_member_id']);
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('pairing_code_hash', 64)->nullable()->unique();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by_staff_id')->nullable()->constrained('staff_members');
            $table->foreignId('closed_by_staff_id')->nullable()->constrained('staff_members');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('declared_cash')->nullable(); // cash counted in the drawer at close
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['location_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        foreach (['shifts', 'devices', 'location_staff', 'staff_members', 'panel_user_locations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
