<?php

namespace Tests\Feature\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait MakesSellers
{
    /** @return array{0: User, 1: int} a verified seller with a new shop, and the shop id */
    private function seller(): array
    {
        $user = User::create(['name' => 'Audit seller', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'seller', 'email_verified_at' => now()])->save();
        $shop = DB::table('shops')->insertGetId(['user_id' => $user->id, 'name' => 'Audit shop', 'slug' => 'audit-shop-' . uniqid(),
            'verification_status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$user->fresh(), $shop];
    }

    private function product(User $seller): int
    {
        return DB::table('products')->insertGetId(['name' => 'Audit ' . Str::random(8), 'user_id' => $seller->id, 'added_by' => 'seller',
            'category_id' => 1, 'unit_price' => 100, 'min_qty' => 1, 'slug' => 'audit-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{0: int, 1: int} a product and its stock line, 5 pieces in stock */
    private function stocked(User $seller): array
    {
        $product = $this->product($seller);
        $stock = DB::table('product_stocks')->insertGetId(['product_id' => $product, 'variant' => '', 'price' => 100, 'qty' => 5,
            'created_at' => now(), 'updated_at' => now()]);

        return [$product, $stock];
    }

    private function skipUnlessPosIsInstalled(): void
    {
        if (!Schema::hasColumn('shops', 'thermal_printer_width') || !addon_is_activated('pos_system')) {
            $this->markTestSkipped('The point of sale add-on is not installed in this database.');
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'pos_activation_for_seller'], ['value' => 1]);
        \Illuminate\Support\Facades\Cache::forget('business_settings');
    }
}
