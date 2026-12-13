<?php

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

trait WalksAdminPages
{
    /** GET routes that change or remove data, switch the logged in user or stream a file. */
    private const UNSAFE = '#destroy|delete|ban|approve|reject|bulk-upload/download|bulk-export|csv-download|clear-cache|'
        . 'logout|login|duplicate|/export/|/download/|convert|^demo/|insert_|migrate_|set-category|update_seller|update/step#';

    /** Table that supplies the id for a route parameter, matched against the start of the URI. */
    private const ID_SOURCES = [
        'admin/admin/refund-request' => 'refund_requests',
        'admin/affiliate/payments' => 'affiliate_payments',
        'admin/affiliate' => 'affiliate_users',
        'admin/attributes' => 'attributes',
        'admin/edit-attribute-value' => 'attribute_values',
        'admin/auction_products' => 'products',
        'admin/blog-category' => 'blog_categories',
        'admin/blog' => 'blogs',
        'admin/brands' => 'brands',
        'admin/carriers' => 'carriers',
        'admin/categories' => 'categories',
        'admin/cities' => 'cities',
        'admin/club-point-details' => 'club_points',
        'admin/colors' => 'colors',
        'admin/conversations' => 'conversations',
        'admin/countries' => 'countries',
        'admin/coupon' => 'coupons',
        'admin/custom-alerts' => 'custom_alerts',
        'admin/customer_packages' => 'customer_packages',
        'admin/customers' => "users:customer",
        'admin/delivery-boys' => "users:delivery_boy",
        'admin/digitalproducts' => 'products',
        'admin/dynamic-popups' => 'dynamic_popups',
        'admin/flash_deals' => 'flash_deals',
        'admin/inhouse-orders' => 'orders',
        'admin/languages' => 'languages',
        'admin/manual_payment_methods' => 'manual_payment_methods',
        'admin/measurement-points' => 'measurement_points',
        'admin/orders' => 'orders',
        'admin/orders_by_pickup_point' => 'orders',
        'admin/pick_up_points' => 'pickup_points',
        'admin/pos' => 'orders',
        'admin/product-bids' => 'products',
        'admin/product-queries' => 'product_queries',
        'admin/products' => 'products',
        'admin/profile' => 'users:admin',
        'admin/roles' => 'roles',
        'admin/seller/payments' => 'users:seller',
        'admin/seller_orders' => 'orders',
        'admin/seller_packages' => 'seller_packages',
        'admin/sellers' => 'shops',
        'admin/set-club-points' => 'products',
        'admin/size-charts' => 'size_charts',
        'admin/sms-templates' => 'sms_templates',
        'admin/staffs' => 'staff',
        'admin/states' => 'states',
        'admin/support_ticket' => 'tickets',
        'admin/tax' => 'taxes',
        'admin/uploaded-files' => 'uploads',
        'admin/website/custom-pages' => 'pages',
        'admin/wholesale-product' => 'products',
        'admin/withdraw_requests' => 'seller_withdraw_requests',
        'admin/zones' => 'zones',
    ];

    /** Pages that take an encrypted id. */
    private const ENCRYPTED = '#^admin/(sellers/(\{seller\}/edit|view/)|seller/payments/show|affiliate/payments/show|staffs/\{staff\}/edit'
        . '|support_ticket/|conversations/|product-queries/|set-club-points/|club-point-details/|manual_payment_methods/\{manual_payment_method\}/edit'
        . '|([a-z_-]*orders[a-z_-]*)/(\{id\}/show|\{order\}$)|coupon/\{coupon\}/edit)#';

    /**
     * Inserts one placeholder row so pages for an empty table are still opened.
     */
    private function insertPlaceholder(string $table): void
    {
        $references = [
            'user_id' => DB::table('users')->where('user_type', 'customer')->value('id'),
            'seller_id' => DB::table('users')->where('user_type', 'seller')->value('id'),
            'sender_id' => DB::table('users')->where('user_type', 'customer')->value('id'),
            'receiver_id' => DB::table('users')->where('user_type', 'seller')->value('id'),
            'product_id' => DB::table('products')->value('id'),
            'category_id' => DB::table('categories')->value('id'),
            'order_id' => DB::table('orders')->value('id'),
            'country_id' => DB::table('countries')->value('id'),
            'state_id' => DB::table('states')->value('id'),
        ];
        $row = [];
        foreach (DB::select("show columns from `$table`") as $column) {
            if ($column->Extra === 'auto_increment') {
                continue;
            }
            if (isset($references[$column->Field])) {
                $row[$column->Field] = $references[$column->Field];
            } elseif ($column->Null === 'NO' && $column->Default === null) {
                $row[$column->Field] = preg_match('/^(date|timestamp)/', $column->Type) ? now() : '1';
            }
        }
        $json = [
            'size_charts' => ['measurement_points', 'size_options', 'measurement_option'],
            'affiliate_users' => ['informations'],
        ];
        foreach ($json[$table] ?? [] as $column) {
            $row[$column] = '[]';
        }
        if (Schema::hasColumn($table, 'created_at')) {
            $row['created_at'] = now();
        }
        DB::table($table)->insert($row);
    }

    private function sampleId(string $uri)
    {
        $best = null;
        foreach (self::ID_SOURCES as $prefix => $source) {
            if (str_starts_with($uri, $prefix) && strlen($prefix) > strlen($best[0] ?? '')) {
                $best = [$prefix, $source];
            }
        }
        if (!$best) {
            return null;
        }
        [$table, $userType] = array_pad(explode(':', $best[1]), 2, null);

        // Add-on tables are absent from a database without that add-on.
        if (!Schema::hasTable($table)) {
            return null;
        }

        if (!$userType && !DB::table($table)->exists()) {
            $this->insertPlaceholder($table);
        }

        return DB::table($table)
            ->when($userType, fn ($query) => $query->where('user_type', $userType))
            ->value('id');
    }

    /** @return iterable<string> */
    private function adminPageUris(): iterable
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true)
                && in_array('admin', $route->gatherMiddleware(), true)
                && !preg_match(self::UNSAFE, $route->uri())) {
                yield $route->uri();
            }
        }
    }

    /** @return iterable<string, string> route URI => URL of every admin page that only reads. */
    private function adminPageUrls(): iterable
    {
        foreach ($this->adminPageUris() as $uri) {
            if (!str_contains($uri, '{')) {
                yield $uri => $uri;
                continue;
            }
            $id = $this->sampleId($uri);
            if ($id === null) {
                continue;
            }
            if (preg_match(self::ENCRYPTED, $uri)) {
                $id = encrypt($id);
            }
            yield $uri => preg_replace(['#\{product_type\}#', '#\{[^}]+\}#'], ['physical', (string) $id], $uri);
        }
    }
}
