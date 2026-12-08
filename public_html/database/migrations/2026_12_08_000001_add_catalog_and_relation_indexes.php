<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catalog, translation, and relation indexes to eliminate full-table scans
     * on product detail, category listing, search, flash-deal, and config queries.
     */
    private array $indexes = [
        ['table' => 'products', 'name' => 'idx_products_slug', 'mysql' => '(`slug`(191))', 'generic' => '(`slug`)'],
        ['table' => 'products', 'name' => 'idx_products_pub_app_auc_whole_sale', 'mysql' => '(`published`, `approved`, `auction_product`, `wholesale_product`, `num_of_sale`)', 'generic' => '(`published`, `approved`, `auction_product`, `wholesale_product`, `num_of_sale`)'],
        ['table' => 'products', 'name' => 'idx_products_user_pub_app', 'mysql' => '(`user_id`, `published`, `approved`)', 'generic' => '(`user_id`, `published`, `approved`)'],
        ['table' => 'products', 'name' => 'idx_products_cat_pub_app', 'mysql' => '(`category_id`, `published`, `approved`)', 'generic' => '(`category_id`, `published`, `approved`)'],
        ['table' => 'products', 'name' => 'idx_products_brand_pub_app', 'mysql' => '(`brand_id`, `published`, `approved`)', 'generic' => '(`brand_id`, `published`, `approved`)'],
        ['table' => 'products', 'name' => 'idx_products_featured_pub_app', 'mysql' => '(`featured`, `published`, `approved`)', 'generic' => '(`featured`, `published`, `approved`)'],
        ['table' => 'products', 'name' => 'idx_products_todays_deal_pub_app', 'mysql' => '(`todays_deal`, `published`, `approved`)', 'generic' => '(`todays_deal`, `published`, `approved`)'],
        ['table' => 'product_translations', 'name' => 'idx_product_translations_prod_lang', 'mysql' => '(`product_id`, `lang`(20))', 'generic' => '(`product_id`, `lang`)'],
        ['table' => 'product_categories', 'name' => 'idx_product_categories_prod_cat', 'mysql' => '(`product_id`, `category_id`)', 'generic' => '(`product_id`, `category_id`)'],
        ['table' => 'product_categories', 'name' => 'idx_product_categories_cat_prod', 'mysql' => '(`category_id`, `product_id`)', 'generic' => '(`category_id`, `product_id`)'],
        ['table' => 'product_taxes', 'name' => 'idx_product_taxes_product_id', 'mysql' => '(`product_id`)', 'generic' => '(`product_id`)'],
        ['table' => 'category_translations', 'name' => 'idx_category_translations_cat_lang', 'mysql' => '(`category_id`, `lang`(20))', 'generic' => '(`category_id`, `lang`)'],
        ['table' => 'brand_translations', 'name' => 'idx_brand_translations_brand_lang', 'mysql' => '(`brand_id`, `lang`(20))', 'generic' => '(`brand_id`, `lang`)'],
        ['table' => 'brands', 'name' => 'idx_brands_slug', 'mysql' => '(`slug`(191))', 'generic' => '(`slug`)'],
        ['table' => 'shops', 'name' => 'idx_shops_user_id', 'mysql' => '(`user_id`)', 'generic' => '(`user_id`)'],
        ['table' => 'shops', 'name' => 'idx_shops_slug', 'mysql' => '(`slug`(191))', 'generic' => '(`slug`)'],
        ['table' => 'reviews', 'name' => 'idx_reviews_product_status', 'mysql' => '(`product_id`, `status`)', 'generic' => '(`product_id`, `status`)'],
        ['table' => 'product_queries', 'name' => 'idx_product_queries_prod_cust', 'mysql' => '(`product_id`, `customer_id`)', 'generic' => '(`product_id`, `customer_id`)'],
        ['table' => 'attribute_category', 'name' => 'idx_attribute_category_cat_attr', 'mysql' => '(`category_id`, `attribute_id`)', 'generic' => '(`category_id`, `attribute_id`)'],
        ['table' => 'attribute_values', 'name' => 'idx_attribute_values_attr_id', 'mysql' => '(`attribute_id`)', 'generic' => '(`attribute_id`)'],
        ['table' => 'frequently_bought_products', 'name' => 'idx_fbp_prod_cat', 'mysql' => '(`product_id`, `category_id`)', 'generic' => '(`product_id`, `category_id`)'],
        ['table' => 'flash_deals', 'name' => 'idx_flash_deals_status_dates', 'mysql' => '(`status`, `start_date`, `end_date`)', 'generic' => '(`status`, `start_date`, `end_date`)'],
        ['table' => 'flash_deal_products', 'name' => 'idx_fdp_deal_prod', 'mysql' => '(`flash_deal_id`, `product_id`)', 'generic' => '(`flash_deal_id`, `product_id`)'],
        ['table' => 'searches', 'name' => 'idx_searches_query', 'mysql' => '(`query`(191))', 'generic' => '(`query`)'],
        ['table' => 'business_settings', 'name' => 'idx_business_settings_type', 'mysql' => '(`type`, `lang`)', 'generic' => '(`type`, `lang`)'],
        ['table' => 'addons', 'name' => 'idx_addons_unique_id', 'mysql' => '(`unique_identifier`(191))', 'generic' => '(`unique_identifier`)'],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        foreach ($this->indexes as $idx) {
            if (!Schema::hasTable($idx['table']) || $this->indexExists($idx['table'], $idx['name'], $driver)) {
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
