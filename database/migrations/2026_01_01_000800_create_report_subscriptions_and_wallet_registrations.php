<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recurring report e-mails (e.g. clearing on the 1st of the month for the accounting office).
        Schema::create('report_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('panel_user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete(); // null = operator report
            $table->string('report_key', 60);
            $table->string('frequency', 10); // DAILY | WEEKLY | MONTHLY
            $table->string('format', 5); // pdf | xlsx | csv
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable(); // extra recipient (e.g. accountant); owner always receives it
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });

        // Apple Wallet web service: one pass can be installed on several devices.
        Schema::create('wallet_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_pass_id')->constrained()->cascadeOnDelete();
            $table->string('device_library_id', 128);
            $table->string('push_token', 255);
            $table->timestamps();
            $table->unique(['wallet_pass_id', 'device_library_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_registrations');
        Schema::dropIfExists('report_subscriptions');
    }
};
