<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'manual_payment_data')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->text('manual_payment_data')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'manual_payment_data')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('manual_payment_data');
            });
        }
    }
};
