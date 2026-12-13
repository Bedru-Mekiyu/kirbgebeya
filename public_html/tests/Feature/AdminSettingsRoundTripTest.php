<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\Feature\Concerns\WalksAdminPages;
use Tests\TestCase;

/**
 * Changes every field of every settings form, saves it the way a browser would, reloads the page
 * and checks that the new value is still there. Server configuration keys are written to a scratch
 * environment file, never the real one, and every database change is rolled back.
 */
class AdminSettingsRoundTripTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;
    use WalksAdminPages;

    private const ADDONS = ['affiliate_system', 'african_pg', 'paytm', 'auction', 'club_point', 'offline_payment',
        'otp_system', 'pos_system', 'refund_request', 'seller_subscription', 'wholesale'];

    /** Forms that save settings, matched against the controller action of the form's route. */
    private const SETTINGS_ACTIONS = '#(BusinessSettings|OTP|Paytm|Toyyibpay|GoogleRecaptcha|GoogleMap|GoogleFirebase|GoogleAnalytics|'
        . 'FacebookChat|FacebookPixel|FacebookComment|Currency|Tax|Zone|State|City|Cities|PickupPoint|PickUpPoint|Language|'
        . 'Commission|Page|Affiliate|ClubPoint|RefundRequest|Pos|Auction|Wholesale|SellerPackage|Carrier|Country)[A-Za-z]*Controller@'
        . '[A-Za-z_]*(update|config|store|setting|activation|rate)[A-Za-z_]*$#i';

    /** Forms that add a record are blank when reloaded, so look for the record instead. */
    private const CREATES = [
        'CurrencyController@store' => 'currencies', 'TaxController@store' => 'taxes',
        'LanguageController@store' => 'languages', 'PageController@store' => 'pages',
        'PickupPointController@store' => 'pickup_points', 'StateController@store' => 'states',
        'ZoneController@store' => 'zones', 'CityController@store' => 'cities',
        'SellerPackageController@store' => 'seller_packages',
    ];

    private array $broken = [];
    private string $envDir;
    private array $commands = [];
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->envDir = sys_get_temp_dir() . '/kirb-settings-' . getmypid();
        @mkdir($this->envDir);
        $this->app->useEnvironmentPath($this->envDir);
        file_put_contents($this->app->environmentFilePath(), '');

        config(['app.demo_mode' => 'Off', 'cache.default' => 'array']);
        Mail::fake();
        Http::fake();
        Artisan::shouldReceive('call')->andReturnUsing(function (string $command) {
            $this->commands[] = $command;
            if ($command === 'cache:clear') {
                Cache::flush();
                $this->standInForAddonLicenceCheck();
            }

            return 0;
        });
        if (Schema::hasTable('refund_requests')) {
            foreach (self::ADDONS as $addon) {
                DB::table('addons')->updateOrInsert(['unique_identifier' => $addon], ['name' => $addon, 'activated' => 1]);
            }
        }
        $this->standInForAddonLicenceCheck();
    }

    protected function tearDown(): void
    {
        @unlink($this->envDir . '/' . $this->app->environmentFile());
        @rmdir($this->envDir);
        parent::tearDown();
    }

    public function test_every_settings_form_keeps_what_is_saved(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        $this->assertStringStartsWith($this->envDir, $this->app->environmentFilePath());
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $failures = [];
        $seen = [];

        foreach ($this->adminPageUrls() as $uri => $url) {
            $count = count($this->settingsForms($this->page($admin, $url)));
            // Second pass leaves every checkbox unticked, so switching things off is covered too.
            for ($index = 0; $index < $count; $index++) {
                foreach ([true, false] as $tick) {
                    $form = $this->settingsForms($this->page($admin, $url))[$index] ?? null;
                    if (!$form || (!$tick && !$form['checkboxes'])) {
                        continue;
                    }
                    [$problem, $row] = $this->roundTrip($admin, $url, $index, $form, $tick);
                    $label = "$uri #$index {$form['action']}";
                    $seen[$label] = $row;
                    if ($problem) {
                        $failures["$label: $problem"] = true;
                    }
                }
            }
        }

        // With every new value in place, nothing that reads a setting may stop working.
        foreach ($this->adminPageUrls() as $url) {
            $this->page($admin, $url);
        }
        $product = DB::table('products')->where('published', 1)->value('slug');
        auth()->logout();
        foreach (array_filter(['', 'search', 'categories', 'brands', 'sellers', 'users/login', 'users/registration', 'cart', $product ? "product/$product" : null], fn ($u) => $u !== null) as $url) {
            $this->app->forgetScopedInstances();
            $level = ob_get_level();
            $response = $this->get('/' . $url);
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            if ($response->getStatusCode() >= 500) {
                $this->broken["shop /$url no longer opens: " . substr((string) optional($response->exception)->getMessage(), 0, 200)] = true;
            }
        }

        if (getenv('SETTINGS_LOG')) {
            $lines = [];
            foreach ($seen as $label => $row) {
                $lines[] = "$label | database fields {$row['db']} | server config keys {$row['env']}";
            }
            file_put_contents(getenv('SETTINGS_LOG'), implode("\n", $lines) . "\n");
        }
        $this->assertGreaterThan(40, count($seen));
        $failures = array_merge(array_keys($failures), array_keys($this->broken));
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_every_on_off_switch_saves_both_positions(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $types = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/backend'))) as $file) {
            if ($file->isFile() && preg_match_all("/updateSettings\(this,\s*'([A-Za-z0-9_]+)'\)/", file_get_contents($file->getPathname()), $m)) {
                $types = array_merge($types, $m[1]);
            }
        }
        $types = array_unique($types);
        $this->assertGreaterThan(30, count($types));
        $failures = [];

        foreach ($types as $type) {
            foreach (['1', '0'] as $value) {
                $response = $this->actingAs($admin)->post(route('business_settings.update.activation'), compact('type', 'value'));
                if ($response->getStatusCode() !== 200) {
                    $failures[] = "$type=$value returned " . $response->getStatusCode();
                    continue;
                }
                if ($type === 'FORCE_HTTPS') {
                    $expected = 'FORCE_HTTPS="' . ($value === '1' ? 'On' : 'Off') . '"';
                    if (!str_contains(file_get_contents($this->app->environmentFilePath()), $expected)) {
                        $failures[] = "$type=$value not written";
                    }
                    continue;
                }
                $stored = DB::table('business_settings')->where('type', $type)->value('value');
                if ((string) $stored !== $value) {
                    $failures[] = "$type=$value stored " . var_export($stored, true);
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
        $this->assertContains('down', $this->commands);
        $this->assertContains('up', $this->commands);
    }

    private function page(User $admin, string $url): string
    {
        // The receipt is a PDF, which cannot be written once PHPUnit has printed anything.
        if (str_contains($url, 'thermal-printer')) {
            return '';
        }
        $this->app->forgetScopedInstances();
        $level = ob_get_level();
        $response = $this->actingAs($admin)->get('/' . $url . '?lang=en');
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        if ($response->getStatusCode() >= 500) {
            $this->broken["$url no longer opens: " . substr((string) optional($response->exception)->getMessage(), 0, 200)] = true;
        }

        return $response->getStatusCode() === 200 ? (string) $response->getContent() : '';
    }

    private function actionName(string $action, string $method): ?string
    {
        try {
            return Route::getRoutes()->match(request()->create($action, $method))->getActionName();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return array<int, array{action: string, fields: array, checkboxes: bool}> fields are keyed by
     * name and position, since repeated rows share a name.
     */
    private function settingsForms(string $html): array
    {
        if ($html === '') {
            return [];
        }
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($document);
        $forms = [];

        foreach ($xpath->query('//form') as $form) {
            $action = $form->getAttribute('action');
            // Edit forms post with a hidden _method, and their routes do not answer POST.
            $spoofed = $xpath->query('.//input[@name="_method"]', $form)->item(0);
            $method = strtoupper($spoofed ? $spoofed->getAttribute('value') : 'POST');
            $name = $action ? (string) $this->actionName($action, $method) : '';
            // Auction and wholesale product forms are product forms, not settings.
            if (strtolower($form->getAttribute('method')) !== 'post' || !preg_match(self::SETTINGS_ACTIONS, $name)
                || preg_match('#(Auction|Wholesale)\w*ProductController#', $name)) {
                continue;
            }
            $fields = [];
            $checkboxes = false;
            foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) as $node) {
                $name = $node->getAttribute('name');
                $type = $node->nodeName === 'input' ? strtolower($node->getAttribute('type') ?: 'text') : $node->nodeName;
                if (in_array($type, ['file', 'submit', 'button'], true)) {
                    continue;
                }
                $field = ['name' => $name, 'type' => $type, 'value' => $node->getAttribute('value'), 'options' => [],
                    'picker' => str_contains($node->getAttribute('class'), 'selected-files'),
                    'checked' => $node->hasAttribute('checked')];
                if ($type === 'textarea') {
                    $field['value'] = $node->textContent;
                } elseif ($type === 'select') {
                    $field['multiple'] = $node->hasAttribute('multiple');
                    $chosen = [];
                    foreach ($xpath->query('.//option', $node) as $option) {
                        $value = $option->hasAttribute('value') ? $option->getAttribute('value') : trim($option->textContent);
                        $field['options'][] = $value;
                        if ($option->hasAttribute('selected')) {
                            $chosen[] = $value;
                        }
                    }
                    // Some dropdowns are pre-selected by script from data-selected.
                    if ($node->hasAttribute('data-selected') && $node->getAttribute('data-selected') !== '') {
                        $preset = json_decode($node->getAttribute('data-selected'), true);
                        $chosen = array_map('strval', (array) ($preset ?? $node->getAttribute('data-selected')));
                    }
                    $field['value'] = $field['multiple'] ? $chosen : ($chosen[0] ?? ($field['options'][0] ?? ''));
                }
                $checkboxes = $checkboxes || $type === 'checkbox';
                $fields[] = $field;
            }
            $forms[] = compact('action', 'method', 'fields', 'checkboxes');
        }

        return $forms;
    }

    /** A value different from the current one that still passes the field's validation. */
    private function change(array $field, int $n, bool $tick): array
    {
        $name = strtolower($field['name']);
        switch (true) {
            case $field['type'] === 'hidden' && !$field['picker']:
                return $field;
            case $field['type'] === 'checkbox':
                $field['checked'] = $tick;
                return $field;
            case $field['type'] === 'radio':
                return $field;
            case $field['type'] === 'select':
                if ($field['multiple']) {
                    $field['value'] = array_slice(array_values(array_filter($field['options'], fn ($o) => $o !== '')), -1);
                } else {
                    $others = array_values(array_filter($field['options'], fn ($o) => $o !== '' && $o !== $field['value']));
                    $field['value'] = $others[0] ?? $field['value'];
                }
                return $field;
        }
        $field['value'] = match (true) {
            $field['picker'] => (string) (100 + $n),
            $field['type'] === 'color' || str_contains($name, 'color') => sprintf('#1234%02x', $n % 256),
            $field['type'] === 'email' || str_contains($name, 'email') || str_contains($name, 'from_address') => "rt$n@localhost.test",
            $field['type'] === 'url' => "https://localhost.test/rt$n",
            $name === 'print_width' => '80',
            $field['type'] === 'number' || (is_numeric($field['value']) && $field['value'] !== '') => (string) (2 + $n % 7),
            $field['type'] === 'date' => '2027-01-02',
            default => "rt$n",
        };

        return $field;
    }

    /** @return array{0: ?string, 1: array{db: int, env: int}} */
    private function roundTrip(User $admin, string $url, int $index, array $form, bool $tick): array
    {
        $radios = [];
        foreach ($form['fields'] as $i => $field) {
            if ($field['type'] === 'radio') {
                $radios[$field['name']][] = $i;
            }
        }
        $fields = [];
        foreach ($form['fields'] as $i => $field) {
            $fields[$i] = in_array($field['name'], ['_token', '_method', 'types[]'], true) || str_starts_with($field['name'], 'types[')
                ? $field : $this->change($field, $i + 1, $tick);
        }
        foreach ($radios as $group) {
            $unchecked = array_values(array_filter($group, fn ($i) => !$fields[$i]['checked']));
            $pick = $unchecked[0] ?? $group[0];
            foreach ($group as $i) {
                $fields[$i]['checked'] = $i === $pick;
            }
        }

        $pairs = [];
        foreach ($fields as $field) {
            if (in_array($field['type'], ['checkbox', 'radio'], true) && !$field['checked']) {
                continue;
            }
            foreach ((array) $field['value'] as $value) {
                $value = $value === '' && $field['type'] === 'checkbox' ? 'on' : $value;
                $pairs[] = urlencode($field['name']) . '=' . urlencode($value);
            }
        }
        parse_str(implode('&', $pairs), $data);
        $types = array_filter((array) ($data['types'] ?? []), 'is_string');
        $action = (string) $this->actionName($form['action'], $form['method']);
        $writesConfig = preg_match('#env_key_update|payment_method_update|update_credentials|@(google|facebook)_\w+_update#i', $action);
        $created = collect(self::CREATES)->first(fn ($table, $suffix) => str_ends_with($action, '\\' . $suffix));
        $before = $created ? DB::table($created)->count() : 0;
        $envKeys = $writesConfig ? $types : array_values(array_intersect($types, ['site_name', 'timezone']));
        $row = ['db' => 0, 'env' => count($envKeys)];

        session()->forget(['errors', 'flash_notification']);
        $this->app->forgetScopedInstances();
        file_put_contents($this->app->environmentFilePath(), '');
        $level = ob_get_level();
        $response = $this->actingAs($admin)->from('/' . $url)->post(parse_url($form['action'], PHP_URL_PATH), $data);
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $status = $response->getStatusCode();
        if ($status >= 400) {
            return ["saving returned $status " . substr((string) optional($response->exception)->getMessage(), 0, 200), $row];
        }
        if (session('errors')) {
            return ['rejected: ' . implode(' ', session('errors')->all()), $row];
        }

        if ($created) {
            $row['db'] = 1;
            $flash = collect(session('flash_notification', []))->where('level', 'danger')->pluck('message')->implode(' ');

            return [DB::table($created)->count() > $before ? null : "nothing was added to $created $flash", $row];
        }

        $problems = [];
        $written = file_get_contents($this->app->environmentFilePath());
        foreach ($envKeys as $key) {
            $sent = (string) ($data[$key] ?? '');
            $stored = ['site_name' => 'APP_NAME', 'timezone' => 'APP_TIMEZONE'][$key] ?? $key;
            if (!str_contains($written, $stored . '="' . addcslashes(trim($sent), '"\\') . '"')) {
                $problems[] = "$stored not written";
            }
        }

        $after = $this->settingsForms($this->page($admin, $url))[$index]['fields'] ?? [];
        $byName = fn (array $list) => collect($list)->groupBy('name');
        $sent = $byName($fields);
        $shown = $byName($after);
        foreach ($sent as $name => $group) {
            if (in_array($name, ['_token', '_method', 'types[]'], true) || in_array($name, $envKeys, true) && $name !== 'site_name'
                || $writesConfig && in_array($name, $types, true) || preg_match('/password|secret/i', $name)
                || $group->every(fn ($f) => $f['type'] === 'hidden' && !$f['picker'])) {
                continue;
            }
            $value = fn ($group) => $group->filter(fn ($f) => !($f['type'] === 'hidden' && !$f['picker']))
                ->filter(fn ($f) => !in_array($f['type'], ['checkbox', 'radio'], true) || $f['checked'])
                ->map(fn ($f) => in_array($f['type'], ['checkbox', 'radio'], true) ? $f['value'] : (is_array($f['value']) ? $f['value'] : trim($f['value'])))
                ->values()->all();
            $row['db']++;
            $expected = $value($group);
            $actual = isset($shown[$name]) ? $value($shown[$name]) : null;
            if ($expected != $actual) {
                $problems[] = "$name sent " . json_encode($expected) . ' but page shows ' . json_encode($actual);
            }
        }

        return [$problems ? implode('; ', array_slice($problems, 0, 6)) : null, $row];
    }
}
