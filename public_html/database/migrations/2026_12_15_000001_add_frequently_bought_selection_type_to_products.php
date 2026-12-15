<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Older installs lack this column, so "frequently bought together" could not be saved. Only adds it. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'frequently_bought_selection_type')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('frequently_bought_selection_type', 19)->nullable()->default('product');
            });
        }
    }

    public function down(): void
    {
        // Left in place on purpose: removing it would discard the shop's saved choices.
    }
};
