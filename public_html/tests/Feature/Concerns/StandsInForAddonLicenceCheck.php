<?php

namespace Tests\Feature\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait StandsInForAddonLicenceCheck
{
    /**
     * Add-on pages ask the vendor's server to verify the purchase code and switch the add-on off
     * when there is none. A development database has no code, so answer from the cache here.
     * Everything stays inside the test transaction and the test cache.
     */
    private function standInForAddonLicenceCheck(): void
    {
        config(['cache.default' => 'array']);
        DB::table('addons')->whereNull('purchase_code')->update(['purchase_code' => 'test-only']);
        foreach (DB::table('addons')->pluck('unique_identifier') as $addon) {
            Cache::forever($addon . '-purchased', 'yes');
        }
    }

    /** Tests of add-on pages need a database with the add-ons installed, as the live store has. */
    private function skipUnlessAddonsAreInstalled(): void
    {
        if (!Schema::hasTable('refund_requests') || !DB::table('addons')->where('activated', 1)->exists()) {
            $this->markTestSkipped('The add-ons are not installed in this database.');
        }
    }
}
