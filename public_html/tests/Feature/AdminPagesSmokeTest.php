<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\Feature\Concerns\WalksAdminPages;
use Tests\TestCase;

/**
 * Opens every read-only admin page and fails on any server error.
 */
class AdminPagesSmokeTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;
    use WalksAdminPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        Notification::fake();
        Http::fake();
        $this->standInForAddonLicenceCheck();
    }

    public function test_admin_pages_open_without_a_server_error(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $failures = [];

        foreach ($this->adminPageUrls() as $uri => $url) {
            $level = ob_get_level();
            $response = $this->actingAs($admin)->get('/' . $url . '?lang=en');
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            if ($response->getStatusCode() >= 500) {
                $error = $response->exception;
                $failures[] = $uri . ' -> ' . ($error ? substr($error->getMessage(), 0, 160) : $response->getStatusCode());
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
