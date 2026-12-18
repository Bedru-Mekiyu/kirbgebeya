<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the money of a cancelled order was sent back, and the coupon discount of each ordered item. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'refunded_at')) {
            Schema::table('orders', fn (Blueprint $table) => $table->timestamp('refunded_at')->nullable());
        }
        if (!Schema::hasColumn('order_details', 'coupon_discount')) {
            Schema::table('order_details', fn (Blueprint $table) => $table->double('coupon_discount', 20, 2)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('refunded_at'));
        Schema::table('order_details', fn (Blueprint $table) => $table->dropColumn('coupon_discount'));
    }
};
