<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        $indexes = [
            ['table' => 'translations', 'name' => 'idx_translations_lang_key', 'mysql' => '(`lang`, `lang_key`(191))', 'generic' => '(`lang`, `lang_key`)', 'unique' => false],
            ['table' => 'cities', 'name' => 'idx_cities_state_id', 'mysql' => '(`state_id`)', 'generic' => '(`state_id`)', 'unique' => false],
            ['table' => 'states', 'name' => 'idx_states_country_id', 'mysql' => '(`country_id`)', 'generic' => '(`country_id`)', 'unique' => false],
            ['table' => 'carts', 'name' => 'idx_carts_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)', 'unique' => false],
            ['table' => 'carts', 'name' => 'idx_carts_temp_user_id', 'mysql' => '(`temp_user_id`(191))', 'generic' => '(`temp_user_id`)', 'unique' => false],
            ['table' => 'carts', 'name' => 'idx_carts_product_id', 'mysql' => '(`product_id`)', 'generic' => '(`product_id`)', 'unique' => false],
            ['table' => 'product_stocks', 'name' => 'idx_product_stocks_product_variant', 'mysql' => '(`product_id`, `variant`(191))', 'generic' => '(`product_id`, `variant`)', 'unique' => false],
            ['table' => 'orders', 'name' => 'idx_orders_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)', 'unique' => false],
            ['table' => 'orders', 'name' => 'idx_orders_seller_id', 'mysql' => '(`seller_id`)', 'generic' => '(`seller_id`)', 'unique' => false],
            ['table' => 'orders', 'name' => 'idx_orders_combined_order_id', 'mysql' => '(`combined_order_id`)', 'generic' => '(`combined_order_id`)', 'unique' => false],
            ['table' => 'orders', 'name' => 'idx_orders_status', 'mysql' => '(`payment_status`, `delivery_status`)', 'generic' => '(`payment_status`, `delivery_status`)', 'unique' => false],
            ['table' => 'orders', 'name' => 'uniq_orders_code', 'mysql' => '(`code`(64))', 'generic' => '(`code`)', 'unique' => true],
            ['table' => 'order_details', 'name' => 'idx_order_details_order_id', 'mysql' => '(`order_id`)', 'generic' => '(`order_id`)', 'unique' => false],
            ['table' => 'order_details', 'name' => 'idx_order_details_product_id', 'mysql' => '(`product_id`)', 'generic' => '(`product_id`)', 'unique' => false],
            ['table' => 'order_details', 'name' => 'idx_order_details_seller_id', 'mysql' => '(`seller_id`)', 'generic' => '(`seller_id`)', 'unique' => false],
            ['table' => 'combined_orders', 'name' => 'idx_combined_orders_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)', 'unique' => false],
            ['table' => 'uploads', 'name' => 'idx_uploads_deleted_at', 'mysql' => '(`deleted_at`)', 'generic' => '(`deleted_at`)', 'unique' => false],
            ['table' => 'wallets', 'name' => 'idx_wallets_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)', 'unique' => false],
            ['table' => 'addresses', 'name' => 'idx_addresses_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)', 'unique' => false],
            ['table' => 'wishlists', 'name' => 'idx_wishlists_user_product', 'mysql' => '(`user_id`, `product_id`)', 'generic' => '(`user_id`, `product_id`)', 'unique' => false],
            ['table' => 'categories', 'name' => 'idx_categories_parent_level', 'mysql' => '(`parent_id`, `level`, `order_level`)', 'generic' => '(`parent_id`, `level`, `order_level`)', 'unique' => false],
            ['table' => 'languages', 'name' => 'idx_languages_code_status', 'mysql' => '(`code`, `status`)', 'generic' => '(`code`, `status`)', 'unique' => false],
        ];

        foreach ($indexes as $idx) {
            if (!Schema::hasTable($idx['table']) || $this->indexExists($idx['table'], $idx['name'], $driver)) {
                continue;
            }
            $cols = in_array($driver, ['mysql', 'mariadb'], true) ? $idx['mysql'] : $idx['generic'];
            $uniqueSql = $idx['unique'] ? 'UNIQUE ' : '';
            DB::statement("CREATE {$uniqueSql}INDEX `{$idx['name']}` ON `{$idx['table']}` {$cols}");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        $indexes = [
            ['translations', 'idx_translations_lang_key'],
            ['cities', 'idx_cities_state_id'],
            ['states', 'idx_states_country_id'],
            ['carts', 'idx_carts_user_id'],
            ['carts', 'idx_carts_temp_user_id'],
            ['carts', 'idx_carts_product_id'],
            ['product_stocks', 'idx_product_stocks_product_variant'],
            ['orders', 'idx_orders_user_id'],
            ['orders', 'idx_orders_seller_id'],
            ['orders', 'idx_orders_combined_order_id'],
            ['orders', 'idx_orders_status'],
            ['orders', 'uniq_orders_code'],
            ['order_details', 'idx_order_details_order_id'],
            ['order_details', 'idx_order_details_product_id'],
            ['order_details', 'idx_order_details_seller_id'],
            ['combined_orders', 'idx_combined_orders_user_id'],
            ['uploads', 'idx_uploads_deleted_at'],
            ['wallets', 'idx_wallets_user_id'],
            ['addresses', 'idx_addresses_user_id'],
            ['wishlists', 'idx_wishlists_user_product'],
            ['categories', 'idx_categories_parent_level'],
            ['languages', 'idx_languages_code_status'],
        ];

        foreach ($indexes as [$table, $name]) {
            if (!Schema::hasTable($table) || !$this->indexExists($table, $name, $driver)) {
                continue;
            }
            if ($driver === 'sqlite') {
                DB::statement("DROP INDEX IF EXISTS `{$name}`");
            } else {
                DB::statement("DROP INDEX `{$name}` ON `{$table}`");
            }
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
