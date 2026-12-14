<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Delivery staff. Only adds; table and column names match the existing models. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('delivery_boys')) {
            Schema::create('delivery_boys', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('user_id')->index();
                $table->double('total_collection', 20, 2)->default(0);
                $table->double('total_earning', 20, 2)->default(0);
                $table->double('monthly_salary', 20, 2)->nullable();
                $table->double('order_commission', 20, 2)->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('delivery_histories')) {
            Schema::create('delivery_histories', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('order_id')->index();
                $table->integer('delivery_boy_id')->index();
                $table->string('delivery_status', 20);
                $table->string('payment_type', 30)->nullable();
                $table->double('earning', 20, 2)->default(0);
                $table->double('collection', 20, 2)->default(0);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('delivery_boy_payments')) {
            Schema::create('delivery_boy_payments', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('user_id')->index();
                $table->double('payment', 20, 2);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('delivery_boy_collections')) {
            Schema::create('delivery_boy_collections', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('user_id')->index();
                $table->double('collection_amount', 20, 2);
                $table->timestamps();
            });
        }

        $columns = [
            'assign_delivery_boy' => fn (Blueprint $t) => $t->integer('assign_delivery_boy')->nullable()->index(),
            'delivery_history_date' => fn (Blueprint $t) => $t->timestamp('delivery_history_date')->nullable(),
            'cancel_request' => fn (Blueprint $t) => $t->boolean('cancel_request')->default(0),
            'cancel_request_at' => fn (Blueprint $t) => $t->timestamp('cancel_request_at')->nullable(),
        ];
        foreach ($columns as $name => $add) {
            if (!Schema::hasColumn('orders', $name)) {
                Schema::table('orders', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        // Kept on purpose: these hold cash and pay records.
    }
};
