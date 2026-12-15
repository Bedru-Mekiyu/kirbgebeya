<?php

namespace Tests\Feature;

use App\Models\SellerPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** A free package is a one-time starter offer, and a new package always starts counting from today. */
class SellerPackageRulesTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('seller_packages') || !addon_is_activated('seller_subscription')) {
            $this->markTestSkipped('The seller subscription add-on is not installed in this database.');
        }
    }

    private function package(int $amount, int $limit, int $days): SellerPackage
    {
        $package = new SellerPackage();
        $package->name = 'Test package';
        $package->amount = $amount;
        $package->product_upload_limit = $limit;
        $package->duration = $days;
        $package->logo = null;
        $package->save();

        return $package;
    }

    private function take(object $user, SellerPackage $package)
    {
        return $this->actingAs($user)->post(route('seller_packages.purchase'), ['seller_package_id' => $package->id, 'payment_option' => 'chapa']);
    }

    public function test_a_free_package_can_be_taken_only_once_per_seller(): void
    {
        [$seller, $shop] = $this->seller();
        $starter = $this->package(0, 10, 10);
        $big = $this->package(0, 1000, 10000);

        $this->take($seller, $starter);
        $expiry = DB::table('shops')->where('id', $shop)->value('package_invalid_at');
        $this->assertSame(now()->addDays(10)->toDateString(), $expiry);

        $this->take($seller, $starter);
        $this->take($seller, $big);

        $row = DB::table('shops')->where('id', $shop)->first();
        $this->assertSame($expiry, $row->package_invalid_at, 'a second free package must not add more days');
        $this->assertEquals(10, $row->product_upload_limit, 'a second free package must not raise the limit');
        $this->assertSame(1, DB::table('seller_package_payments')->where('user_id', $seller->id)->count());
    }

    public function test_a_new_package_counts_its_days_from_today_when_the_old_one_has_run_out(): void
    {
        [$seller, $shop] = $this->seller();
        DB::table('shops')->where('id', $shop)->update(['package_invalid_at' => now()->subDays(40)->toDateString(), 'product_upload_limit' => 1]);

        $this->take($seller, $this->package(0, 10, 10));

        $this->assertSame(now()->addDays(10)->toDateString(), DB::table('shops')->where('id', $shop)->value('package_invalid_at'));
    }

    public function test_the_seller_api_follows_the_same_free_package_rule(): void
    {
        [$seller, $shop] = $this->seller();
        $starter = $this->package(0, 10, 10);
        $big = $this->package(0, 1000, 10000);
        config(['app.system_key' => 'test-system-key']);
        \Laravel\Sanctum\Sanctum::actingAs($seller);
        $call = fn ($package) => $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/seller/seller-package/free-package', ['package_id' => $package->id]);

        $call($starter);
        $expiry = DB::table('shops')->where('id', $shop)->value('package_invalid_at');
        $this->assertSame(now()->addDays(10)->toDateString(), $expiry);

        $call($big);

        $row = DB::table('shops')->where('id', $shop)->first();
        $this->assertSame($expiry, $row->package_invalid_at);
        $this->assertEquals(10, $row->product_upload_limit);
    }

    /** A bank-transfer payment waiting for the admin, for a package that costs money. */
    private function waitingTransfer(object $user, SellerPackage $package): int
    {
        return DB::table('seller_package_payments')->insertGetId(['user_id' => $user->id, 'seller_package_id' => $package->id, 'amount' => $package->amount,
            'payment_method' => 'Bank Payment', 'approval' => 0, 'offline_payment' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function adminSays(int $payment, int $status)
    {
        return $this->actingAs(User::where('user_type', 'admin')->firstOrFail())
            ->post(route('offline_seller_package_payment.approved'), ['id' => $payment, 'status' => $status]);
    }

    public function test_approving_a_bank_transfer_gives_the_package_once_and_counts_from_today(): void
    {
        [$seller, $shop] = $this->seller();
        DB::table('shops')->where('id', $shop)->update(['package_invalid_at' => now()->subDays(40)->toDateString(), 'product_upload_limit' => 1]);
        $payment = $this->waitingTransfer($seller, $this->package(1000, 100, 60));

        $this->adminSays($payment, 1);
        $row = DB::table('shops')->where('id', $shop)->first();
        $this->assertSame(now()->addDays(60)->toDateString(), $row->package_invalid_at);
        $this->assertEquals(100, $row->product_upload_limit);

        $this->adminSays($payment, 1);
        $this->assertSame(now()->addDays(60)->toDateString(), DB::table('shops')->where('id', $shop)->value('package_invalid_at'), 'approving twice must not add the days twice');
    }

    public function test_rejecting_a_bank_transfer_gives_the_seller_nothing(): void
    {
        [$seller, $shop] = $this->seller();
        DB::table('shops')->where('id', $shop)->update(['product_upload_limit' => 1, 'seller_package_id' => null, 'package_invalid_at' => null]);
        $payment = $this->waitingTransfer($seller, $this->package(1000, 100, 60));

        $this->adminSays($payment, 0);

        $row = DB::table('shops')->where('id', $shop)->first();
        $this->assertEquals(1, $row->product_upload_limit);
        $this->assertNull($row->seller_package_id);
        $this->assertNull($row->package_invalid_at);
    }
}
