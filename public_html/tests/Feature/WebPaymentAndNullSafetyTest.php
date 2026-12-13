<?php

namespace Tests\Feature;

use App\Http\Controllers\CommissionController;
use App\Models\Category;
use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebPaymentAndNullSafetyTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->switchOnPaymentGateways();
    }

    private function createUnpaidCombinedOrder(User $customer, float $amount = 500): array
    {
        $combined = new CombinedOrder();
        $combined->user_id = $customer->id;
        $combined->shipping_address = json_encode(['name' => $customer->name, 'email' => $customer->email, 'phone' => '+251900000000']);
        $combined->grand_total = $amount;
        $combined->save();

        $order = new Order();
        $order->combined_order_id = $combined->id;
        $order->user_id = $customer->id;
        $order->seller_id = User::where('user_type', 'admin')->firstOrFail()->id;
        $order->shipping_address = $combined->shipping_address;
        $order->payment_type = 'mercadopago';
        $order->payment_status = 'unpaid';
        $order->delivery_status = 'pending';
        $order->grand_total = $amount;
        $order->code = 'PAY-' . uniqid();
        $order->date = time();
        $order->save();

        return [$combined, $order];
    }

    public function test_mercadopago_rejects_forged_status_query_without_server_verification()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        [$combined, $order] = $this->createUnpaidCombinedOrder($customer, 500);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'mercadopago_expected_amount' => 500,
            ])
            ->get('/mercadopago/payment/done?status=approved')
            ->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Even with a payment_id, rejected/unpaid gateway API response must not settle the order
        config(['mercadopago.access' => 'mp-test-token']);
        Http::fake([
            'https://api.mercadopago.com/v1/payments/mp_bad_123' => Http::response([
                'id' => 'mp_bad_123',
                'status' => 'rejected',
                'transaction_amount' => 500,
            ], 200),
        ]);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'mercadopago_expected_amount' => 500,
            ])
            ->get('/mercadopago/payment/done?status=approved&payment_id=mp_bad_123')
            ->assertRedirect(route('home'));

        // Verified gateway API response settles the order once, and blocks replay
        Http::fake([
            'https://api.mercadopago.com/v1/payments/mp_ok_456' => Http::response([
                'id' => 'mp_ok_456',
                'status' => 'approved',
                'transaction_amount' => 500,
            ], 200),
        ]);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'mercadopago_expected_amount' => 500,
            ])
            ->get('/mercadopago/payment/done?status=approved&payment_id=mp_ok_456')
            ->assertRedirect(route('order_confirmed'));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'mercadopago_expected_amount' => 500,
            ])
            ->get('/mercadopago/payment/done?status=approved&payment_id=mp_ok_456')
            ->assertRedirect(route('home'));
    }

    public function test_toyyibpay_and_bkash_reject_forged_callbacks_without_verification()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        [$combined, $order] = $this->createUnpaidCombinedOrder($customer, 500);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
            ])
            ->get('/toyyibpay-status?status_id=1')
            ->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Even with session billcode, failed/unpaid getBillTransactions response must not settle
        Http::fake([
            '*getBillTransactions' => Http::response([
                ['billpaymentStatus' => '3', 'billpaymentAmount' => '500.00'],
            ], 200),
        ]);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'toyyibpay_billcode' => 'bill-test-123',
                'toyyibpay_expected_amount' => 500,
            ])
            ->get('/toyyibpay-status?status_id=1&billcode=bill-test-123')
            ->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Forged /bkash/success without verified callback session must not settle
        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
            ])
            ->get('/bkash/success')
            ->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_toyyibpay_verified_callback_settles_once_and_blocks_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        [$combined, $order] = $this->createUnpaidCombinedOrder($customer, 500);

        // Verified ToyyibPay getBillTransactions response settles once and blocks replay
        Http::fake([
            '*getBillTransactions' => Http::response([
                ['billpaymentStatus' => '1', 'billpaymentAmount' => '500.00'],
            ], 200),
        ]);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'toyyibpay_billcode' => 'bill-ok-789',
                'toyyibpay_expected_amount' => 500,
            ])
            ->get('/toyyibpay-status?status_id=1&billcode=bill-ok-789')
            ->assertRedirect(route('order_confirmed'));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);

        $this->actingAs($customer)
            ->withSession([
                'payment_type' => 'cart_payment',
                'combined_order_id' => $combined->id,
                'toyyibpay_billcode' => 'bill-ok-789',
                'toyyibpay_expected_amount' => 500,
            ])
            ->get('/toyyibpay-status?status_id=1&billcode=bill-ok-789')
            ->assertRedirect(route('home'));
    }

    public function test_commission_and_invoice_handle_missing_product_or_locale_without_crashing()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        [$combined, $order] = $this->createUnpaidCombinedOrder($customer, 250);

        $detail = new OrderDetail();
        $detail->order_id = $order->id;
        $detail->seller_id = $order->seller_id;
        $detail->product_id = 999999; // deleted/non-existent product
        $detail->price = 250;
        $detail->tax = 0;
        $detail->shipping_cost = 0;
        $detail->quantity = 1;
        $detail->save();

        (new CommissionController())->calculateCommission($order->fresh('orderDetails'));

        $detail->refresh();
        $this->assertSame('paid', $detail->payment_status);

        // Stale/unknown locale in session falls back cleanly on public & invoice views
        $this->withSession(['locale' => 'nonexistent_lang'])
            ->get('/')
            ->assertStatus(200);

        $html = view('backend.invoices.invoice', [
            'order' => $order->fresh('orderDetails'),
            'font_family' => 'freeserif',
            'direction' => 'ltr',
            'text_align' => 'left',
            'not_text_align' => 'right',
        ])->render();

        $this->assertStringContainsString($order->code, $html);
    }

    public function test_product_and_variant_price_handle_missing_user_shop_or_stock_without_500()
    {
        $categoryId = Category::query()->value('id') ?? 1;

        $orphanSellerProduct = new Product();
        $orphanSellerProduct->name = 'Orphan Seller Product';
        $orphanSellerProduct->added_by = 'seller';
        $orphanSellerProduct->user_id = 999999;
        $orphanSellerProduct->category_id = $categoryId;
        $orphanSellerProduct->photos = '';
        $orphanSellerProduct->thumbnail_img = '';
        $orphanSellerProduct->tags = 'test';
        $orphanSellerProduct->unit_price = 120;
        $orphanSellerProduct->purchase_price = 100;
        $orphanSellerProduct->unit = 'pc';
        $orphanSellerProduct->current_stock = 5;
        $orphanSellerProduct->published = 1;
        $orphanSellerProduct->approved = 1;
        $orphanSellerProduct->auction_product = 0;
        $orphanSellerProduct->slug = 'orphan-seller-' . uniqid();
        $orphanSellerProduct->save();

        $this->get('/product/' . $orphanSellerProduct->slug)->assertStatus(404);

        $sellerWithoutShop = User::create([
            'name' => 'Seller Without Shop',
            'email' => 'noshop-' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'user_type' => 'seller',
            'banned' => 0,
        ]);

        $noShopProduct = new Product();
        $noShopProduct->name = 'Seller Product No Shop';
        $noShopProduct->added_by = 'seller';
        $noShopProduct->user_id = $sellerWithoutShop->id;
        $noShopProduct->category_id = $categoryId;
        $noShopProduct->photos = '';
        $noShopProduct->thumbnail_img = '';
        $noShopProduct->tags = 'test';
        $noShopProduct->unit_price = 150;
        $noShopProduct->purchase_price = 120;
        $noShopProduct->unit = 'pc';
        $noShopProduct->current_stock = 3;
        $noShopProduct->published = 1;
        $noShopProduct->approved = 1;
        $noShopProduct->auction_product = 0;
        $noShopProduct->slug = 'no-shop-seller-' . uniqid();
        $noShopProduct->save();

        $this->get('/product/' . $noShopProduct->slug)->assertStatus(200);

        $orphanShop = new Shop();
        $orphanShop->user_id = 999998;
        $orphanShop->name = 'Orphan Shop';
        $orphanShop->slug = 'orphan-shop-' . uniqid();
        $orphanShop->verification_status = 1;
        $orphanShop->save();

        $this->get('/shop/' . $orphanShop->slug)->assertStatus(404);

        $this->postJson('/product/variant-price', [
            'id' => 999999,
            'quantity' => 1,
        ])->assertStatus(404);

        $this->postJson('/product/variant-price', [
            'id' => $noShopProduct->id,
            'quantity' => 1,
            'color' => 'NonExistentColor',
        ])->assertStatus(200)
          ->assertJson([
              'quantity' => 0,
              'max_limit' => 0,
              'in_stock' => 0,
          ]);
    }

    public function test_search_endpoints_parameterize_sql_and_routes_have_no_duplicate_names()
    {
        $payload = "e'z\"test\\";

        $this->get('/search?keyword=' . urlencode($payload))->assertStatus(200);
        $this->post('/ajax-search', ['search' => $payload])->assertStatus(200);
        $this->get('/blog?search=' . urlencode($payload))->assertStatus(200);
        $this->getJson('/api/v2/products/search?name=' . urlencode($payload))->assertStatus(200);

        $this->assertStringEndsWith('/api/v2/razorpay/payment', route('api.razorpay.payment'));
    }
}
