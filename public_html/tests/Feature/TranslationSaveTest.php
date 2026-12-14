<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TranslationSaveTest extends TestCase
{
    use DatabaseTransactions;

    public function test_saving_a_numeric_key_leaves_other_translations_alone(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $language = DB::table('languages')->where('code', '!=', 'en')->first() ?? DB::table('languages')->first();
        DB::table('translations')->where('lang', $language->code)->whereIn('lang_key', ['7', '7_days_left'])->delete();
        DB::table('translations')->insert(['lang' => $language->code, 'lang_key' => '7_days_left', 'lang_value' => 'keep me', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->post(route('languages.key_value_store'), ['id' => $language->id, 'values' => ['7' => 'seven']]);

        $value = fn (string $key) => DB::table('translations')->where('lang', $language->code)->where('lang_key', $key)->value('lang_value');
        $this->assertSame('keep me', $value('7_days_left'));
        $this->assertSame('seven', $value('7'));
    }
}
