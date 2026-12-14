<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/**
 * Sends every seller form and app call an empty body and a nonsense one. A seller may be refused,
 * but must never be shown a server error.
 */
class SellerFormsTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;
    use StandsInForAddonLicenceCheck;

    public function test_no_seller_request_ends_in_a_server_error(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        Notification::fake();
        Http::fake();
        $this->standInForAddonLicenceCheck();
        config(['app.system_key' => 'test-system-key']);
        $this->withHeaders(['System-Key' => 'test-system-key']);
        $this->withoutMiddleware(ThrottleRequests::class);

        // A shop with nothing in it yet, pointing at its own records and at ones that do not exist.
        [$seller] = $this->seller();
        $product = $this->product($seller);
        $junk = ['id' => 999999999, 'product_id' => 999999999, 'order_id' => 999999999, 'status' => 'x',
            'name' => 'x', 'amount' => '-1', 'message' => 'x'];
        $failures = [];
        $answered = 0;

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            $api = str_starts_with($uri, 'api/v2/seller/');
            if ((!$api && !preg_match('#^(seller[/_-]|shops($|/))#', $uri))
                || str_contains($uri, 'logout') || str_contains($uri, 'bulk-upload/download')) {
                continue;
            }
            $method = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']))[0];
            $ids = str_contains($uri, '{') ? [$product, 999999999] : [null];

            foreach ($ids as $id) {
                $url = '/' . ($id === null ? $uri : preg_replace('/\{[^}]+\}/', (string) $id, $uri));
                foreach ($method === 'GET' ? [[]] : [[], $junk] as $body) {
                    $level = ob_get_level();
                    ob_start(); // some seller actions echo their answer
                    if ($api) {
                        Sanctum::actingAs($seller, ['*']);
                        $response = $this->json($method, $url, $body);
                    } else {
                        $response = $this->actingAs($seller)->call($method, $url, $body);
                    }
                    while (ob_get_level() > $level) {
                        ob_end_clean();
                    }
                    $answered += (int) ($api && $response->getStatusCode() === 200);
                    if ($response->getStatusCode() >= 500) {
                        $error = $response->exception;
                        $failures["$method $uri"] = "$method $uri -> " . ($error ? substr($error->getMessage(), 0, 150) : $response->getStatusCode());
                    }
                }
            }
        }

        $this->assertGreaterThan(30, $answered, 'the app calls are not getting past the API key and sign in');
        $this->assertSame([], array_values($failures), implode("\n", $failures));
    }

    public function test_a_half_filled_variant_choice_is_explained_instead_of_crashing(): void
    {
        [$seller, $shop] = $this->seller();
        // where packages are sold, the shop needs one before it may add products
        DB::table('shops')->where('id', $shop)->update(array_filter([
            'seller_package_id' => DB::getSchemaBuilder()->hasTable('seller_packages') ? DB::table('seller_packages')->insertGetId(
                ['name' => 'Audit', 'amount' => 0, 'product_upload_limit' => 50, 'duration' => 30]) : null,
            'product_upload_limit' => 50,
            'package_invalid_at' => now()->addMonth()->toDateString(),
        ]));
        $this->actingAs($seller);
        $form = ['name' => 'Half chosen', 'unit' => 'pc', 'min_qty' => 1, 'unit_price' => 10, 'current_stock' => 1, 'discount' => 0,
            'discount_type' => 'amount', 'category_ids' => [1], 'category_id' => 1, 'tags' => [null], 'button' => 'publish'];

        // an attribute picked, none of its values
        $this->post(route('seller.products.store'), $form + ['choice_no' => [1]])->assertSessionHasErrors('choice_options_1');
        $level = ob_get_level();
        ob_start();
        $this->post(route('seller.products.sku_combination'), ['choice_no' => [1], 'unit_price' => 10, 'name' => 'x'])->assertOk();
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        // a nonsense attribute list is refused, not crashed on
        $this->post(route('seller.products.store'), $form + ['choice_no' => [['x']]])->assertSessionHasErrors('choice_no.0');

        // the colour switch on, no colour picked: a product without colours
        $this->post(route('seller.products.store'), $form + ['colors_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('[]', DB::table('products')->where('user_id', $seller->id)->value('colors'));
    }

    public function test_ticket_text_from_a_seller_cannot_run_script_in_the_reader(): void
    {
        [$seller] = $this->seller();
        $evil = '<p>Hello <b onclick="alert(1)">bold</b></p><img src=x onerror=alert(2)><script>alert(3)</script><ul><li>one</li></ul>';
        $ticket = new \App\Models\Ticket;
        $ticket->forceFill(['code' => 123456, 'user_id' => $seller->id, 'subject' => 'x', 'details' => $evil])->save();
        (new \App\Models\TicketReply)->forceFill(['ticket_id' => $ticket->id, 'user_id' => $seller->id, 'reply' => $evil])->save();

        foreach ([[$seller, 'seller.support_ticket.show'], [User::where('user_type', 'admin')->firstOrFail(), 'support_ticket.admin_show']] as [$reader, $route]) {
            $html = $this->actingAs($reader)->get(route($route, encrypt($ticket->id)))->assertOk()->getContent();
            $this->assertStringContainsString('<p>Hello <b>bold</b></p>', $html);
            $this->assertStringContainsString('<ul><li>one</li></ul>', $html);
            foreach (['<img src=x', 'onclick="alert', '<script>alert(3)'] as $danger) {
                $this->assertStringNotContainsString($danger, $html);
            }
        }
    }

    public function test_the_printer_width_a_seller_saves_is_the_one_their_receipt_uses(): void
    {
        // the routes exist everywhere; they only answer where the add-on is installed
        $this->skipUnlessAddonsAreInstalled();
        $this->standInForAddonLicenceCheck();
        [$seller, $shop] = $this->seller();
        $this->actingAs($seller);
        $this->post(route('pos_configuration.update'), ['thermal_printer_width' => 'wide'])->assertSessionHasErrors('thermal_printer_width');
        $this->post(route('pos_configuration.update'), ['thermal_printer_width' => 80])->assertSessionHasNoErrors();
        $this->assertEquals(80, DB::table('shops')->where('id', $shop)->value('thermal_printer_width'));

        // the receipt is now produced instead of sending the seller back with "Print Size does not set"
        $order = DB::table('orders')->insertGetId(['seller_id' => $seller->id, 'code' => 'T-RECEIPT', 'date' => time(),
            'shipping_address' => json_encode(['name' => 'x'])]);
        $level = ob_get_level();
        ob_start();
        $status = $this->get(route('seller.invoice.thermal_printer', $order))->getStatusCode();
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $this->assertNotSame(302, $status);
    }

    public function test_public_shop_pages_and_seller_sign_up_never_end_in_a_server_error(): void
    {
        Mail::fake();
        Notification::fake();
        [, $shop] = $this->seller();
        $empty = DB::table('shops')->where('id', $shop)->value('slug');
        $busy = DB::table('shops')->join('products', 'products.user_id', '=', 'shops.user_id')->value('shops.slug');

        $failures = [];
        foreach (array_filter([$empty, $busy, 'no-such-shop']) as $slug) {
            foreach (['', '/top-selling', '/all-products', '/nonsense'] as $type) {
                $response = $this->get('/shop/' . $slug . $type);
                if ($response->getStatusCode() >= 500) {
                    $failures[] = $slug . $type . ' -> ' . substr(optional($response->exception)->getMessage(), 0, 150);
                }
            }
        }
        foreach ([[], ['name' => 'x', 'email' => 'x', 'password' => 'x', 'shop_name' => 'x', 'address' => 'x']] as $body) {
            $response = $this->post('/shops', $body);
            if ($response->getStatusCode() >= 500) {
                $failures[] = 'sign up -> ' . substr(optional($response->exception)->getMessage(), 0, 150);
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_a_new_password_that_does_not_match_is_reported(): void
    {
        [$seller] = $this->seller();

        $this->actingAs($seller)->post(route('seller.profile.update', $seller->id),
            ['name' => 'Renamed', 'new_password' => 'abcdefgh', 'confirm_password' => 'abcdefgX'])
            ->assertSessionHasErrors('confirm_password');

        $this->assertSame('Audit seller', User::find($seller->id)->name);
    }

    public function test_bulk_upload_needs_a_verified_shop(): void
    {
        [$seller] = $this->seller();
        DB::table('shops')->where('user_id', $seller->id)->update(['verification_status' => 0]);
        \Maatwebsite\Excel\Facades\Excel::fake();

        $this->actingAs($seller)->post(route('seller.bulk_product_upload'),
            ['bulk_file' => \Illuminate\Http\UploadedFile::fake()->create('p.csv', 1)])->assertRedirect();

        $this->assertSame(0, DB::table('products')->where('user_id', $seller->id)->count());
    }

    public function test_joining_a_counter_cart_to_a_customers_adds_the_quantities_up_to_the_stock(): void
    {
        $this->skipUnlessPosIsInstalled();
        [$me] = $this->seller();
        [$customer] = $this->seller();
        DB::table('users')->where('id', $customer->id)->update(['user_type' => 'customer']);
        [$product] = $this->stocked($me); // 5 in stock
        $line = fn (array $who, int $quantity) => DB::table('carts')->insertGetId($who + ['owner_id' => $me->id, 'product_id' => $product,
            'variation' => '', 'quantity' => $quantity, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $theirs = $line(['user_id' => $customer->id], 4);
        $line(['temp_user_id' => 'counter'], 3);

        $this->actingAs($me)->withSession(['pos.temp_user_id' => 'counter'])
            ->post(route('seller.pos.updateSessionUserCartData'), ['userId' => $customer->id])->assertOk();

        $this->assertSame(5, (int) DB::table('carts')->where('id', $theirs)->value('quantity'));
    }
}
