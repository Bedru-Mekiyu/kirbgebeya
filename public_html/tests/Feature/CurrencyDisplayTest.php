<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Currency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CurrencyDisplayTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function setBusinessSetting(string $type, string $value): void
    {
        $setting = BusinessSetting::where('type', $type)->first() ?? new BusinessSetting();
        $setting->type = $type;
        $setting->value = $value;
        $setting->save();
    }

    public function test_public_navbar_shows_iso_currency_codes_instead_of_full_names()
    {
        $this->setBusinessSetting('show_currency_switcher', 'on');
        Currency::whereIn('code', ['USD', 'ETB', 'Rupee'])->update(['status' => 1]);
        Cache::flush();

        $response = $this->get('/');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/id="currency-change"[\s\S]*?>\s*ETB\s*<\/a>/', $html);
        $this->assertStringContainsString('data-currency="USD">USD</a>', $html);
        $this->assertStringContainsString('data-currency="ETB">ETB</a>', $html);
        $this->assertStringContainsString('data-currency="Rupee">INR</a>', $html);
        $this->assertStringNotContainsString('U.S. Dollar', $html);
        $this->assertStringNotContainsString('Ethiopian Birr', $html);
        $this->assertStringNotContainsString('Indian Rupee', $html);
    }

    public function test_price_formatting_uses_iso_code_with_space_even_when_symbol_is_br_and_format_is_1()
    {
        Currency::where('code', 'ETB')->update(['symbol' => 'Br']);
        $this->setBusinessSetting('symbol_format', '1');
        Cache::flush();
        if (app()->bound('kirb_default_currency')) {
            app()->forgetInstance('kirb_default_currency');
        }

        $this->assertSame('ETB 3,500.00', format_price(3500));
    }

    public function test_switching_currency_formats_prices_with_target_iso_code_and_guards_invalid_code()
    {
        Currency::whereIn('code', ['USD', 'Rupee'])->update(['status' => 1]);
        $this->setBusinessSetting('symbol_format', '1');
        Cache::flush();

        $this->post(route('currency.change'), ['currency_code' => 'USD'])->assertOk();
        $this->assertSame('USD 10.00', format_price(10));

        $this->post(route('currency.change'), ['currency_code' => 'Rupee'])->assertOk();
        $this->assertSame('INR 684.50', format_price(684.5));

        $this->post(route('currency.change'), ['currency_code' => 'INVALID_XYZ'])->assertStatus(404);
    }

    public function test_public_navbar_currency_switcher_lists_etb_usd_and_other_currencies_by_default()
    {
        $response = $this->get('/');
        $response->assertOk();

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/id="currency-change"[\s\S]*?>\s*ETB\s*<\/a>/', $html);
        $this->assertStringContainsString('data-currency="USD">USD</a>', $html);
        $this->assertStringContainsString('data-currency="EUR">EUR</a>', $html);
        $this->assertStringContainsString('data-currency="GBP">GBP</a>', $html);
        $this->assertStringContainsString('data-currency="ETB">ETB</a>', $html);
    }
}
