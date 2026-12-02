<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 4A/4B: native apps. Push tokens of the shared OVYLY App (company_id = null) and of dedicated white-label
 * apps (company_id = that company only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('native_push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token', 255)->unique(); // Expo push token
            $table->string('platform', 10); // ios | android
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('native_push_tokens');
    }
};
