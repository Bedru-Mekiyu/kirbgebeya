<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

class AdminWholesaleProductTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;

    public function test_admin_can_create_and_edit_a_wholesale_product(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        DB::table('addons')->where('unique_identifier', 'wholesale')->update(['activated' => 1]);
        $this->standInForAddonLicenceCheck();
        Artisan::shouldReceive('call')->andReturn(0);

        $admin = User::where('user_type', 'admin')->firstOrFail();
        $category = Category::where('digital', 0)->firstOrFail();
        $related = Product::firstOrFail();
        $form = [
            'name' => 'Audit wholesale rice', 'lang' => config('app.default_language'),
            'category_ids' => [$category->id], 'category_id' => $category->id,
            'unit' => 'kg', 'min_qty' => 1, 'unit_price' => 100, 'current_stock' => 50, 'sku' => 'AUDIT-1',
            'discount' => 0, 'discount_type' => 'amount', 'description' => 'Test', 'tags' => [null],
            'brand_id' => null, 'barcode' => null, 'photos' => null, 'thumbnail_img' => null, 'pdf' => null, 'video_link' => null,
            'meta_title' => null, 'meta_description' => null, 'meta_img' => null, 'low_stock_quantity' => 1,
            'flash_deal_id' => null, 'flash_discount' => null, 'flash_discount_type' => null,
            'shipping_type' => 'free', 'stock_visibility_state' => 'quantity', 'button' => 'publish',
            'wholesale_min_qty' => [10], 'wholesale_max_qty' => [20], 'wholesale_price' => [90],
            'frequently_bought_selection_type' => 'product', 'fq_bought_product_ids' => [$related->id],
        ];

        $this->actingAs($admin)->post(route('wholesale_product_store.admin'), $form)
            ->assertSessionHasNoErrors()->assertRedirect(route('wholesale_products.in_house'));

        $product = Product::where('name', 'Audit wholesale rice')->firstOrFail();
        $this->assertSame([$related->id], $product->frequently_bought_products()->pluck('frequently_bought_product_id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($admin)->get(route('wholesale_product_edit.admin', $product->id) . '?lang=en')
            ->assertOk()->assertSee('Audit wholesale rice');

        $this->actingAs($admin)->post(route('wholesale_product_update.admin', $product->id), array_merge($form, [
            'id' => $product->id, 'slug' => $product->slug, 'unit_price' => 120,
            'frequently_bought_selection_type' => 'category', 'fq_bought_product_category_id' => $category->id,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $product->refresh();
        $this->assertSame('category', $product->frequently_bought_selection_type);
        $this->assertEquals(120, $product->stocks()->first()->price);
        $this->assertSame([(int) $category->id], $product->frequently_bought_products()->pluck('category_id')->map(fn ($id) => (int) $id)->all());
    }
}
