<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** An auction item may be bought only by the winner, once bidding has closed. */
class AuctionPurchaseTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        if (!addon_is_activated('auction') || !Schema::hasTable('auction_product_bids')) {
            $this->markTestSkipped('The auction add-on is not installed in this database.');
        }
        [$seller] = $this->seller();
        [$this->product] = $this->stocked($seller);
        DB::table('products')->where('id', $this->product)->update(['auction_product' => 1, 'published' => 1, 'approved' => 1,
            'starting_bid' => 100, 'auction_start_date' => time() - 86400, 'auction_end_date' => time() + 86400]);
    }

    private function customer(): User
    {
        $user = User::create(['name' => 'Bidder', 'email' => 'bidder-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();

        return $user;
    }

    private function bid(User $user, $amount): void
    {
        $this->actingAs($user)->post(route('auction_product_bids.store'), ['product_id' => $this->product, 'amount' => $amount]);
    }

    private function add(User $user, int $quantity = 1)
    {
        return $this->actingAs($user)->post(route('cart.addToCart'), ['id' => $this->product, 'quantity' => $quantity]);
    }

    private function inCart(User $user): int
    {
        return (int) Cart::where('user_id', $user->id)->where('product_id', $this->product)->sum('quantity');
    }

    private function close(): void
    {
        DB::table('products')->where('id', $this->product)->update(['auction_end_date' => time() - 60]);
    }

    public function test_bids_must_rise_and_stop_when_the_auction_closes(): void
    {
        [$first, $second] = [$this->customer(), $this->customer()];
        $this->bid($first, 100);
        $this->bid($second, 100);
        $this->bid($second, 150);
        $this->close();
        $this->bid($first, 500);

        $this->assertEquals([100, 150], DB::table('auction_product_bids')->where('product_id', $this->product)->orderBy('amount')->pluck('amount')->all());
    }

    public function test_nobody_can_buy_while_bidding_is_open(): void
    {
        $leader = $this->customer();
        $this->add($leader);
        $this->bid($leader, 100);
        $this->add($leader);
        $this->add($this->customer());

        $this->assertSame(0, Cart::where('product_id', $this->product)->count());
    }

    public function test_only_the_winner_can_buy_one_at_the_winning_price(): void
    {
        [$loser, $winner] = [$this->customer(), $this->customer()];
        $this->bid($loser, 100);
        $this->bid($winner, 150);
        $this->close();

        $this->add($loser);
        $this->add($winner, 3);
        $this->assertSame(0, $this->inCart($loser) + $this->inCart($winner));

        $this->add($winner);
        $this->assertSame(1, $this->inCart($winner));
        $this->assertEquals(150, Cart::where('user_id', $winner->id)->where('product_id', $this->product)->value('price'));
    }

    public function test_the_winner_cannot_raise_the_quantity_afterwards(): void
    {
        $winner = $this->customer();
        $this->bid($winner, 100);
        $this->close();
        $this->add($winner);
        $cart = Cart::where('user_id', $winner->id)->where('product_id', $this->product)->firstOrFail();

        $this->actingAs($winner)->post(route('cart.updateQuantity'), ['id' => $cart->id, 'quantity' => 4]);

        $this->assertSame(1, $this->inCart($winner));
    }

    public function test_the_app_endpoint_follows_the_same_rule(): void
    {
        config(['app.system_key' => 'test-system-key']);
        $stranger = $this->customer();
        \Laravel\Sanctum\Sanctum::actingAs($stranger);

        $this->withHeaders(['System-Key' => 'test-system-key'])->postJson('/api/v2/carts/add', ['id' => $this->product, 'quantity' => 1, 'variant' => '']);

        $this->assertSame(0, Cart::where('product_id', $this->product)->count());
    }
}
