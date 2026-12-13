<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/** Settings saved by list switches, pop-up editors and the OTP screens. */
class AdminSettingsSwitchesTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;

    private string $envDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envDir = sys_get_temp_dir() . '/kirb-switches-' . getmypid();
        @mkdir($this->envDir);
        $this->app->useEnvironmentPath($this->envDir);
        file_put_contents($this->app->environmentFilePath(), '');
        config(['app.demo_mode' => 'Off']);
        if (Schema::hasTable('otp_configurations')) {
            DB::table('addons')->updateOrInsert(['unique_identifier' => 'otp_system'], ['name' => 'otp_system', 'activated' => 1]);
        }
        $this->standInForAddonLicenceCheck();
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    protected function tearDown(): void
    {
        @unlink($this->envDir . '/' . $this->app->environmentFile());
        @rmdir($this->envDir);
        parent::tearDown();
    }

    public function test_list_switches_save_both_positions(): void
    {
        $currency = DB::table('currencies')->where('id', '!=', get_setting('system_default_currency'))->value('id');
        $language = DB::table('languages')->where('code', '!=', config('app.default_language'))->value('id')
            ?? DB::table('languages')->insertGetId(['name' => 'Audit', 'code' => 'zz']);
        $switches = [
            ['currency.update_status', 'currencies', $currency, 'status'],
            ['languages.update-status', 'languages', $language, 'status'],
            ['languages.update_rtl_status', 'languages', $language, 'rtl'],
            ['countries.status', 'countries', DB::table('countries')->value('id'), 'status'],
            ['states.status', 'states', DB::table('states')->value('id'), 'status'],
            ['cities.status', 'cities', DB::table('cities')->value('id'), 'status'],
        ];
        foreach ($switches as [$route, $table, $id, $column]) {
            foreach ([0, 1] as $status) {
                $this->post(route($route), compact('id', 'status'))->assertOk();
                $this->assertSame($status, (int) DB::table($table)->where('id', $id)->value($column), "$route $status");
            }
        }
    }

    public function test_currency_and_custom_page_editors_save(): void
    {
        $id = DB::table('currencies')->value('id');
        $this->post(route('your_currency.update'), ['id' => $id, 'name' => 'Audit money', 'symbol' => 'AM', 'code' => 'AUD', 'exchange_rate' => 2])
            ->assertRedirect();
        $this->assertDatabaseHas('currencies', ['id' => $id, 'name' => 'Audit money', 'symbol' => 'AM']);

        $page = DB::table('pages')->where('type', 'custom_page')->first() ?? DB::table('pages')->first();
        $lang = config('app.default_language');
        $this->get(route('custom-pages.edit', ['id' => $page->slug, 'lang' => $lang]))->assertOk();
        $this->patch(route('custom-pages.update', $page->id), [
            'lang' => $lang, 'title' => 'Audit title', 'slug' => $page->slug, 'content' => 'Audit content',
            'meta_title' => 'Audit meta', 'meta_description' => 'd', 'keywords' => 'k', 'meta_image' => null,
        ])->assertRedirect();
        $this->assertDatabaseHas('pages', ['id' => $page->id, 'title' => 'Audit title', 'meta_title' => 'Audit meta']);
    }

    public function test_carrier_can_be_added_and_switched(): void
    {
        $this->post(route('carriers.store'), ['carrier_name' => 'Audit Carrier', 'transit_time' => '2 days', 'shipping_type' => 'free'])
            ->assertSessionHasNoErrors();
        $id = DB::table('carriers')->where('name', 'Audit Carrier')->value('id');
        $this->assertNotNull($id);
        $this->post(route('carriers.update_status'), ['id' => $id, 'status' => 0])->assertOk();
        $this->assertSame(0, (int) DB::table('carriers')->where('id', $id)->value('status'));
    }

    public function test_otp_switches_credentials_and_sms_templates_save(): void
    {
        if (!Schema::hasTable('otp_configurations')) {
            $this->markTestSkipped('The OTP add-on is not installed in this database.');
        }
        foreach (['0', '1'] as $value) {
            $this->post(route('otp_configurations.update.activation'), ['type' => 'nexmo', 'value' => $value])->assertOk();
            $this->assertDatabaseHas('otp_configurations', ['type' => 'nexmo', 'value' => $value]);
        }

        $html = $this->get(route('otp_credentials.index'))->assertOk()->getContent();
        preg_match_all('/name="types\[\]" value="([A-Z0-9_]+)"/', $html, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $key) {
            $this->post(route('update_credentials'), ['otp_method' => 'x', 'types' => [$key], $key => "rt-$key"])->assertRedirect();
            $this->assertStringContainsString("$key=\"rt-$key\"", file_get_contents($this->app->environmentFilePath()));
        }

        $id = DB::table('sms_templates')->value('id')
            ?? DB::table('sms_templates')->insertGetId(['identifier' => 'audit', 'sms_body' => 'x', 'status' => 0]);
        $this->get(route('sms-templates.index'))->assertOk();
        $this->patch(route('sms-templates.update', $id), ['body' => 'Audit body', 'template_id' => 't1', 'status' => 1])->assertRedirect();
        $this->assertDatabaseHas('sms_templates', ['id' => $id, 'sms_body' => 'Audit body', 'status' => 1]);
    }

    /** The value of this picker is filled in by script just before the form is sent. */
    public function test_custom_alert_position_saves(): void
    {
        $this->post(route('business_settings.update'), ['types' => ['custom_alert_location'], 'custom_alert_location' => 'top-right'])
            ->assertRedirect();
        $this->assertDatabaseHas('business_settings', ['type' => 'custom_alert_location', 'value' => 'top-right']);
    }

    public function test_app_translations_save_and_show(): void
    {
        $language = DB::table('languages')->where('code', config('app.default_language'))->first()
            ?? DB::table('languages')->first();
        DB::table('app_translations')->insert(['lang' => 'en', 'lang_key' => 'audit_key', 'lang_value' => 'Audit source']);

        $this->post(route('app-translations.store'), ['id' => $language->id, 'values' => ['audit_key' => 'Audit translated']])
            ->assertRedirect();
        $this->assertDatabaseHas('app_translations', ['lang' => $language->app_lang_code, 'lang_key' => 'audit_key', 'lang_value' => 'Audit translated']);
        $this->get(route('app-translations.show', $language->id))->assertOk()->assertSee('Audit translated');
    }
}
