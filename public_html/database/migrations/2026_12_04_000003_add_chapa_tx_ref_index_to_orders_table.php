<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'tx_ref')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('tx_ref', 120)->nullable()->after('payment_details');
            });
        }

        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'tx_ref')) {
            $driver = DB::getDriverName();
            if (!$this->indexExists('orders', 'idx_orders_payment_type_tx_ref', $driver)) {
                DB::statement('CREATE INDEX `idx_orders_payment_type_tx_ref` ON `orders` (`payment_type`, `tx_ref`)');
            }

            // Backfill existing Chapa orders so callbacks/webhooks hit the index immediately.
            DB::table('orders')
                ->where('payment_type', 'chapa')
                ->whereNull('tx_ref')
                ->whereNotNull('payment_details')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        $details = json_decode((string) $row->payment_details, true);
                        if (is_array($details) && !empty($details['tx_ref']) && is_string($details['tx_ref'])) {
                            DB::table('orders')
                                ->where('id', $row->id)
                                ->update(['tx_ref' => substr($details['tx_ref'], 0, 120)]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('orders')) {
            return;
        }

        $driver = DB::getDriverName();
        if ($this->indexExists('orders', 'idx_orders_payment_type_tx_ref', $driver)) {
            if ($driver === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS `idx_orders_payment_type_tx_ref`');
            } else {
                DB::statement('DROP INDEX `idx_orders_payment_type_tx_ref` ON `orders`');
            }
        }

        if (Schema::hasColumn('orders', 'tx_ref')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('tx_ref');
            });
        }
    }

    private function indexExists(string $table, string $indexName, string $driver): bool
    {
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
            return count($rows) > 0;
        }
        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list(`{$table}`)");
            foreach ($rows as $row) {
                if (($row->name ?? '') === $indexName) {
                    return true;
                }
            }
        }

        return false;
    }
};
