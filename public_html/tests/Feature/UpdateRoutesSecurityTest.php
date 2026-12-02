<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UpdateRoutesSecurityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guests_cannot_access_update_routes()
    {
        $this->get('/update/step1')->assertStatus(302);
        $this->get('/update/step2')->assertStatus(302);
        $this->get('/update/step3')->assertStatus(302);
        $this->post('/update')->assertStatus(302);
        $this->post('/purchase_code')->assertStatus(302);
    }

    public function test_non_admin_users_cannot_access_update_routes()
    {
        foreach (['customer@example.com', 'seller@example.com'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user);

            foreach (['/update/step1', '/update/step2', '/update/step3'] as $getRoute) {
                $status = $this->get($getRoute)->getStatusCode();
                $this->assertTrue(in_array($status, [403, 404], true), "Expected 403/404 for {$email} on {$getRoute}, got {$status}");
            }

            foreach (['/update', '/purchase_code'] as $postRoute) {
                $status = $this->post($postRoute)->getStatusCode();
                $this->assertTrue(in_array($status, [403, 404], true), "Expected 403/404 for {$email} on {$postRoute}, got {$status}");
            }
        }
    }

    public function test_admin_can_view_update_step1()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($admin);

        $this->get('/update/step1')->assertStatus(200);
    }
}
