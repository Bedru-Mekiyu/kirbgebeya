<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Auth, cart, checkout, affiliate, notification, and stock indexes
     * to eliminate full-table scans under high write/authenticated concurrency.
     */
    private array $indexes = [
        ['table' => 'users', 'name' => 'idx_users_phone', 'cols' => ['phone'], 'mysql' => '(`phone`(20))', 'generic' => '(`phone`)'],
        ['table' => 'users', 'name' => 'idx_users_provider_id', 'cols' => ['provider_id'], 'mysql' => '(`provider_id`(50))', 'generic' => '(`provider_id`)'],
        ['table' => 'users', 'name' => 'idx_users_referral_code', 'cols' => ['referral_code'], 'mysql' => '(`referral_code`(191))', 'generic' => '(`referral_code`)'],
        ['table' => 'users', 'name' => 'idx_users_type_banned', 'cols' => ['user_type', 'banned'], 'mysql' => '(`user_type`(20), `banned`)', 'generic' => '(`user_type`, `banned`)'],
        ['table' => 'notifications', 'name' => 'idx_notifications_unread_recent', 'cols' => ['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'mysql' => '(`notifiable_type`(191), `notifiable_id`, `read_at`, `created_at`)', 'generic' => '(`notifiable_type`, `notifiable_id`, `read_at`, `created_at`)'],
        ['table' => 'last_viewed_products', 'name' => 'idx_lvp_user_updated', 'cols' => ['user_id', 'updated_at'], 'mysql' => '(`user_id`, `updated_at`)', 'generic' => '(`user_id`, `updated_at`)'],
        ['table' => 'last_viewed_products', 'name' => 'idx_lvp_user_product', 'cols' => ['user_id', 'product_id'], 'mysql' => '(`user_id`, `product_id`)', 'generic' => '(`user_id`, `product_id`)'],
        ['table' => 'coupon_usages', 'name' => 'idx_coupon_usages_user_coupon', 'cols' => ['user_id', 'coupon_id'], 'mysql' => '(`user_id`, `coupon_id`)', 'generic' => '(`user_id`, `coupon_id`)'],
        ['table' => 'coupons', 'name' => 'idx_coupons_code', 'cols' => ['code'], 'mysql' => '(`code`(191))', 'generic' => '(`code`)'],
        ['table' => 'affiliate_stats', 'name' => 'idx_affiliate_stats_user_created', 'cols' => ['affiliate_user_id', 'created_at'], 'mysql' => '(`affiliate_user_id`, `created_at`)', 'generic' => '(`affiliate_user_id`, `created_at`)'],
        ['table' => 'affiliate_users', 'name' => 'idx_affiliate_users_user_id', 'cols' => ['user_id'], 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)'],
        ['table' => 'carts', 'name' => 'idx_carts_user_owner', 'cols' => ['user_id', 'owner_id'], 'mysql' => '(`user_id`, `owner_id`)', 'generic' => '(`user_id`, `owner_id`)'],
        ['table' => 'carts', 'name' => 'idx_carts_temp_owner', 'cols' => ['temp_user_id', 'owner_id'], 'mysql' => '(`temp_user_id`(191), `owner_id`)', 'generic' => '(`temp_user_id`, `owner_id`)'],
        ['table' => 'product_stocks', 'name' => 'idx_product_stocks_sku', 'cols' => ['sku'], 'mysql' => '(`sku`(64))', 'generic' => '(`sku`)'],
        ['table' => 'sellers', 'name' => 'idx_sellers_user_id', 'cols' => ['user_id'], 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)'],
        ['table' => 'commission_histories', 'name' => 'idx_commission_histories_order_id', 'cols' => ['order_id'], 'mysql' => '(`order_id`)', 'generic' => '(`order_id`)'],
        ['table' => 'user_coupons', 'name' => 'idx_user_coupons_user_id', 'cols' => ['user_id'], 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)'],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        foreach ($this->indexes as $idx) {
            if (!Schema::hasTable($idx['table']) || $this->indexExists($idx['table'], $idx['name'], $driver)) {
                continue;
            }
            if (!$this->hasAllColumns($idx['table'], $idx['cols'])) {
                continue;
            }
            $cols = in_array($driver, ['mysql', 'mariadb'], true) ? $idx['mysql'] : $idx['generic'];
            DB::statement("CREATE INDEX `{$idx['name']}` ON `{$idx['table']}` {$cols}");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        foreach ($this->indexes as $idx) {
            $table = $idx['table'];
            $name = $idx['name'];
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

    private function hasAllColumns(string $table, array $cols): bool
    {
        foreach ($cols as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return false;
            }
        }
        return true;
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
