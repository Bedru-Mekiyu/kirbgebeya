<?php

namespace Tests\Feature\Concerns;

use App\Http\Middleware\EnsurePaymentGatewayIsEnabled;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait SwitchesOnPaymentGateways
{
    /**
     * Gateway callbacks only answer while their gateway is switched on. These tests are about what
     * happens then, so switch every gateway on inside the test transaction.
     */
    private function switchOnPaymentGateways(): void
    {
        foreach (EnsurePaymentGatewayIsEnabled::SETTINGS as $type) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => '1']);
        }
        Cache::forget('business_settings');
    }
}
