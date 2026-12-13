<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Incomplete admin forms must come back with a message, not a server error. */
class AdminFormValidationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    public function test_size_chart_without_measurements_is_rejected(): void
    {
        $this->post(route('size-charts.store'), ['name' => 'Chart', 'category_id' => 1])
            ->assertSessionHasErrors(['measurement_points', 'size_options', 'measurement_option']);
    }

    public function test_address_without_country_and_state_is_rejected(): void
    {
        $this->post(route('addresses.store'), ['address' => 'Bole', 'phone' => '0911000000'])
            ->assertSessionHasErrors(['country_id', 'state_id']);
    }

    public function test_saving_translations_with_no_rows_does_not_fail(): void
    {
        $language = Language::firstOrFail();

        $this->post(route('languages.key_value_store'), ['id' => $language->id])->assertRedirect();
    }

    public function test_coupon_with_a_malformed_date_range_is_rejected(): void
    {
        $this->post(route('coupon.store'), ['type' => 'cart_base', 'code' => 'AUDIT', 'date_range' => '01/01/2027'])
            ->assertSessionHasErrors(['start_date', 'end_date']);
    }

    public function test_pos_print_width_must_be_a_number(): void
    {
        $this->post(route('business_settings.update'), ['types' => ['print_width'], 'print_width' => 'wide'])
            ->assertSessionHasErrors('print_width');
    }
}
