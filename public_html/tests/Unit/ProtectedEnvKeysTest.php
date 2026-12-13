<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Admin settings forms send the key name, so the keys that control the whole app are refused. */
class ProtectedEnvKeysTest extends TestCase
{
    public function test_core_keys_are_refused_however_they_are_spelled(): void
    {
        foreach (['APP_KEY', 'app_key', ' App_Debug ', 'APP_ENV', 'APP_URL', 'DB_PASSWORD', 'DB_HOST', 'DEMO_MODE', 'APP_K EY'] as $key) {
            $this->assertTrue(kirb_env_key_is_protected($key), $key);
        }
    }

    public function test_keys_used_by_the_settings_pages_are_allowed(): void
    {
        foreach (['APP_NAME', 'APP_TIMEZONE', 'MAIL_HOST', 'CHAPA_SECRET_KEY', 'FILESYSTEM_DRIVER', 'DEFAULT_LANGUAGE'] as $key) {
            $this->assertFalse(kirb_env_key_is_protected($key), $key);
        }
    }
}
