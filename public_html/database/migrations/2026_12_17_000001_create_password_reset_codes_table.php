<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Expiry, tries and number of reset codes per account. Only adds; see App\Services\PasswordResetCode. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('password_reset_codes')) {
            Schema::create('password_reset_codes', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->string('code_hash', 64)->nullable();
                $table->dateTime('expires_at')->nullable();
                $table->unsignedTinyInteger('tries')->default(0);
                $table->unsignedTinyInteger('sent')->default(0);
                $table->dateTime('counted_from');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_codes');
    }
};
