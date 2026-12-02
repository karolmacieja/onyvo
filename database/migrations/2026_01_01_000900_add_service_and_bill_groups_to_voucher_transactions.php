<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * service_amount: the unused rest of a single-use voucher added to the bill as a service line.
 * redemption_group: several vouchers redeemed on one bill share a group id; bill totals live on the group's last row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_transactions', function (Blueprint $table) {
            $table->bigInteger('service_amount')->nullable()->after('surcharge');
            $table->string('redemption_group', 36)->nullable()->after('related_transaction_id');
            $table->index(['company_id', 'redemption_group']);
        });
    }

    public function down(): void
    {
        Schema::table('voucher_transactions', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'redemption_group']);
            $table->dropColumn(['service_amount', 'redemption_group']);
        });
    }
};
